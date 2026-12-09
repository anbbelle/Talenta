-- Ganti teks "guru" jadi "tutor" pada fungsi database yang sudah terpasang. Data tidak dihapus.
BEGIN;

CREATE OR REPLACE FUNCTION fn_kelas_cek_guru() RETURNS trigger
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

CREATE OR REPLACE FUNCTION fn_kelas_kunci_guru() RETURNS trigger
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

CREATE OR REPLACE FUNCTION fn_batch_cek_guru() RETURNS trigger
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

CREATE OR REPLACE FUNCTION fn_jadwal_hitung() RETURNS trigger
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

CREATE OR REPLACE FUNCTION fn_reschedule_cek_pengaju() RETURNS trigger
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

CREATE OR REPLACE FUNCTION fn_pengajuan_guru_notif_admin() RETURNS trigger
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

CREATE OR REPLACE FUNCTION fn_selesaikan_guru_berhalangan(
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

CREATE OR REPLACE FUNCTION fn_cek_ganti_guru_mendatang(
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

CREATE OR REPLACE FUNCTION fn_ganti_guru_semua_sesi_mendatang(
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

COMMIT;
