-- =====================================================================
-- PATCH: (1) batch private untuk opsi "individu", (2) info rekening & QRIS
-- Aman dijalankan berulang kali (idempoten). Tidak menghapus data apa pun.
--   psql -U postgres -d NAMA_DATABASE -f patch_batch_private_dan_info_bayar.sql
-- =====================================================================

-- 1) Info pembayaran yang ditampilkan ke murid. Ubah nilainya lewat
--    Dashboard Admin > Pengaturan (atau UPDATE langsung).
INSERT INTO pengaturan (kunci, nilai, deskripsi) VALUES
 ('bayar_bank',        'BCA',                  'Bank tujuan transfer'),
 ('bayar_rekening',    '1234567890',           'Nomor rekening tujuan transfer (GANTI dengan rekening asli)'),
 ('bayar_atas_nama',   'Talenta Baking Class', 'Nama pemilik rekening tujuan'),
 ('bayar_qris_gambar', 'assets/qris.png',      'Lokasi gambar QRIS, relatif terhadap folder frontend')
ON CONFLICT (kunci) DO NOTHING;

-- 2) Batch private: untuk tiap kelas terbit yang opsi individunya belum punya batch,
--    buat "Batch Private" dengan jam yang sama seperti batch kelompok tetapi di hari
--    Selasa/Kamis (batch kelompok jatuh di Senin/Rabu/Jumat), jadi tidak bentrok.
DO $$
DECLARE
    o      record;
    ref    record;
    v_awal date;
    v_batch bigint;
BEGIN
    FOR o IN
        SELECT op.id_opsi, op.id_kelas
        FROM opsi_kelas op
        JOIN kelas k ON k.id_kelas = op.id_kelas
        WHERE op.tipe_kelas = 'individu' AND op.status_opsi = 'aktif'
          AND k.status_kelas = 'dipublikasikan' AND k.dihapus_pada IS NULL
          AND NOT EXISTS (SELECT 1 FROM batch_kelas b WHERE b.id_opsi = op.id_opsi)
    LOOP
        BEGIN  -- subtransaksi: kalau satu kelas gagal, kelas lain tetap diproses
            SELECT min(j.tanggal_kelas) AS tgl,
                   (array_agg(j.waktu_mulai ORDER BY j.tanggal_kelas))[1] AS jam
              INTO ref
            FROM jadwal_kelas j
            JOIN batch_kelas b ON b.id_batch = j.id_batch
            JOIN opsi_kelas k  ON k.id_opsi = b.id_opsi
            WHERE k.id_kelas = o.id_kelas AND k.tipe_kelas = 'kelompok';

            IF ref.tgl IS NULL THEN
                RAISE NOTICE 'Kelas % dilewati: batch kelompok belum punya jadwal', o.id_kelas;
                CONTINUE;
            END IF;

            v_awal := ref.tgl + 1;
            WHILE extract(isodow FROM v_awal) NOT IN (2, 4) LOOP
                v_awal := v_awal + 1;
            END LOOP;

            INSERT INTO batch_kelas (id_opsi, nama_batch, batas_pendaftaran, status_batch)
            VALUES (o.id_opsi, 'Batch Private', v_awal - 2, 'dibuka')
            RETURNING id_batch INTO v_batch;

            INSERT INTO jadwal_kelas (id_batch, id_materi, tanggal_kelas, waktu_mulai, catatan)
            SELECT v_batch, m.id_materi, v_awal + (m.urutan_pertemuan - 1) * 7, ref.jam,
                   'Harap hadir 15 menit sebelum kelas dimulai.'
            FROM rincian_materi m WHERE m.id_kelas = o.id_kelas
            ORDER BY m.urutan_pertemuan;

            RAISE NOTICE 'Batch Private dibuat untuk kelas % (batch %)', o.id_kelas, v_batch;
        EXCEPTION WHEN OTHERS THEN
            RAISE NOTICE 'Kelas % gagal: %', o.id_kelas, SQLERRM;
        END;
    END LOOP;
END $$;
