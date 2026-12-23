DO $patch$
BEGIN
    IF to_regtype('jenis_kategori') IS NULL THEN
        CREATE TYPE jenis_kategori AS ENUM ('Roti','Pastry','Cake','Cookies','Kue Tradisional','Dessert');
    END IF;
END $patch$;

CREATE TABLE IF NOT EXISTS catatan_jadwal (
    id_catatan  bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pengajar bigint NOT NULL REFERENCES profil_pengajar (id_pengajar),
    tanggal     date NOT NULL,
    isi         text NOT NULL,
    UNIQUE (id_pengajar, tanggal)
);

DO $patch$
DECLARE v_asing text;
BEGIN
    IF to_regclass('kategori_kelas') IS NULL THEN RETURN; END IF;

    SELECT string_agg(DISTINCT c.nama_kategori, ', ') INTO v_asing
    FROM kategori_kelas c
    WHERE c.id_kategori IN (SELECT id_kategori FROM kelas UNION SELECT id_kategori FROM keahlian_pengajar)
      AND c.nama_kategori <> ALL (enum_range(NULL::jenis_kategori)::text[]);
    IF v_asing IS NOT NULL THEN
        RAISE EXCEPTION 'Kategori ini masih dipakai tapi tidak ada di enum: %. Ganti dulu kategorinya.', v_asing;
    END IF;

    DROP TRIGGER IF EXISTS trg_kelas_cek_guru ON kelas;
    ALTER TABLE kelas ADD COLUMN kategori jenis_kategori;
    ALTER TABLE keahlian_pengajar ADD COLUMN kategori jenis_kategori;
    UPDATE kelas x SET kategori = c.nama_kategori::jenis_kategori FROM kategori_kelas c WHERE c.id_kategori = x.id_kategori;
    UPDATE keahlian_pengajar x SET kategori = c.nama_kategori::jenis_kategori FROM kategori_kelas c WHERE c.id_kategori = x.id_kategori;
    ALTER TABLE kelas ALTER COLUMN kategori SET NOT NULL, DROP COLUMN id_kategori;
    ALTER TABLE keahlian_pengajar ALTER COLUMN kategori SET NOT NULL, DROP COLUMN id_kategori,
        ADD CONSTRAINT keahlian_pengajar_id_pengajar_kategori_key UNIQUE (id_pengajar, kategori);
    CREATE INDEX ix_kelas_kategori ON kelas (kategori);
    DROP TABLE kategori_kelas;
    DROP FUNCTION IF EXISTS fn_guru_boleh_mengajar(bigint, bigint, date);
END $patch$;

CREATE OR REPLACE FUNCTION fn_guru_boleh_mengajar(
    p_pengajar bigint, p_kategori jenis_kategori, p_tanggal date DEFAULT current_date
) RETURNS boolean
LANGUAGE sql STABLE AS $f$
    SELECT EXISTS (
        SELECT 1
        FROM profil_pengajar pr
        JOIN keahlian_pengajar k ON k.id_pengajar = pr.id_pengajar
        WHERE pr.id_pengajar = p_pengajar
          AND pr.status_pengajar = 'aktif'
          AND k.kategori = p_kategori
          AND k.status_verifikasi = 'terverifikasi'
          AND (k.masa_berlaku IS NULL OR k.masa_berlaku >= p_tanggal)
    );
$f$;

CREATE OR REPLACE FUNCTION fn_kelas_cek_guru() RETURNS trigger
LANGUAGE plpgsql AS $f$
BEGIN
    IF TG_OP = 'INSERT'
       OR NEW.id_pengajar IS DISTINCT FROM OLD.id_pengajar
       OR NEW.kategori IS DISTINCT FROM OLD.kategori THEN
        IF NOT fn_guru_boleh_mengajar(NEW.id_pengajar, NEW.kategori) THEN
            RAISE EXCEPTION 'Tutor belum terverifikasi (atau keahlian kedaluwarsa) di kategori ini';
        END IF;
    END IF;
    RETURN NEW;
END;
$f$;

CREATE OR REPLACE FUNCTION fn_batch_cek_guru() RETURNS trigger
LANGUAGE plpgsql AS $f$
DECLARE
    v_pengajar bigint;
    v_kategori jenis_kategori;
BEGIN
    SELECT k.id_pengajar, k.kategori INTO v_pengajar, v_kategori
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
    v_kategori  jenis_kategori;
    v_materi_k  bigint;
    v_durasi    int;
BEGIN
    SELECT k.id_kelas, k.id_pengajar, k.kategori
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
               k.kategori AS s_kategori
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

DROP TRIGGER IF EXISTS trg_kelas_cek_guru ON kelas;
CREATE TRIGGER trg_kelas_cek_guru
    BEFORE INSERT OR UPDATE OF id_pengajar, kategori ON kelas
    FOR EACH ROW EXECUTE FUNCTION fn_kelas_cek_guru();
