-- =====================================================================
-- 02_fungsi_view_trigger.sql  |  Platform Baking Class  |  diuji di PostgreSQL 16
-- Fungsi, trigger, dan view. Jalankan setelah 01_skema.sql.
--   psql -d nama_database -f 02_fungsi_view_trigger.sql
--
-- Kontrak untuk backend:
--  * Kursi penuh  -> trigger melempar error SQLSTATE 23514 (HINT 'KURSI_PENUH').
--  * Pelanggaran aturan bisnis lain -> SQLSTATE P0001 dengan pesan Indonesia.
--  * Scheduler memanggil fn_kedaluwarsakan_pemesanan, fn_tutup_pendaftaran_batch,
--    fn_batalkan_batch_kurang_kuota, dan fn_buat_pengingat_jadwal (mis. tiap jam).
-- =====================================================================

-- =====================================================================
-- A. FUNGSI BANTU
-- =====================================================================

CREATE FUNCTION fn_pengaturan_angka(p_kunci text) RETURNS numeric
LANGUAGE sql STABLE AS $f$
    SELECT nilai::numeric FROM pengaturan WHERE kunci = p_kunci;
$f$;

-- Guru boleh mengajar kategori jika profil aktif dan keahlian terverifikasi
-- serta belum melewati masa berlaku pada tanggal yang dicek.
CREATE FUNCTION fn_guru_boleh_mengajar(
    p_pengajar bigint, p_kategori bigint, p_tanggal date DEFAULT current_date
) RETURNS boolean
LANGUAGE sql STABLE AS $f$
    SELECT EXISTS (
        SELECT 1
        FROM profil_pengajar pr
        JOIN keahlian_pengajar k ON k.id_pengajar = pr.id_pengajar
        WHERE pr.id_pengajar = p_pengajar
          AND pr.status_pengajar = 'aktif'
          AND k.id_kategori = p_kategori
          AND k.status_verifikasi = 'terverifikasi'
          AND (k.masa_berlaku IS NULL OR k.masa_berlaku >= p_tanggal)
    );
$f$;

-- =====================================================================
-- B. REFUND
-- =====================================================================
-- p_sumber:
--   murid  -> sesuai kebijakan di tabel pengaturan (berdasar jarak ke sesi pertama)
--   guru   -> proporsional sesi yang belum terlaksana (guru batal tanpa pengganti)
--   sistem -> 100% dari yang sudah dibayar (batch dibatalkan sebelum berjalan)
CREATE FUNCTION fn_hitung_refund(
    p_pemesanan bigint, p_sumber text DEFAULT 'murid', p_tanggal date DEFAULT current_date
) RETURNS numeric
LANGUAGE plpgsql STABLE AS $f$
DECLARE
    v_batch   bigint;
    v_dibayar numeric;
    v_mulai   date;
    v_hari    int;
    v_total   int;
    v_sisa    int;
BEGIN
    SELECT id_batch INTO v_batch FROM pemesanan WHERE id_pemesanan = p_pemesanan;
    IF v_batch IS NULL THEN
        RAISE EXCEPTION 'Pemesanan % tidak ditemukan', p_pemesanan;
    END IF;

    SELECT COALESCE(SUM(jumlah_pembayaran), 0) INTO v_dibayar
    FROM pembayaran WHERE id_pemesanan = p_pemesanan AND status_pembayaran = 'lunas';

    IF v_dibayar = 0 THEN
        RETURN 0;                                   -- belum bayar: tanpa refund
    END IF;

    IF p_sumber = 'sistem' THEN
        RETURN v_dibayar;
    ELSIF p_sumber = 'guru' THEN
        SELECT count(*) FILTER (WHERE status_jadwal IN ('terjadwal','selesai','dibatalkan')),
               count(*) FILTER (WHERE status_jadwal IN ('terjadwal','dibatalkan'))
          INTO v_total, v_sisa
        FROM jadwal_kelas WHERE id_batch = v_batch;
        IF v_total = 0 THEN RETURN v_dibayar; END IF;
        RETURN round(v_dibayar * v_sisa / v_total, 2);
    ELSIF p_sumber = 'murid' THEN
        SELECT min(tanggal_kelas) INTO v_mulai
        FROM jadwal_kelas
        WHERE id_batch = v_batch AND status_jadwal IN ('terjadwal','selesai');
        v_hari := COALESCE(v_mulai - p_tanggal, 36500);   -- belum ada jadwal = masih lama
        IF v_hari >= fn_pengaturan_angka('refund_penuh_min_hari') THEN
            RETURN v_dibayar;
        ELSIF v_hari >= fn_pengaturan_angka('refund_sebagian_min_hari') THEN
            RETURN round(v_dibayar * fn_pengaturan_angka('refund_sebagian_persen') / 100, 2);
        ELSE
            RETURN round(v_dibayar * fn_pengaturan_angka('refund_berjalan_persen') / 100, 2);
        END IF;
    END IF;
    RAISE EXCEPTION 'Sumber refund tidak dikenal: %', p_sumber;
END;
$f$;

-- =====================================================================
-- C. TRIGGER: KATALOG DAN JADWAL
-- =====================================================================

-- Guru pemilik kelas harus terverifikasi di kategori kelas dan belum kedaluwarsa.
CREATE FUNCTION fn_kelas_cek_guru() RETURNS trigger
LANGUAGE plpgsql AS $f$
BEGIN
    IF TG_OP = 'INSERT'
       OR NEW.id_pengajar IS DISTINCT FROM OLD.id_pengajar
       OR NEW.id_kategori IS DISTINCT FROM OLD.id_kategori THEN
        IF NOT fn_guru_boleh_mengajar(NEW.id_pengajar, NEW.id_kategori) THEN
            RAISE EXCEPTION 'Tutor belum terverifikasi (atau keahlian kedaluwarsa) di kategori ini';
        END IF;
    END IF;
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_kelas_cek_guru
    BEFORE INSERT OR UPDATE OF id_pengajar, id_kategori ON kelas
    FOR EACH ROW EXECUTE FUNCTION fn_kelas_cek_guru();

-- Guru kelas tidak boleh diganti selama masih ada sesi terjadwal.
CREATE FUNCTION fn_kelas_kunci_guru() RETURNS trigger
LANGUAGE plpgsql AS $f$
BEGIN
    IF NEW.id_pengajar IS DISTINCT FROM OLD.id_pengajar AND EXISTS (
        SELECT 1
        FROM jadwal_kelas j
        JOIN batch_kelas b ON b.id_batch = j.id_batch
        JOIN opsi_kelas o  ON o.id_opsi = b.id_opsi
        WHERE o.id_kelas = OLD.id_kelas AND j.status_jadwal = 'terjadwal'
    ) THEN
        RAISE EXCEPTION 'Tutor kelas tidak bisa diubah selama masih ada sesi terjadwal';
    END IF;
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_kelas_kunci_guru
    BEFORE UPDATE OF id_pengajar ON kelas
    FOR EACH ROW EXECUTE FUNCTION fn_kelas_kunci_guru();

-- Durasi materi tidak boleh diubah selama ada sesi terjadwal yang memakainya.
CREATE FUNCTION fn_materi_kunci_durasi() RETURNS trigger
LANGUAGE plpgsql AS $f$
BEGIN
    IF NEW.durasi_menit IS DISTINCT FROM OLD.durasi_menit AND EXISTS (
        SELECT 1 FROM jadwal_kelas
        WHERE id_materi = OLD.id_materi AND status_jadwal = 'terjadwal'
    ) THEN
        RAISE EXCEPTION 'Durasi materi tidak bisa diubah selama ada sesi terjadwal';
    END IF;
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_materi_kunci_durasi
    BEFORE UPDATE OF durasi_menit ON rincian_materi
    FOR EACH ROW EXECUTE FUNCTION fn_materi_kunci_durasi();

-- Batch baru hanya boleh dibuat jika keahlian guru pemilik masih berlaku.
CREATE FUNCTION fn_batch_cek_guru() RETURNS trigger
LANGUAGE plpgsql AS $f$
DECLARE
    v_pengajar bigint;
    v_kategori bigint;
BEGIN
    SELECT k.id_pengajar, k.id_kategori INTO v_pengajar, v_kategori
    FROM opsi_kelas o JOIN kelas k ON k.id_kelas = o.id_kelas
    WHERE o.id_opsi = NEW.id_opsi;

    IF NOT fn_guru_boleh_mengajar(v_pengajar, v_kategori) THEN
        RAISE EXCEPTION 'Keahlian tutor kedaluwarsa atau belum terverifikasi, batch tidak bisa dibuat';
    END IF;
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_batch_cek_guru
    BEFORE INSERT ON batch_kelas
    FOR EACH ROW EXECUTE FUNCTION fn_batch_cek_guru();

-- Mengisi waktu_selesai dan id_pengajar_efektif pada jadwal, memvalidasi materi
-- dan guru pengganti. Kolom rentang (generated) dihitung setelah trigger ini.
CREATE FUNCTION fn_jadwal_hitung() RETURNS trigger
LANGUAGE plpgsql AS $f$
DECLARE
    v_kelas     bigint;
    v_pemilik   bigint;
    v_kategori  bigint;
    v_materi_k  bigint;
    v_durasi    int;
BEGIN
    SELECT k.id_kelas, k.id_pengajar, k.id_kategori
      INTO v_kelas, v_pemilik, v_kategori
    FROM batch_kelas b
    JOIN opsi_kelas o ON o.id_opsi = b.id_opsi
    JOIN kelas k      ON k.id_kelas = o.id_kelas
    WHERE b.id_batch = NEW.id_batch;

    SELECT id_kelas, durasi_menit INTO v_materi_k, v_durasi
    FROM rincian_materi WHERE id_materi = NEW.id_materi;

    IF v_materi_k IS DISTINCT FROM v_kelas THEN
        RAISE EXCEPTION 'Materi bukan bagian dari kelas batch ini';
    END IF;

    NEW.waktu_selesai := NEW.waktu_mulai + make_interval(mins => v_durasi);
    IF NEW.waktu_selesai <= NEW.waktu_mulai THEN
        RAISE EXCEPTION 'Sesi tidak boleh melewati tengah malam';
    END IF;

    IF NEW.id_pengajar_pengganti IS NOT NULL
       AND (TG_OP = 'INSERT' OR NEW.id_pengajar_pengganti IS DISTINCT FROM OLD.id_pengajar_pengganti) THEN
        IF NOT fn_guru_boleh_mengajar(NEW.id_pengajar_pengganti, v_kategori, NEW.tanggal_kelas) THEN
            RAISE EXCEPTION 'Tutor pengganti harus terverifikasi di kategori yang sama';
        END IF;
    END IF;

    NEW.id_pengajar_efektif := COALESCE(NEW.id_pengajar_pengganti, v_pemilik);
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_jadwal_hitung
    BEFORE INSERT OR UPDATE ON jadwal_kelas
    FOR EACH ROW EXECUTE FUNCTION fn_jadwal_hitung();

-- Semua sesi terlaksana -> batch selesai dan pemesanan aktif menjadi selesai.
CREATE FUNCTION fn_jadwal_selesai() RETURNS trigger
LANGUAGE plpgsql AS $f$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM jadwal_kelas
                   WHERE id_batch = NEW.id_batch AND status_jadwal = 'terjadwal')
       AND EXISTS (SELECT 1 FROM jadwal_kelas
                   WHERE id_batch = NEW.id_batch AND status_jadwal = 'selesai') THEN
        UPDATE batch_kelas SET status_batch = 'selesai'
         WHERE id_batch = NEW.id_batch AND status_batch IN ('dibuka','berjalan');
        UPDATE pemesanan SET status_pemesanan = 'selesai'
         WHERE id_batch = NEW.id_batch AND status_pemesanan = 'aktif';
    END IF;
    RETURN NULL;
END;
$f$;
CREATE TRIGGER trg_jadwal_selesai
    AFTER UPDATE OF status_jadwal ON jadwal_kelas
    FOR EACH ROW WHEN (NEW.status_jadwal IS DISTINCT FROM OLD.status_jadwal)
    EXECUTE FUNCTION fn_jadwal_selesai();

-- =====================================================================
-- D. TRIGGER: PEMESANAN DAN PEMBAYARAN
-- =====================================================================

-- Pemesanan hanya untuk batch yang masih dibuka. Mengisi snapshot harga,
-- batas waktu bayar, dan kode pemesanan jika belum diisi backend.
CREATE FUNCTION fn_pemesanan_cek() RETURNS trigger
LANGUAGE plpgsql AS $f$
DECLARE
    v_status text;
    v_batas  date;
    v_harga  numeric;
BEGIN
    SELECT b.status_batch, b.batas_pendaftaran, o.harga_paket
      INTO v_status, v_batas, v_harga
    FROM batch_kelas b JOIN opsi_kelas o ON o.id_opsi = b.id_opsi
    WHERE b.id_batch = NEW.id_batch;

    IF v_status IS DISTINCT FROM 'dibuka' OR v_batas < current_date THEN
        RAISE EXCEPTION 'Pendaftaran batch sudah ditutup';
    END IF;

    NEW.harga_satuan := COALESCE(NEW.harga_satuan, v_harga);
    NEW.batas_waktu_pembayaran := COALESCE(
        NEW.batas_waktu_pembayaran,
        now() + make_interval(hours => fn_pengaturan_angka('batas_bayar_jam')::int));
    NEW.kode_pemesanan := COALESCE(
        NEW.kode_pemesanan,
        'INV-' || to_char(now(), 'YYYYMMDD') || '-' || lpad(NEW.id_pemesanan::text, 6, '0'));
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_pemesanan_cek
    BEFORE INSERT ON pemesanan
    FOR EACH ROW EXECUTE FUNCTION fn_pemesanan_cek();

-- Penjaga kursi: kuota batch dikunci (FOR UPDATE) lalu dihitung ulang, sehingga
-- dua pemesanan bersamaan tidak bisa sama-sama lolos (anti oversell).
-- Kursi terpakai = peserta pada pemesanan menunggu_pembayaran / aktif / selesai.
CREATE FUNCTION fn_peserta_kuota() RETURNS trigger
LANGUAGE plpgsql AS $f$
DECLARE
    v_batch  bigint;
    v_status text;
    v_maks   int;
    v_terpakai int;
BEGIN
    SELECT p.id_batch, p.status_pemesanan INTO v_batch, v_status
    FROM pemesanan p WHERE p.id_pemesanan = NEW.id_pemesanan;

    IF v_status NOT IN ('menunggu_pembayaran','aktif','selesai') THEN
        RAISE EXCEPTION 'Peserta tidak bisa ditambahkan ke pemesanan berstatus %', v_status;
    END IF;

    SELECT o.kuota_maksimal INTO v_maks
    FROM batch_kelas b JOIN opsi_kelas o ON o.id_opsi = b.id_opsi
    WHERE b.id_batch = v_batch
    FOR UPDATE OF b;                                   -- kunci baris batch

    SELECT count(*) INTO v_terpakai
    FROM peserta_kelas pk
    JOIN pemesanan pm ON pm.id_pemesanan = pk.id_pemesanan
    WHERE pm.id_batch = v_batch
      AND pm.status_pemesanan IN ('menunggu_pembayaran','aktif','selesai');

    IF v_terpakai >= v_maks THEN
        RAISE EXCEPTION 'Kursi batch penuh'
            USING ERRCODE = '23514', HINT = 'KURSI_PENUH';
    END IF;
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_peserta_kuota
    BEFORE INSERT ON peserta_kelas
    FOR EACH ROW EXECUTE FUNCTION fn_peserta_kuota();

-- Pembayaran lunas/ditolak (saat dibuat maupun diverifikasi) wajib mencatat admin dan waktunya.
CREATE FUNCTION fn_pembayaran_verifikasi() RETURNS trigger
LANGUAGE plpgsql AS $f$
BEGIN
    IF NEW.status_pembayaran IN ('lunas','ditolak') THEN
        IF NEW.id_admin_verifikator IS NULL THEN
            RAISE EXCEPTION 'Verifikasi pembayaran harus mencatat admin verifikator';
        END IF;
        NEW.tanggal_verifikasi := COALESCE(NEW.tanggal_verifikasi, now());
    END IF;
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_pembayaran_verifikasi
    BEFORE INSERT OR UPDATE OF status_pembayaran ON pembayaran
    FOR EACH ROW WHEN (NEW.status_pembayaran IN ('lunas','ditolak'))
    EXECUTE FUNCTION fn_pembayaran_verifikasi();

-- Pembayaran lunas (dibuat langsung lunas atau diverifikasi) -> pemesanan menjadi aktif.
CREATE FUNCTION fn_pembayaran_lunas() RETURNS trigger
LANGUAGE plpgsql AS $f$
BEGIN
    UPDATE pemesanan SET status_pemesanan = 'aktif'
     WHERE id_pemesanan = NEW.id_pemesanan AND status_pemesanan = 'menunggu_pembayaran';
    RETURN NULL;
END;
$f$;
CREATE TRIGGER trg_pembayaran_lunas
    AFTER INSERT OR UPDATE OF status_pembayaran ON pembayaran
    FOR EACH ROW WHEN (NEW.status_pembayaran = 'lunas')
    EXECUTE FUNCTION fn_pembayaran_lunas();

-- Honor hanya untuk sesi selesai, atas nama guru yang mengajar (snapshot honor).
CREATE FUNCTION fn_honor_isi() RETURNS trigger
LANGUAGE plpgsql AS $f$
DECLARE
    v_status  text;
    v_guru    bigint;
    v_honor   numeric;
BEGIN
    SELECT j.status_jadwal, j.id_pengajar_efektif, o.honor_per_pertemuan
      INTO v_status, v_guru, v_honor
    FROM jadwal_kelas j
    JOIN batch_kelas b ON b.id_batch = j.id_batch
    JOIN opsi_kelas o  ON o.id_opsi = b.id_opsi
    WHERE j.id_jadwal = NEW.id_jadwal;

    IF v_status IS DISTINCT FROM 'selesai' THEN
        RAISE EXCEPTION 'Honor hanya dibuat untuk sesi berstatus selesai';
    END IF;
    NEW.id_pengajar  := v_guru;
    NEW.jumlah_honor := COALESCE(NEW.jumlah_honor, v_honor);
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_honor_isi
    BEFORE INSERT ON pembayaran_honor_pengajar
    FOR EACH ROW EXECUTE FUNCTION fn_honor_isi();

-- Sesi selesai -> tagihan honor dibuat otomatis berstatus 'menunggu' (menunggu admin).
-- Barisnya langsung muncul di v_antrean_persetujuan (jenis 'honor'). Aman dipicu berulang.
CREATE FUNCTION fn_honor_buat() RETURNS trigger
LANGUAGE plpgsql AS $f$
BEGIN
    INSERT INTO pembayaran_honor_pengajar (id_jadwal)
    VALUES (NEW.id_jadwal)
    ON CONFLICT (id_jadwal) DO NOTHING;
    RETURN NULL;
END;
$f$;
CREATE TRIGGER trg_honor_buat
    AFTER INSERT OR UPDATE OF status_jadwal ON jadwal_kelas
    FOR EACH ROW WHEN (NEW.status_jadwal = 'selesai')
    EXECUTE FUNCTION fn_honor_buat();

-- Honor hanya diproses atau dibayar oleh admin; tanggal bayar terisi otomatis.
CREATE FUNCTION fn_honor_proses() RETURNS trigger
LANGUAGE plpgsql AS $f$
BEGIN
    IF NEW.id_admin_pemroses IS NULL THEN
        RAISE EXCEPTION 'Honor hanya bisa diproses atau dibayar oleh admin (id_admin_pemroses wajib diisi)';
    END IF;
    IF NEW.status_pembayaran = 'dibayar' THEN
        NEW.tanggal_pembayaran := COALESCE(NEW.tanggal_pembayaran, now());
    END IF;
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_honor_proses
    BEFORE INSERT OR UPDATE OF status_pembayaran ON pembayaran_honor_pengajar
    FOR EACH ROW WHEN (NEW.status_pembayaran IN ('diproses','dibayar'))
    EXECUTE FUNCTION fn_honor_proses();

-- Honor dibayar -> notifikasi untuk guru penerima.
CREATE FUNCTION fn_honor_notifikasi() RETURNS trigger
LANGUAGE plpgsql AS $f$
BEGIN
    INSERT INTO notifikasi (id_pengguna, judul, pesan, jenis_notifikasi, tautan)
    SELECT pr.id_pengguna, 'Honor dibayar',
           'Honor sesi tanggal ' || to_char(j.tanggal_kelas, 'DD-MM-YYYY') || ' sebesar Rp'
               || replace(to_char(NEW.jumlah_honor, 'FM999,999,999,999'), ',', '.') || ' sudah dibayar.',
           'honor', '/honor/' || NEW.id_pembayaran_honor
    FROM profil_pengajar pr, jadwal_kelas j
    WHERE pr.id_pengajar = NEW.id_pengajar AND j.id_jadwal = NEW.id_jadwal;
    RETURN NULL;
END;
$f$;
CREATE TRIGGER trg_honor_notifikasi
    AFTER INSERT OR UPDATE OF status_pembayaran ON pembayaran_honor_pengajar
    FOR EACH ROW WHEN (NEW.status_pembayaran = 'dibayar')
    EXECUTE FUNCTION fn_honor_notifikasi();

-- Pembayaran lunas, refund selesai, dan honor dibayar tidak boleh diubah/dihapus.
CREATE FUNCTION fn_kunci_final() RETURNS trigger
LANGUAGE plpgsql AS $f$
DECLARE
    v_final boolean := false;
BEGIN
    IF TG_TABLE_NAME = 'pembayaran' THEN
        v_final := OLD.status_pembayaran = 'lunas';
    ELSIF TG_TABLE_NAME = 'pengembalian_dana' THEN
        v_final := OLD.status_refund = 'selesai';
    ELSIF TG_TABLE_NAME = 'pembayaran_honor_pengajar' THEN
        v_final := OLD.status_pembayaran = 'dibayar';
    END IF;

    IF v_final THEN
        RAISE EXCEPTION 'Data % yang sudah final tidak boleh diubah atau dihapus (koreksi lewat catatan)',
            TG_TABLE_NAME;
    END IF;
    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_kunci_pembayaran
    BEFORE UPDATE OR DELETE ON pembayaran
    FOR EACH ROW EXECUTE FUNCTION fn_kunci_final();
CREATE TRIGGER trg_kunci_refund
    BEFORE UPDATE OR DELETE ON pengembalian_dana
    FOR EACH ROW EXECUTE FUNCTION fn_kunci_final();
CREATE TRIGGER trg_kunci_honor
    BEFORE UPDATE OR DELETE ON pembayaran_honor_pengajar
    FOR EACH ROW EXECUTE FUNCTION fn_kunci_final();

-- =====================================================================
-- E. TRIGGER: PELAKSANAAN, PENGAJUAN, ULASAN
-- =====================================================================

-- Peserta harus terdaftar di batch yang sama dengan jadwal.
CREATE FUNCTION fn_cek_peserta_batch() RETURNS trigger
LANGUAGE plpgsql AS $f$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM peserta_kelas pk
        JOIN pemesanan pm ON pm.id_pemesanan = pk.id_pemesanan
        JOIN jadwal_kelas j ON j.id_batch = pm.id_batch
        WHERE pk.id_peserta = NEW.id_peserta AND j.id_jadwal = NEW.id_jadwal
    ) THEN
        RAISE EXCEPTION 'Peserta tidak terdaftar di batch jadwal ini';
    END IF;
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_kehadiran_cek_peserta
    BEFORE INSERT OR UPDATE OF id_jadwal, id_peserta ON kehadiran
    FOR EACH ROW EXECUTE FUNCTION fn_cek_peserta_batch();
CREATE TRIGGER trg_perkembangan_cek_peserta
    BEFORE INSERT OR UPDATE OF id_jadwal, id_peserta ON perkembangan_peserta
    FOR EACH ROW EXECUTE FUNCTION fn_cek_peserta_batch();

-- Pengaju harus sesuai jenis_pengaju: murid pemilik pemesanan di batch jadwal,
-- atau guru yang mengajar sesi tersebut.
CREATE FUNCTION fn_reschedule_cek_pengaju() RETURNS trigger
LANGUAGE plpgsql AS $f$
DECLARE
    v_peran  text;
    v_batch  bigint;
    v_guru   bigint;
BEGIN
    SELECT peran INTO v_peran FROM pengguna WHERE id_pengguna = NEW.id_pengaju;
    SELECT id_batch, id_pengajar_efektif INTO v_batch, v_guru
    FROM jadwal_kelas WHERE id_jadwal = NEW.id_jadwal;

    IF NEW.jenis_pengaju = 'murid' THEN
        IF NEW.id_pemesanan IS NULL THEN
            RAISE EXCEPTION 'Pengajuan murid wajib menyertakan id_pemesanan';
        END IF;
        IF v_peran IS DISTINCT FROM 'murid' THEN
            RAISE EXCEPTION 'Pengaju bukan akun murid';
        END IF;
        IF NOT EXISTS (SELECT 1 FROM pemesanan
                       WHERE id_pemesanan = NEW.id_pemesanan
                         AND id_pengguna = NEW.id_pengaju AND id_batch = v_batch) THEN
            RAISE EXCEPTION 'Pemesanan bukan milik pengaju atau bukan di batch jadwal ini';
        END IF;
    ELSE
        IF v_peran IS DISTINCT FROM 'pengajar' THEN
            RAISE EXCEPTION 'Pengaju bukan akun tutor';
        END IF;
        IF NOT EXISTS (SELECT 1 FROM profil_pengajar
                       WHERE id_pengguna = NEW.id_pengaju AND id_pengajar = v_guru) THEN
            RAISE EXCEPTION 'Tutor pengaju bukan tutor sesi ini';
        END IF;
    END IF;
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_reschedule_cek_pengaju
    BEFORE INSERT ON pengajuan_reschedule
    FOR EACH ROW EXECUTE FUNCTION fn_reschedule_cek_pengaju();

-- Guru melapor berhalangan -> semua admin aktif langsung dapat notifikasi,
-- tanpa menunggu admin membuka antrean. Hanya untuk pengajuan guru.
CREATE FUNCTION fn_pengajuan_guru_notif_admin() RETURNS trigger
LANGUAGE plpgsql AS $f$
DECLARE
    v_guru   text;
    v_topik  text;
    v_tgl    date;
    v_mulai  time;
BEGIN
    SELECT u.nama_lengkap INTO v_guru FROM pengguna u WHERE u.id_pengguna = NEW.id_pengaju;
    SELECT r.topik, j.tanggal_kelas, j.waktu_mulai INTO v_topik, v_tgl, v_mulai
    FROM jadwal_kelas j JOIN rincian_materi r ON r.id_materi = j.id_materi
    WHERE j.id_jadwal = NEW.id_jadwal;

    INSERT INTO notifikasi (id_pengguna, judul, pesan, jenis_notifikasi, tautan)
    SELECT a.id_pengguna, 'Tutor berhalangan, perlu ditangani',
           v_guru || ' tidak bisa mengajar "' || v_topik || '" pada '
               || to_char(v_tgl, 'DD-MM-YYYY') || ' pukul ' || to_char(v_mulai, 'HH24:MI')
               || '. Alasan: ' || left(NEW.alasan, 100),
           'reschedule', '/pengajuan/' || NEW.id_pengajuan
    FROM pengguna a
    WHERE a.peran = 'admin' AND a.status_akun = 'aktif' AND a.dihapus_pada IS NULL;
    RETURN NULL;
END;
$f$;
CREATE TRIGGER trg_pengajuan_guru_notif_admin
    AFTER INSERT ON pengajuan_reschedule
    FOR EACH ROW WHEN (NEW.jenis_pengaju = 'guru')
    EXECUTE FUNCTION fn_pengajuan_guru_notif_admin();

-- Ulasan hanya untuk pemesanan yang sudah selesai.
CREATE FUNCTION fn_ulasan_cek() RETURNS trigger
LANGUAGE plpgsql AS $f$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pemesanan
                   WHERE id_pemesanan = NEW.id_pemesanan AND status_pemesanan = 'selesai') THEN
        RAISE EXCEPTION 'Ulasan hanya boleh ditulis untuk pemesanan yang sudah selesai';
    END IF;
    RETURN NEW;
END;
$f$;
CREATE TRIGGER trg_ulasan_cek
    BEFORE INSERT ON ulasan_pengajar
    FOR EACH ROW EXECUTE FUNCTION fn_ulasan_cek();

-- =====================================================================
-- F. GURU BERHALANGAN
-- =====================================================================
-- Admin menyelesaikan laporan guru berhalangan (hanya pengajuan jenis_pengaju = guru):
--   guru_pengganti -> sesi diberi guru pengganti (p_id_pengganti wajib)
--   reschedule     -> sesi lama dijadwalkan ulang ke sesi baru (p_id_jadwal_baru wajib,
--                     sesi baru dibuat lebih dulu di batch yang sama)
--   batal          -> sesi dibatalkan (refund diproses terpisah lewat pembatalan_pemesanan)
-- Murid terdampak (pemesanan aktif di batch) menerima notifikasi.
-- Izin murid TIDAK memakai fungsi ini: admin menyetujui dan mengisi id_jadwal_baru manual.
CREATE FUNCTION fn_selesaikan_guru_berhalangan(
    p_id_pengajuan   bigint,
    p_id_admin       bigint,
    p_jenis          text,
    p_id_pengganti   bigint DEFAULT NULL,
    p_id_jadwal_baru bigint DEFAULT NULL,
    p_catatan        text   DEFAULT NULL
) RETURNS void
LANGUAGE plpgsql AS $f$
DECLARE
    v_jadwal  bigint;
    v_batch   bigint;
    v_jenis_p text;
    v_status  text;
    v_pesan   text;
BEGIN
    SELECT id_jadwal, jenis_pengaju, status_pengajuan
      INTO v_jadwal, v_jenis_p, v_status
    FROM pengajuan_reschedule WHERE id_pengajuan = p_id_pengajuan FOR UPDATE;

    IF v_jadwal IS NULL THEN
        RAISE EXCEPTION 'Pengajuan % tidak ditemukan', p_id_pengajuan;
    END IF;
    IF v_jenis_p <> 'guru' THEN
        RAISE EXCEPTION 'Fungsi ini hanya untuk pengajuan tutor berhalangan';
    END IF;
    IF v_status <> 'menunggu' THEN
        RAISE EXCEPTION 'Pengajuan sudah diproses';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pengguna WHERE id_pengguna = p_id_admin AND peran = 'admin') THEN
        RAISE EXCEPTION 'Penyelesaian harus dilakukan oleh admin';
    END IF;

    SELECT id_batch INTO v_batch FROM jadwal_kelas WHERE id_jadwal = v_jadwal;

    IF p_jenis = 'guru_pengganti' THEN
        IF p_id_pengganti IS NULL THEN RAISE EXCEPTION 'Tutor pengganti wajib diisi'; END IF;
        UPDATE jadwal_kelas SET id_pengajar_pengganti = p_id_pengganti WHERE id_jadwal = v_jadwal;
        v_pesan := 'Sesi kelas Anda diajar oleh tutor pengganti.';
    ELSIF p_jenis = 'reschedule' THEN
        IF p_id_jadwal_baru IS NULL THEN RAISE EXCEPTION 'Jadwal baru wajib diisi'; END IF;
        IF NOT EXISTS (SELECT 1 FROM jadwal_kelas
                       WHERE id_jadwal = p_id_jadwal_baru AND id_batch = v_batch) THEN
            RAISE EXCEPTION 'Jadwal baru harus berada di batch yang sama';
        END IF;
        UPDATE jadwal_kelas SET status_jadwal = 'dijadwalkan_ulang' WHERE id_jadwal = v_jadwal;
        v_pesan := 'Sesi kelas Anda dijadwalkan ulang. Cek jadwal terbaru.';
    ELSIF p_jenis = 'batal' THEN
        UPDATE jadwal_kelas SET status_jadwal = 'dibatalkan' WHERE id_jadwal = v_jadwal;
        v_pesan := 'Sesi kelas Anda dibatalkan karena tutor berhalangan.';
    ELSE
        RAISE EXCEPTION 'Jenis penyelesaian tidak dikenal: %', p_jenis;
    END IF;

    UPDATE pengajuan_reschedule
       SET status_pengajuan   = 'disetujui',
           jenis_penyelesaian = p_jenis,
           id_jadwal_baru     = CASE WHEN p_jenis = 'reschedule' THEN p_id_jadwal_baru END,
           id_admin_peninjau  = p_id_admin,
           catatan_admin      = p_catatan,
           tanggal_peninjauan = now()
     WHERE id_pengajuan = p_id_pengajuan;

    INSERT INTO notifikasi (id_pengguna, judul, pesan, jenis_notifikasi, tautan)
    SELECT DISTINCT pm.id_pengguna, 'Perubahan jadwal kelas', v_pesan, 'reschedule',
           '/jadwal/' || v_jadwal
    FROM pemesanan pm
    WHERE pm.id_batch = v_batch AND pm.status_pemesanan IN ('aktif','selesai');
END;
$f$;

-- Pratinjau ganti guru massal (tidak mengubah data): sesi 'terjadwal' milik guru lama
-- dari p_dari sampai p_sampai (NULL = semua yang akan datang), dan apakah p_pengganti
-- bisa mengambilnya. bisa = false bila pengganti belum terverifikasi di kategori sesi
-- atau jadwalnya bentrok (kolom masalah menjelaskan). di_luar_ketersediaan hanya informatif.
CREATE FUNCTION fn_cek_ganti_guru_mendatang(
    p_pengajar_lama bigint,
    p_pengganti     bigint,
    p_dari          date DEFAULT current_date,
    p_sampai        date DEFAULT NULL
) RETURNS TABLE (
    id_jadwal bigint, id_batch bigint, tanggal_kelas date,
    waktu_mulai time, waktu_selesai time,
    bisa boolean, masalah text, di_luar_ketersediaan boolean
)
LANGUAGE sql STABLE AS $f$
    WITH sesi AS (
        SELECT j.id_jadwal AS s_id, j.id_batch AS s_batch, j.tanggal_kelas AS s_tgl,
               j.waktu_mulai AS s_mulai, j.waktu_selesai AS s_selesai, j.rentang AS s_rentang,
               k.id_kategori AS s_kategori
        FROM jadwal_kelas j
        JOIN batch_kelas b ON b.id_batch = j.id_batch
        JOIN opsi_kelas o  ON o.id_opsi = b.id_opsi
        JOIN kelas k       ON k.id_kelas = o.id_kelas
        WHERE j.id_pengajar_efektif = p_pengajar_lama
          AND j.status_jadwal = 'terjadwal'
          AND j.tanggal_kelas >= p_dari
          AND (p_sampai IS NULL OR j.tanggal_kelas <= p_sampai)
    ), hasil AS (
        SELECT s.*,
               CASE
                   WHEN p_pengganti = p_pengajar_lama
                       THEN 'Pengganti sama dengan tutor yang berhalangan'
                   WHEN NOT fn_guru_boleh_mengajar(p_pengganti, s.s_kategori, s.s_tgl)
                       THEN 'Pengganti belum terverifikasi (atau kedaluwarsa) di kategori sesi ini'
                   WHEN x.id_jadwal IS NOT NULL
                       THEN 'Bentrok dengan sesi ' || x.id_jadwal || ' milik pengganti'
               END AS s_masalah
        FROM sesi s
        LEFT JOIN LATERAL (
            SELECT t.id_jadwal FROM jadwal_kelas t
            WHERE t.id_pengajar_efektif = p_pengganti
              AND t.status_jadwal IN ('terjadwal','selesai')
              AND t.rentang && s.s_rentang
            LIMIT 1
        ) x ON true
    )
    SELECT h.s_id, h.s_batch, h.s_tgl, h.s_mulai, h.s_selesai,
           h.s_masalah IS NULL, h.s_masalah,
           NOT EXISTS (SELECT 1 FROM ketersediaan_pengajar kt
                       WHERE kt.id_pengajar = p_pengganti
                         AND kt.hari = extract(isodow FROM h.s_tgl)::int
                         AND kt.jam_mulai <= h.s_mulai AND kt.jam_selesai >= h.s_selesai)
    FROM hasil h
    ORDER BY h.s_tgl, h.s_mulai;
$f$;

-- Guru berhalangan beberapa hari: satu pengajuan menyelesaikan SEMUA sesi 'terjadwal'
-- milik guru itu, mulai tanggal sesi yang dilaporkan sampai p_sampai (NULL = seterusnya),
-- dengan satu guru pengganti. Semua atau tidak sama sekali: bila ada sesi yang tidak bisa
-- diambil pengganti (kategori/bentrok), seluruhnya ditolak dan semua masalahnya disebut
-- (periksa dulu dengan fn_cek_ganti_guru_mendatang). Pemilik kelas tidak berubah, hanya
-- id_pengajar_pengganti per sesi, sehingga honor otomatis ke pengganti.
-- Pengajuan guru lain yang masih menunggu untuk sesi-sesi tersebut ikut diselesaikan.
-- Murid terdampak dan guru pengganti mendapat notifikasi. Mengembalikan jumlah sesi.
CREATE FUNCTION fn_ganti_guru_semua_sesi_mendatang(
    p_id_pengajuan bigint,
    p_id_admin     bigint,
    p_id_pengganti bigint,
    p_sampai       date DEFAULT NULL,
    p_catatan      text DEFAULT NULL
) RETURNS int
LANGUAGE plpgsql AS $f$
DECLARE
    v_jadwal   bigint;
    v_jenis_p  text;
    v_status   text;
    v_lama     bigint;
    v_dari     date;
    v_status_j text;
    v_masalah  text;
    v_ids      bigint[];
    v_n        int;
    v_nama     text;
    v_akhir    date;
BEGIN
    SELECT id_jadwal, jenis_pengaju, status_pengajuan
      INTO v_jadwal, v_jenis_p, v_status
    FROM pengajuan_reschedule WHERE id_pengajuan = p_id_pengajuan FOR UPDATE;

    IF v_jadwal IS NULL THEN
        RAISE EXCEPTION 'Pengajuan % tidak ditemukan', p_id_pengajuan;
    END IF;
    IF v_jenis_p <> 'guru' THEN
        RAISE EXCEPTION 'Fungsi ini hanya untuk pengajuan tutor berhalangan';
    END IF;
    IF v_status <> 'menunggu' THEN
        RAISE EXCEPTION 'Pengajuan sudah diproses';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pengguna WHERE id_pengguna = p_id_admin AND peran = 'admin') THEN
        RAISE EXCEPTION 'Penyelesaian harus dilakukan oleh admin';
    END IF;

    SELECT id_pengajar_efektif, tanggal_kelas, status_jadwal INTO v_lama, v_dari, v_status_j
    FROM jadwal_kelas WHERE id_jadwal = v_jadwal;
    IF v_status_j <> 'terjadwal' THEN
        RAISE EXCEPTION 'Sesi yang dilaporkan sudah tidak berstatus terjadwal';
    END IF;
    IF p_sampai IS NOT NULL AND p_sampai < v_dari THEN
        RAISE EXCEPTION 'Tanggal akhir tidak boleh sebelum sesi yang dilaporkan (%)', v_dari;
    END IF;

    SELECT string_agg(to_char(c.tanggal_kelas, 'DD-MM-YYYY') || ' ' || to_char(c.waktu_mulai, 'HH24:MI')
                      || ' (sesi ' || c.id_jadwal || '): ' || c.masalah, '; ' ORDER BY c.tanggal_kelas),
           array_agg(c.id_jadwal)
      INTO v_masalah, v_ids
    FROM fn_cek_ganti_guru_mendatang(v_lama, p_id_pengganti, v_dari, p_sampai) c
    WHERE NOT c.bisa;
    IF v_masalah IS NOT NULL THEN
        RAISE EXCEPTION 'Tutor pengganti tidak bisa mengambil semua sesi: %', v_masalah;
    END IF;

    SELECT array_agg(c.id_jadwal), max(c.tanggal_kelas)
      INTO v_ids, v_akhir
    FROM fn_cek_ganti_guru_mendatang(v_lama, p_id_pengganti, v_dari, p_sampai) c;

    UPDATE jadwal_kelas SET id_pengajar_pengganti = p_id_pengganti
     WHERE id_jadwal = ANY (v_ids);
    GET DIAGNOSTICS v_n = ROW_COUNT;

    UPDATE pengajuan_reschedule
       SET status_pengajuan   = 'disetujui',
           jenis_penyelesaian = 'guru_pengganti',
           id_admin_peninjau  = p_id_admin,
           catatan_admin      = p_catatan,
           tanggal_peninjauan = now()
     WHERE id_pengajuan = p_id_pengajuan;

    UPDATE pengajuan_reschedule
       SET status_pengajuan   = 'disetujui',
           jenis_penyelesaian = 'guru_pengganti',
           id_admin_peninjau  = p_id_admin,
           catatan_admin      = COALESCE(p_catatan || ' | ', '')
                                || 'Diselesaikan bersama pengajuan ' || p_id_pengajuan
                                || ' (ganti tutor semua sesi mendatang)',
           tanggal_peninjauan = now()
     WHERE jenis_pengaju = 'guru' AND status_pengajuan = 'menunggu'
       AND id_jadwal = ANY (v_ids);

    SELECT u.nama_lengkap INTO v_nama
    FROM profil_pengajar pr JOIN pengguna u ON u.id_pengguna = pr.id_pengguna
    WHERE pr.id_pengajar = p_id_pengganti;

    INSERT INTO notifikasi (id_pengguna, judul, pesan, jenis_notifikasi, tautan)
    SELECT pm.id_pengguna, 'Tutor pengganti untuk kelas Anda',
           'Mulai ' || to_char(a.mulai, 'DD-MM-YYYY') || ', ' || a.n
               || ' sesi kelas Anda diajar oleh tutor pengganti (' || v_nama || ').',
           'reschedule', '/pemesanan/' || pm.id_pemesanan
    FROM (SELECT id_batch, min(tanggal_kelas) AS mulai, count(*) AS n
          FROM jadwal_kelas WHERE id_jadwal = ANY (v_ids) GROUP BY id_batch) a
    JOIN pemesanan pm ON pm.id_batch = a.id_batch AND pm.status_pemesanan IN ('aktif','selesai');

    INSERT INTO notifikasi (id_pengguna, judul, pesan, jenis_notifikasi, tautan)
    SELECT pr.id_pengguna, 'Anda ditunjuk sebagai tutor pengganti',
           v_n || ' sesi mengajar dari ' || to_char(v_dari, 'DD-MM-YYYY')
               || ' sampai ' || to_char(v_akhir, 'DD-MM-YYYY') || ' dialihkan kepada Anda.',
           'reschedule', '/jadwal'
    FROM profil_pengajar pr WHERE pr.id_pengajar = p_id_pengganti;

    RETURN v_n;
END;
$f$;

-- =====================================================================
-- G. PROSES OTOMATIS (dipanggil scheduler)
-- =====================================================================

-- Pemesanan lewat batas bayar menjadi kedaluwarsa dan kursi dilepas
-- (kursi hanya dihitung untuk status menunggu_pembayaran/aktif/selesai).
-- Pemesanan yang buktinya masih menunggu verifikasi admin tidak disentuh.
CREATE FUNCTION fn_kedaluwarsakan_pemesanan() RETURNS int
LANGUAGE plpgsql AS $f$
DECLARE
    v_n int;
BEGIN
    UPDATE pemesanan p SET status_pemesanan = 'kedaluwarsa'
     WHERE p.status_pemesanan = 'menunggu_pembayaran'
       AND p.batas_waktu_pembayaran < now()
       AND NOT EXISTS (SELECT 1 FROM pembayaran b
                       WHERE b.id_pemesanan = p.id_pemesanan
                         AND b.status_pembayaran = 'menunggu_verifikasi');
    GET DIAGNOSTICS v_n = ROW_COUNT;
    RETURN v_n;
END;
$f$;

-- Batch yang batas pendaftarannya lewat dan memenuhi kuota minimum ditutup
-- (dibuka -> berjalan). Batch ditunda selama masih ada bukti bayar yang menunggu.
CREATE FUNCTION fn_tutup_pendaftaran_batch() RETURNS int
LANGUAGE plpgsql AS $f$
DECLARE
    v_n int;
BEGIN
    UPDATE batch_kelas b SET status_batch = 'berjalan'
    FROM opsi_kelas o
    WHERE o.id_opsi = b.id_opsi
      AND b.status_batch = 'dibuka'
      AND b.batas_pendaftaran < current_date
      AND NOT EXISTS (SELECT 1 FROM pemesanan pm JOIN pembayaran py ON py.id_pemesanan = pm.id_pemesanan
                      WHERE pm.id_batch = b.id_batch AND py.status_pembayaran = 'menunggu_verifikasi')
      AND (SELECT count(*) FROM peserta_kelas pk JOIN pemesanan pm ON pm.id_pemesanan = pk.id_pemesanan
           WHERE pm.id_batch = b.id_batch AND pm.status_pemesanan = 'aktif') >= o.kuota_minimum;
    GET DIAGNOSTICS v_n = ROW_COUNT;
    RETURN v_n;
END;
$f$;

-- Batch di bawah kuota minimum saat batas pendaftaran lewat dibatalkan, sesinya
-- dibatalkan, dan pembayaran direfund (pembatalan sistem + pengembalian_dana).
-- Ditunda selama masih ada bukti bayar yang menunggu verifikasi.
CREATE FUNCTION fn_batalkan_batch_kurang_kuota() RETURNS int
LANGUAGE plpgsql AS $f$
DECLARE
    r        record;
    pm       record;
    v_batal  bigint;
    v_n      int := 0;
BEGIN
    FOR r IN
        SELECT b.id_batch
        FROM batch_kelas b JOIN opsi_kelas o ON o.id_opsi = b.id_opsi
        WHERE b.status_batch = 'dibuka'
          AND b.batas_pendaftaran < current_date
          AND NOT EXISTS (SELECT 1 FROM pemesanan x JOIN pembayaran py ON py.id_pemesanan = x.id_pemesanan
                          WHERE x.id_batch = b.id_batch AND py.status_pembayaran = 'menunggu_verifikasi')
          AND (SELECT count(*) FROM peserta_kelas pk JOIN pemesanan x ON x.id_pemesanan = pk.id_pemesanan
               WHERE x.id_batch = b.id_batch AND x.status_pemesanan = 'aktif') < o.kuota_minimum
        FOR UPDATE OF b
    LOOP
        UPDATE batch_kelas SET status_batch = 'dibatalkan' WHERE id_batch = r.id_batch;

        FOR pm IN SELECT id_pemesanan, id_pengguna FROM pemesanan
                  WHERE id_batch = r.id_batch AND status_pemesanan = 'aktif'
        LOOP
            INSERT INTO pembatalan_pemesanan
                   (id_pemesanan, id_pengaju, alasan_pembatalan, status_pembatalan, tanggal_peninjauan)
            VALUES (pm.id_pemesanan, NULL,
                    'Batch dibatalkan sistem: kuota minimum tidak terpenuhi', 'disetujui', now())
            RETURNING id_pembatalan INTO v_batal;

            INSERT INTO pengembalian_dana (id_pembatalan, jumlah_refund, sumber, status_refund)
            VALUES (v_batal, fn_hitung_refund(pm.id_pemesanan, 'sistem'), 'sistem', 'menunggu');

            UPDATE pemesanan SET status_pemesanan = 'dibatalkan' WHERE id_pemesanan = pm.id_pemesanan;

            INSERT INTO notifikasi (id_pengguna, judul, pesan, jenis_notifikasi, tautan)
            VALUES (pm.id_pengguna, 'Batch dibatalkan',
                    'Batch dibatalkan karena peserta belum memenuhi kuota minimum. Pembayaran Anda akan direfund.',
                    'pembatalan', '/pemesanan/' || pm.id_pemesanan);
        END LOOP;

        UPDATE pemesanan SET status_pemesanan = 'dibatalkan'
         WHERE id_batch = r.id_batch AND status_pemesanan = 'menunggu_pembayaran';
        UPDATE jadwal_kelas SET status_jadwal = 'dibatalkan'
         WHERE id_batch = r.id_batch AND status_jadwal = 'terjadwal';

        v_n := v_n + 1;
    END LOOP;
    RETURN v_n;
END;
$f$;

-- Pengingat jadwal untuk murid dan guru, p_hari_ke_depan hari sebelum sesi.
-- Aman dipanggil berulang: pengingat untuk sesi yang sama tidak digandakan.
CREATE FUNCTION fn_buat_pengingat_jadwal(p_hari_ke_depan int DEFAULT 1) RETURNS int
LANGUAGE plpgsql AS $f$
DECLARE
    v_n int := 0;
    v_k int;
BEGIN
    INSERT INTO notifikasi (id_pengguna, judul, pesan, jenis_notifikasi, tautan)
    SELECT DISTINCT pm.id_pengguna, 'Pengingat kelas',
           'Kelas "' || r.topik || '" berlangsung pada ' || to_char(j.tanggal_kelas, 'DD-MM-YYYY')
               || ' pukul ' || to_char(j.waktu_mulai, 'HH24:MI') || '.',
           'jadwal', '/jadwal/' || j.id_jadwal
    FROM jadwal_kelas j
    JOIN rincian_materi r ON r.id_materi = j.id_materi
    JOIN pemesanan pm ON pm.id_batch = j.id_batch AND pm.status_pemesanan = 'aktif'
    WHERE j.status_jadwal = 'terjadwal'
      AND j.tanggal_kelas = current_date + p_hari_ke_depan
      AND NOT EXISTS (SELECT 1 FROM notifikasi n
                      WHERE n.id_pengguna = pm.id_pengguna AND n.jenis_notifikasi = 'jadwal'
                        AND n.tautan = '/jadwal/' || j.id_jadwal);
    GET DIAGNOSTICS v_k = ROW_COUNT;  v_n := v_n + v_k;

    INSERT INTO notifikasi (id_pengguna, judul, pesan, jenis_notifikasi, tautan)
    SELECT DISTINCT pr.id_pengguna, 'Pengingat mengajar',
           'Anda mengajar "' || r.topik || '" pada ' || to_char(j.tanggal_kelas, 'DD-MM-YYYY')
               || ' pukul ' || to_char(j.waktu_mulai, 'HH24:MI') || '.',
           'jadwal', '/jadwal/' || j.id_jadwal
    FROM jadwal_kelas j
    JOIN rincian_materi r ON r.id_materi = j.id_materi
    JOIN profil_pengajar pr ON pr.id_pengajar = j.id_pengajar_efektif
    WHERE j.status_jadwal = 'terjadwal'
      AND j.tanggal_kelas = current_date + p_hari_ke_depan
      AND NOT EXISTS (SELECT 1 FROM notifikasi n
                      WHERE n.id_pengguna = pr.id_pengguna AND n.jenis_notifikasi = 'jadwal'
                        AND n.tautan = '/jadwal/' || j.id_jadwal);
    GET DIAGNOSTICS v_k = ROW_COUNT;  v_n := v_n + v_k;
    RETURN v_n;
END;
$f$;

-- =====================================================================
-- H. VIEW
-- =====================================================================

-- Ringkasan kelas: jumlah pertemuan dan rating (hanya ulasan yang tampil).
CREATE VIEW v_kelas_ringkas AS
SELECT k.id_kelas, k.nama_kelas, k.status_kelas,
       (SELECT count(*) FROM rincian_materi r WHERE r.id_kelas = k.id_kelas) AS jumlah_pertemuan,
       u.rating_rata_rata, COALESCE(u.jumlah_ulasan, 0) AS jumlah_ulasan
FROM kelas k
LEFT JOIN LATERAL (
    SELECT round(avg(ul.nilai_ulasan), 2) AS rating_rata_rata, count(*) AS jumlah_ulasan
    FROM ulasan_pengajar ul
    JOIN pemesanan pm ON pm.id_pemesanan = ul.id_pemesanan
    JOIN batch_kelas b ON b.id_batch = pm.id_batch
    JOIN opsi_kelas o ON o.id_opsi = b.id_opsi
    WHERE o.id_kelas = k.id_kelas AND ul.status_ulasan = 'tampil'
) u ON true;

-- Kursi dan tanggal batch.
CREATE VIEW v_batch_ringkas AS
SELECT b.id_batch, b.id_opsi, o.id_kelas, b.nama_batch, b.status_batch, b.batas_pendaftaran,
       o.kuota_minimum, o.kuota_maksimal,
       COALESCE(t.kursi_terpakai, 0)                    AS kursi_terpakai,
       o.kuota_maksimal - COALESCE(t.kursi_terpakai, 0) AS sisa_kursi,
       j.tanggal_mulai, j.tanggal_selesai
FROM batch_kelas b
JOIN opsi_kelas o ON o.id_opsi = b.id_opsi
LEFT JOIN LATERAL (
    SELECT count(*) AS kursi_terpakai
    FROM peserta_kelas pk JOIN pemesanan pm ON pm.id_pemesanan = pk.id_pemesanan
    WHERE pm.id_batch = b.id_batch
      AND pm.status_pemesanan IN ('menunggu_pembayaran','aktif','selesai')
) t ON true
LEFT JOIN LATERAL (
    SELECT min(tanggal_kelas) AS tanggal_mulai, max(tanggal_kelas) AS tanggal_selesai
    FROM jadwal_kelas WHERE id_batch = b.id_batch AND status_jadwal IN ('terjadwal','selesai')
) j ON true;

-- Pemesanan dengan total harga dan total yang sudah dibayar lunas.
CREATE VIEW v_pemesanan_ringkas AS
SELECT pm.id_pemesanan, pm.id_pengguna, pm.id_batch, pm.kode_pemesanan, pm.status_pemesanan,
       pm.harga_satuan,
       (SELECT count(*) FROM peserta_kelas pk WHERE pk.id_pemesanan = pm.id_pemesanan) AS jumlah_peserta,
       pm.harga_satuan * (SELECT count(*) FROM peserta_kelas pk WHERE pk.id_pemesanan = pm.id_pemesanan)
           AS total_harga,
       COALESCE((SELECT sum(py.jumlah_pembayaran) FROM pembayaran py
                 WHERE py.id_pemesanan = pm.id_pemesanan AND py.status_pembayaran = 'lunas'), 0)
           AS total_dibayar
FROM pemesanan pm;

-- Proyeksi margin per opsi kelas pada kuota minimum dan maksimum.
-- markup (%) = (pendapatan - total honor) / total honor x 100.
CREATE VIEW v_proyeksi_margin_opsi AS
WITH x AS (
    SELECT o.id_opsi, o.id_kelas, o.tipe_kelas, o.honor_per_pertemuan, o.harga_paket,
           o.kuota_minimum, o.kuota_maksimal,
           (SELECT count(*) FROM rincian_materi r WHERE r.id_kelas = o.id_kelas) AS jumlah_pertemuan
    FROM opsi_kelas o
)
SELECT id_opsi, id_kelas, tipe_kelas, jumlah_pertemuan, honor_per_pertemuan, harga_paket,
       honor_per_pertemuan * jumlah_pertemuan                          AS total_honor,
       harga_paket * kuota_minimum                                     AS pendapatan_kuota_min,
       harga_paket * kuota_maksimal                                    AS pendapatan_kuota_maks,
       round((harga_paket * kuota_minimum - honor_per_pertemuan * jumlah_pertemuan)
             / NULLIF(honor_per_pertemuan * jumlah_pertemuan, 0) * 100, 2)  AS markup_kuota_min_persen,
       round((harga_paket * kuota_maksimal - honor_per_pertemuan * jumlah_pertemuan)
             / NULLIF(honor_per_pertemuan * jumlah_pertemuan, 0) * 100, 2)  AS markup_kuota_maks_persen,
       (harga_paket * kuota_minimum < honor_per_pertemuan * jumlah_pertemuan) AS rugi_di_kuota_min
FROM x;

-- Sesi yang jatuh di luar jam ketersediaan guru (informatif, tidak memblokir).
CREATE VIEW v_jadwal_di_luar_ketersediaan AS
SELECT j.id_jadwal, j.id_batch, j.id_pengajar_efektif AS id_pengajar,
       j.tanggal_kelas, j.waktu_mulai, j.waktu_selesai
FROM jadwal_kelas j
WHERE j.status_jadwal IN ('terjadwal','selesai')
  AND NOT EXISTS (
      SELECT 1 FROM ketersediaan_pengajar k
      WHERE k.id_pengajar = j.id_pengajar_efektif
        AND k.hari = extract(isodow FROM j.tanggal_kelas)::int
        AND k.jam_mulai <= j.waktu_mulai
        AND k.jam_selesai >= j.waktu_selesai
  );

-- Antrean persetujuan admin: 8 jenis yang masih menunggu.
CREATE VIEW v_antrean_persetujuan AS
SELECT 'pendaftaran_guru'::text AS jenis, pr.id_pengajar AS id_data,
       pr.tanggal_pendaftaran AS tanggal_pengajuan, u.nama_lengkap AS ringkasan
FROM profil_pengajar pr JOIN pengguna u ON u.id_pengguna = pr.id_pengguna
WHERE pr.status_pengajar = 'menunggu'
UNION ALL
SELECT 'keahlian', k.id_keahlian, NULL::timestamptz,
       u.nama_lengkap || ' - ' || COALESCE(k.nama_sertifikat, 'sertifikat')
FROM keahlian_pengajar k
JOIN profil_pengajar pr ON pr.id_pengajar = k.id_pengajar
JOIN pengguna u ON u.id_pengguna = pr.id_pengguna
WHERE k.status_verifikasi = 'menunggu'
UNION ALL
SELECT 'perubahan_profil', c.id_pengajuan, c.tanggal_pengajuan, u.nama_lengkap
FROM pengajuan_perubahan_profil c
JOIN profil_pengajar pr ON pr.id_pengajar = c.id_pengajar
JOIN pengguna u ON u.id_pengguna = pr.id_pengguna
WHERE c.status_pengajuan = 'menunggu'
UNION ALL
SELECT 'reschedule', s.id_pengajuan, s.tanggal_pengajuan, s.jenis_pengaju || ': ' || left(s.alasan, 80)
FROM pengajuan_reschedule s WHERE s.status_pengajuan = 'menunggu'
UNION ALL
SELECT 'pembatalan', b.id_pembatalan, b.tanggal_pengajuan, left(b.alasan_pembatalan, 80)
FROM pembatalan_pemesanan b WHERE b.status_pembatalan = 'menunggu'
UNION ALL
SELECT 'pembayaran', p.id_pembayaran, p.tanggal_pembayaran, pm.kode_pemesanan
FROM pembayaran p JOIN pemesanan pm ON pm.id_pemesanan = p.id_pemesanan
WHERE p.status_pembayaran = 'menunggu_verifikasi'
UNION ALL
SELECT 'refund', d.id_refund, b.tanggal_peninjauan, pm.kode_pemesanan
FROM pengembalian_dana d
JOIN pembatalan_pemesanan b ON b.id_pembatalan = d.id_pembatalan
JOIN pemesanan pm ON pm.id_pemesanan = b.id_pemesanan
WHERE d.status_refund IN ('menunggu','diproses')
UNION ALL
SELECT 'honor', h.id_pembayaran_honor, j.tanggal_kelas::timestamptz, 'Sesi ' || j.id_jadwal
FROM pembayaran_honor_pengajar h JOIN jadwal_kelas j ON j.id_jadwal = h.id_jadwal
WHERE h.status_pembayaran IN ('menunggu','diproses');

-- Tracker murid: timeline pertemuan per peserta (jadwal, kehadiran, progress terbaru).
CREATE VIEW v_tracker_murid AS
SELECT pm.id_pengguna, pm.id_pemesanan, pk.id_peserta, pk.nama_peserta, pm.id_batch,
       r.urutan_pertemuan, r.topik, r.produk_praktik,
       j.id_jadwal, j.tanggal_kelas, j.waktu_mulai, j.status_jadwal,
       kh.status_kehadiran,
       pp.deskripsi_perkembangan, pp.evaluasi, pp.nilai, pp.foto_hasil
FROM pemesanan pm
JOIN peserta_kelas pk ON pk.id_pemesanan = pm.id_pemesanan
JOIN jadwal_kelas j   ON j.id_batch = pm.id_batch AND j.status_jadwal <> 'dijadwalkan_ulang'
JOIN rincian_materi r ON r.id_materi = j.id_materi
LEFT JOIN kehadiran kh ON kh.id_jadwal = j.id_jadwal AND kh.id_peserta = pk.id_peserta
LEFT JOIN LATERAL (
    SELECT * FROM perkembangan_peserta x
    WHERE x.id_jadwal = j.id_jadwal AND x.id_peserta = pk.id_peserta
    ORDER BY x.tanggal_dibuat DESC LIMIT 1
) pp ON true
WHERE pm.status_pemesanan IN ('aktif','selesai');

-- Laporan per batch: pemasukan, honor dibayar, refund selesai, dan profit.
CREATE VIEW v_laporan_batch AS
SELECT b.id_batch, b.nama_batch, o.id_kelas, k.nama_kelas, b.status_batch,
       (SELECT count(*) FROM peserta_kelas pk JOIN pemesanan pm ON pm.id_pemesanan = pk.id_pemesanan
         WHERE pm.id_batch = b.id_batch AND pm.status_pemesanan IN ('aktif','selesai')) AS peserta_aktif,
       m.pemasukan, h.honor_dibayar, d.refund_selesai,
       m.pemasukan - h.honor_dibayar - d.refund_selesai AS profit
FROM batch_kelas b
JOIN opsi_kelas o ON o.id_opsi = b.id_opsi
JOIN kelas k ON k.id_kelas = o.id_kelas
CROSS JOIN LATERAL (
    SELECT COALESCE(sum(py.jumlah_pembayaran), 0) AS pemasukan
    FROM pembayaran py JOIN pemesanan pm ON pm.id_pemesanan = py.id_pemesanan
    WHERE pm.id_batch = b.id_batch AND py.status_pembayaran = 'lunas'
) m
CROSS JOIN LATERAL (
    SELECT COALESCE(sum(hn.jumlah_honor), 0) AS honor_dibayar
    FROM pembayaran_honor_pengajar hn JOIN jadwal_kelas j ON j.id_jadwal = hn.id_jadwal
    WHERE j.id_batch = b.id_batch AND hn.status_pembayaran = 'dibayar'
) h
CROSS JOIN LATERAL (
    SELECT COALESCE(sum(rf.jumlah_refund), 0) AS refund_selesai
    FROM pengembalian_dana rf
    JOIN pembatalan_pemesanan bt ON bt.id_pembatalan = rf.id_pembatalan
    JOIN pemesanan pm ON pm.id_pemesanan = bt.id_pemesanan
    WHERE pm.id_batch = b.id_batch AND rf.status_refund = 'selesai'
) d;

-- =====================================================================
-- I. KETERANGAN OBJEK (dipakai untuk dokumentasi)
-- =====================================================================
COMMENT ON FUNCTION fn_pengaturan_angka(text) IS 'Membaca nilai angka dari tabel pengaturan';
COMMENT ON FUNCTION fn_guru_boleh_mengajar(bigint, bigint, date) IS 'Guru aktif dengan keahlian terverifikasi dan belum kedaluwarsa di kategori itu';
COMMENT ON FUNCTION fn_hitung_refund(bigint, text, date) IS 'Menghitung refund: murid (kebijakan pengaturan), guru (proporsional sesi tersisa), sistem (100%)';
COMMENT ON FUNCTION fn_selesaikan_guru_berhalangan(bigint, bigint, text, bigint, bigint, text) IS 'Admin menyelesaikan laporan guru berhalangan (pengganti, reschedule, atau batal) dan memberi notifikasi murid; hanya untuk guru';
COMMENT ON FUNCTION fn_cek_ganti_guru_mendatang(bigint, bigint, date, date) IS 'Pratinjau ganti guru massal: sesi terjadwal guru lama, apakah pengganti bisa mengambilnya (kategori, bentrok), tanpa mengubah data';
COMMENT ON FUNCTION fn_ganti_guru_semua_sesi_mendatang(bigint, bigint, bigint, date, text) IS 'Admin mengganti guru berhalangan di semua sesi terjadwal (dari sesi yang dilaporkan sampai tanggal akhir) dengan satu pengganti; semua atau tidak sama sekali; notifikasi murid dan pengganti';
COMMENT ON FUNCTION fn_kedaluwarsakan_pemesanan() IS 'Scheduler: pemesanan lewat batas bayar menjadi kedaluwarsa dan kursi dilepas';
COMMENT ON FUNCTION fn_tutup_pendaftaran_batch() IS 'Scheduler: menutup pendaftaran batch (dibuka menjadi berjalan) bila kuota minimum terpenuhi dan tidak ada bukti bayar tertunda';
COMMENT ON FUNCTION fn_batalkan_batch_kurang_kuota() IS 'Scheduler: membatalkan batch di bawah kuota minimum dan membuat refund sistem, setelah bukti bayar tertunda selesai';
COMMENT ON FUNCTION fn_buat_pengingat_jadwal(int) IS 'Scheduler: notifikasi pengingat jadwal untuk murid dan guru';

COMMENT ON VIEW v_kelas_ringkas IS 'Jumlah pertemuan dan rating rata-rata kelas';
COMMENT ON VIEW v_batch_ringkas IS 'Kursi terpakai, sisa kursi, tanggal mulai dan selesai batch';
COMMENT ON VIEW v_pemesanan_ringkas IS 'Pemesanan dengan total harga dan total dibayar';
COMMENT ON VIEW v_proyeksi_margin_opsi IS 'Markup opsi kelas di kuota minimum dan maksimum, dengan penanda rugi_di_kuota_min';
COMMENT ON VIEW v_jadwal_di_luar_ketersediaan IS 'Sesi di luar jam ketersediaan guru (informatif)';
COMMENT ON VIEW v_antrean_persetujuan IS 'Antrean admin: 8 jenis pengajuan yang menunggu';
COMMENT ON VIEW v_tracker_murid IS 'Timeline pertemuan per peserta: jadwal, kehadiran, progress';
COMMENT ON VIEW v_laporan_batch IS 'Pemasukan, honor dibayar, refund selesai, dan profit per batch';

COMMENT ON TRIGGER trg_kelas_cek_guru ON kelas IS 'Guru pemilik harus terverifikasi di kategori kelas';
COMMENT ON TRIGGER trg_kelas_kunci_guru ON kelas IS 'Guru kelas terkunci selama ada sesi terjadwal';
COMMENT ON TRIGGER trg_materi_kunci_durasi ON rincian_materi IS 'Durasi materi terkunci selama ada sesi terjadwal';
COMMENT ON TRIGGER trg_batch_cek_guru ON batch_kelas IS 'Batch baru hanya jika keahlian guru masih berlaku';
COMMENT ON TRIGGER trg_jadwal_hitung ON jadwal_kelas IS 'Mengisi waktu_selesai dan id_pengajar_efektif, validasi materi dan guru pengganti';
COMMENT ON TRIGGER trg_jadwal_selesai ON jadwal_kelas IS 'Semua sesi terlaksana: batch dan pemesanan menjadi selesai';
COMMENT ON TRIGGER trg_pemesanan_cek ON pemesanan IS 'Batch harus dibuka; mengisi snapshot harga, batas bayar, kode pemesanan';
COMMENT ON TRIGGER trg_peserta_kuota ON peserta_kelas IS 'Penjaga kursi dengan lock batch; error 23514 jika penuh';
COMMENT ON TRIGGER trg_pembayaran_verifikasi ON pembayaran IS 'Verifikasi wajib mencatat admin dan waktu';
COMMENT ON TRIGGER trg_pembayaran_lunas ON pembayaran IS 'Pembayaran lunas mengaktifkan pemesanan';
COMMENT ON TRIGGER trg_honor_isi ON pembayaran_honor_pengajar IS 'Honor hanya untuk sesi selesai; mengisi id_pengajar dan snapshot honor';
COMMENT ON TRIGGER trg_honor_buat ON jadwal_kelas IS 'Sesi selesai: tagihan honor dibuat otomatis berstatus menunggu admin';
COMMENT ON TRIGGER trg_honor_proses ON pembayaran_honor_pengajar IS 'Honor diproses atau dibayar hanya oleh admin; tanggal bayar terisi otomatis';
COMMENT ON TRIGGER trg_honor_notifikasi ON pembayaran_honor_pengajar IS 'Honor dibayar: notifikasi untuk guru penerima';
COMMENT ON TRIGGER trg_kunci_pembayaran ON pembayaran IS 'Pembayaran lunas tidak boleh diubah atau dihapus';
COMMENT ON TRIGGER trg_kunci_refund ON pengembalian_dana IS 'Refund selesai tidak boleh diubah atau dihapus';
COMMENT ON TRIGGER trg_kunci_honor ON pembayaran_honor_pengajar IS 'Honor dibayar tidak boleh diubah atau dihapus';
COMMENT ON TRIGGER trg_kehadiran_cek_peserta ON kehadiran IS 'Peserta harus terdaftar di batch jadwal';
COMMENT ON TRIGGER trg_perkembangan_cek_peserta ON perkembangan_peserta IS 'Peserta harus terdaftar di batch jadwal';
COMMENT ON TRIGGER trg_reschedule_cek_pengaju ON pengajuan_reschedule IS 'Pengaju sesuai jenis_pengaju (murid pemilik pemesanan atau guru pengajar sesi)';
COMMENT ON TRIGGER trg_pengajuan_guru_notif_admin ON pengajuan_reschedule IS 'Guru melapor berhalangan: notifikasi ke semua admin aktif';
COMMENT ON TRIGGER trg_ulasan_cek ON ulasan_pengajar IS 'Ulasan hanya untuk pemesanan selesai';
