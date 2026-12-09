-- Membongkar seluruh objek skema Baking Class (dipakai migration down()).
-- Tidak menyentuh tabel Laravel (migrations, personal_access_tokens, dst.).
DROP TABLE IF EXISTS batch_kelas,
  favorit_kelas,
  jadwal_kelas,
  kategori_kelas,
  keahlian_pengajar,
  kehadiran,
  kelas,
  ketersediaan_pengajar,
  notifikasi,
  opsi_kelas,
  pembatalan_pemesanan,
  pembayaran,
  pembayaran_honor_pengajar,
  pemesanan,
  pengajuan_perubahan_profil,
  pengajuan_reschedule,
  pengaturan,
  pengembalian_dana,
  pengguna,
  perkembangan_peserta,
  peserta_kelas,
  profil_pengajar,
  rincian_materi,
  riwayat_aktivitas_admin,
  ulasan_pengajar CASCADE;   -- view ikut terhapus

DO $$
DECLARE r record;
BEGIN
    FOR r IN SELECT p.oid::regprocedure AS fn FROM pg_proc p
             WHERE p.pronamespace = 'public'::regnamespace AND p.proname LIKE 'fn\_%'
    LOOP
        EXECUTE 'DROP FUNCTION IF EXISTS ' || r.fn || ' CASCADE';
    END LOOP;
END $$;
