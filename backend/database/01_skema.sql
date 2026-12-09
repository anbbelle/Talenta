-- =====================================================================
-- 01_skema.sql  |  Platform Baking Class  |  diuji di PostgreSQL 16
-- 25 tabel, constraint, dan isi awal tabel pengaturan.
-- Dibuat ulang dari dokumen "Perancangan Sistem Platform Baking Class".
-- Jalankan lebih dulu, lalu 02_fungsi_view_trigger.sql.
--   psql -d nama_database -f 01_skema.sql
-- =====================================================================

CREATE EXTENSION IF NOT EXISTS btree_gist;   -- untuk EXCLUDE (bentrok jadwal)

-- ---------------------------------------------------------------------
-- AKUN
-- ---------------------------------------------------------------------
CREATE TABLE pengguna (
    id_pengguna              bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nama_lengkap             varchar(150) NOT NULL,
    email                    varchar(190) NOT NULL,
    kata_sandi               varchar(255) NOT NULL,            -- di-hash oleh aplikasi
    remember_token           varchar(100),
    nomor_telepon            varchar(30),
    peran                    varchar(10)  NOT NULL
                             CHECK (peran IN ('admin','pengajar','murid')),
    status_akun              varchar(12)  NOT NULL DEFAULT 'aktif'
                             CHECK (status_akun IN ('aktif','nonaktif','diblokir')),
    email_terverifikasi_pada timestamptz,
    terakhir_login           timestamptz,
    tanggal_dibuat           timestamptz  NOT NULL DEFAULT now(),
    dihapus_pada             timestamptz,
    UNIQUE (id_pengguna, peran)            -- target FK komposit (id + peran)
);
CREATE UNIQUE INDEX ux_pengguna_email ON pengguna (lower(email));

CREATE TABLE kategori_kelas (
    id_kategori     bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nama_kategori   varchar(100) NOT NULL UNIQUE,
    deskripsi       text,
    ikon            varchar(100),
    status_kategori varchar(10) NOT NULL DEFAULT 'aktif'
                    CHECK (status_kategori IN ('aktif','nonaktif'))
);

CREATE TABLE profil_pengajar (
    id_pengajar           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pengguna           bigint NOT NULL UNIQUE,
    id_admin_peninjau     bigint,
    peran_pengajar        varchar(10) GENERATED ALWAYS AS ('pengajar') STORED,
    peran_admin           varchar(10) GENERATED ALWAYS AS ('admin') STORED,
    biografi              text,
    pendidikan            varchar(200),
    pengalaman_tahun      int CHECK (pengalaman_tahun >= 0),
    alamat                text,
    kota                  varchar(100),
    foto_profil           varchar(255),
    file_cv               varchar(255),   -- CV guru (disimpan privat, hanya admin yang bisa mengunduh)
    biaya_yang_diajukan   numeric(14,2) CHECK (biaya_yang_diajukan >= 0),
    nama_bank             varchar(100),
    nomor_rekening        varchar(50),
    nama_pemilik_rekening varchar(150),
    status_pengajar       varchar(10) NOT NULL DEFAULT 'menunggu'
                          CHECK (status_pengajar IN ('menunggu','revisi','aktif','ditolak','nonaktif')),
    catatan_admin         text,
    tanggal_pendaftaran   timestamptz NOT NULL DEFAULT now(),
    tanggal_peninjauan    timestamptz,
    -- FK komposit: akun harus berperan pengajar / admin
    FOREIGN KEY (id_pengguna, peran_pengajar)       REFERENCES pengguna (id_pengguna, peran),
    FOREIGN KEY (id_admin_peninjau, peran_admin)    REFERENCES pengguna (id_pengguna, peran)
);

CREATE TABLE keahlian_pengajar (
    id_keahlian        bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pengajar        bigint NOT NULL REFERENCES profil_pengajar (id_pengajar),
    id_kategori        bigint NOT NULL REFERENCES kategori_kelas (id_kategori),
    id_admin_peninjau  bigint REFERENCES pengguna (id_pengguna),
    nama_sertifikat    varchar(200),
    lembaga_penerbit   varchar(200),
    file_sertifikat    varchar(255),
    tanggal_terbit     date,
    masa_berlaku       date,
    portofolio         varchar(255),
    status_verifikasi  varchar(15) NOT NULL DEFAULT 'menunggu'
                       CHECK (status_verifikasi IN ('menunggu','terverifikasi','ditolak')),
    catatan_admin      text,
    tanggal_peninjauan timestamptz,
    UNIQUE (id_pengajar, id_kategori)
);

CREATE TABLE ketersediaan_pengajar (
    id_ketersediaan bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pengajar     bigint   NOT NULL REFERENCES profil_pengajar (id_pengajar),
    hari            smallint NOT NULL CHECK (hari BETWEEN 1 AND 7),   -- ISO, 1 = Senin
    jam_mulai       time     NOT NULL,
    jam_selesai     time     NOT NULL,
    catatan         text,
    CHECK (jam_selesai > jam_mulai),
    -- rentang ketersediaan guru di hari yang sama tidak boleh tumpang tindih
    CONSTRAINT ex_ketersediaan_tumpang_tindih EXCLUDE USING gist (
        id_pengajar WITH =,
        hari WITH =,
        tsrange(DATE '2000-01-01' + jam_mulai, DATE '2000-01-01' + jam_selesai) WITH &&
    )
);

CREATE TABLE pengajuan_perubahan_profil (
    id_pengajuan       bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pengajar        bigint NOT NULL REFERENCES profil_pengajar (id_pengajar),
    id_admin_peninjau  bigint REFERENCES pengguna (id_pengguna),
    data_perubahan     jsonb  NOT NULL,
    status_pengajuan   varchar(10) NOT NULL DEFAULT 'menunggu'
                       CHECK (status_pengajuan IN ('menunggu','disetujui','ditolak')),
    catatan_admin      text,
    tanggal_pengajuan  timestamptz NOT NULL DEFAULT now(),
    tanggal_peninjauan timestamptz
);

-- ---------------------------------------------------------------------
-- KATALOG
-- ---------------------------------------------------------------------
CREATE TABLE kelas (
    id_kelas         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pengajar      bigint NOT NULL REFERENCES profil_pengajar (id_pengajar),
    id_kategori      bigint NOT NULL REFERENCES kategori_kelas (id_kategori),
    nama_kelas       varchar(200) NOT NULL,
    slug             varchar(220) NOT NULL UNIQUE,
    deskripsi        text,
    level            varchar(10) NOT NULL DEFAULT 'dasar'
                     CHECK (level IN ('dasar','menengah','lanjutan')),
    tipe_pelaksanaan varchar(10) NOT NULL DEFAULT 'tatap_muka'
                     CHECK (tipe_pelaksanaan IN ('tatap_muka','online')),
    nama_lokasi      varchar(200),
    alamat_lengkap   text,
    kota             varchar(100),
    persyaratan      text,
    gambar_kelas     varchar(255),
    status_kelas     varchar(15) NOT NULL DEFAULT 'draf'
                     CHECK (status_kelas IN ('draf','dipublikasikan','diarsipkan')),
    tanggal_dibuat   timestamptz NOT NULL DEFAULT now(),
    dihapus_pada     timestamptz
);

CREATE TABLE rincian_materi (
    id_materi          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_kelas           bigint NOT NULL REFERENCES kelas (id_kelas),
    urutan_pertemuan   int    NOT NULL CHECK (urutan_pertemuan > 0),
    topik              varchar(200) NOT NULL,
    produk_praktik     varchar(200),
    deskripsi          text,
    alat_bahan         text,
    durasi_menit       int    NOT NULL CHECK (durasi_menit BETWEEN 1 AND 1380),
    tanggal_diperbarui timestamptz NOT NULL DEFAULT now(),
    UNIQUE (id_kelas, urutan_pertemuan)
);

CREATE TABLE opsi_kelas (
    id_opsi             bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_kelas            bigint NOT NULL REFERENCES kelas (id_kelas),
    tipe_kelas          varchar(10) NOT NULL CHECK (tipe_kelas IN ('individu','kelompok')),
    honor_per_pertemuan numeric(14,2) NOT NULL CHECK (honor_per_pertemuan >= 0),
    kuota_minimum       int NOT NULL CHECK (kuota_minimum >= 1),
    kuota_maksimal      int NOT NULL,
    status_opsi         varchar(10) NOT NULL DEFAULT 'aktif'
                        CHECK (status_opsi IN ('aktif','nonaktif')),
    harga_paket         numeric(14,2) NOT NULL CHECK (harga_paket > 0),  -- diisi admin langsung
    UNIQUE (id_kelas, tipe_kelas),
    CHECK (kuota_maksimal >= kuota_minimum),
    CHECK (tipe_kelas <> 'individu' OR kuota_maksimal = 1)
);

CREATE TABLE batch_kelas (
    id_batch          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_opsi           bigint NOT NULL REFERENCES opsi_kelas (id_opsi),
    nama_batch        varchar(150) NOT NULL,
    batas_pendaftaran date NOT NULL,
    status_batch      varchar(10) NOT NULL DEFAULT 'dibuka'
                      CHECK (status_batch IN ('dibuka','berjalan','selesai','dibatalkan'))
);

CREATE TABLE jadwal_kelas (
    id_jadwal             bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_batch              bigint NOT NULL REFERENCES batch_kelas (id_batch),
    id_materi             bigint NOT NULL REFERENCES rincian_materi (id_materi),
    id_pengajar_pengganti bigint REFERENCES profil_pengajar (id_pengajar),
    tanggal_kelas         date NOT NULL,
    waktu_mulai           time NOT NULL,
    status_jadwal         varchar(20) NOT NULL DEFAULT 'terjadwal'
                          CHECK (status_jadwal IN ('terjadwal','selesai','dijadwalkan_ulang','dibatalkan')),
    catatan               text,
    -- diisi trigger trg_jadwal_hitung (BEFORE INSERT/UPDATE)
    waktu_selesai         time   NOT NULL,
    id_pengajar_efektif   bigint NOT NULL REFERENCES profil_pengajar (id_pengajar),
    rentang               tsrange GENERATED ALWAYS AS (
                              tsrange(tanggal_kelas + waktu_mulai, tanggal_kelas + waktu_selesai)
                          ) STORED,
    -- satu guru tidak boleh punya dua sesi aktif yang bentrok
    CONSTRAINT ex_jadwal_guru_bentrok EXCLUDE USING gist (
        id_pengajar_efektif WITH =,
        rentang WITH &&
    ) WHERE (status_jadwal IN ('terjadwal','selesai'))
);

-- ---------------------------------------------------------------------
-- TRANSAKSI
-- ---------------------------------------------------------------------
CREATE TABLE pemesanan (
    id_pemesanan           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pengguna            bigint NOT NULL,
    peran_murid            varchar(10) GENERATED ALWAYS AS ('murid') STORED,
    id_batch               bigint NOT NULL REFERENCES batch_kelas (id_batch),
    kode_pemesanan         varchar(40) NOT NULL UNIQUE,         -- sekaligus nomor invoice
    harga_satuan           numeric(14,2) NOT NULL CHECK (harga_satuan > 0),  -- snapshot
    tanggal_pemesanan      timestamptz NOT NULL DEFAULT now(),
    batas_waktu_pembayaran timestamptz NOT NULL,
    status_pemesanan       varchar(20) NOT NULL DEFAULT 'menunggu_pembayaran'
                           CHECK (status_pemesanan IN
                                 ('menunggu_pembayaran','aktif','selesai','dibatalkan','kedaluwarsa')),
    catatan_murid          text,
    FOREIGN KEY (id_pengguna, peran_murid) REFERENCES pengguna (id_pengguna, peran)
);
-- satu murid hanya boleh punya satu pemesanan aktif per batch
CREATE UNIQUE INDEX ux_pemesanan_aktif_murid_batch
    ON pemesanan (id_pengguna, id_batch)
    WHERE status_pemesanan IN ('menunggu_pembayaran','aktif','selesai');

CREATE TABLE peserta_kelas (
    id_peserta     bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pemesanan   bigint NOT NULL REFERENCES pemesanan (id_pemesanan),
    nama_peserta   varchar(150) NOT NULL,
    nomor_telepon  varchar(30),
    catatan_alergi text
);

CREATE TABLE pembayaran (
    id_pembayaran        bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pemesanan         bigint NOT NULL REFERENCES pemesanan (id_pemesanan),
    id_admin_verifikator bigint,
    peran_admin          varchar(10) GENERATED ALWAYS AS ('admin') STORED,
    nomor_transaksi      varchar(100),
    metode_pembayaran    varchar(15) NOT NULL CHECK (metode_pembayaran IN ('transfer_bank','qris')),
    nama_bank_pengirim   varchar(100),
    jumlah_pembayaran    numeric(14,2) NOT NULL CHECK (jumlah_pembayaran > 0),
    bukti_pembayaran     varchar(255),
    status_pembayaran    varchar(20) NOT NULL DEFAULT 'menunggu_verifikasi'
                         CHECK (status_pembayaran IN
                               ('menunggu_verifikasi','lunas','ditolak','kedaluwarsa')),
    catatan_verifikasi   text,
    tanggal_pembayaran   timestamptz NOT NULL DEFAULT now(),
    tanggal_verifikasi   timestamptz,
    FOREIGN KEY (id_admin_verifikator, peran_admin) REFERENCES pengguna (id_pengguna, peran)
);
CREATE UNIQUE INDEX ux_pembayaran_nomor_transaksi
    ON pembayaran (nomor_transaksi) WHERE nomor_transaksi IS NOT NULL;
-- satu pemesanan hanya boleh punya satu pembayaran "hidup" (belum ditolak/kedaluwarsa)
CREATE UNIQUE INDEX ux_pembayaran_hidup
    ON pembayaran (id_pemesanan)
    WHERE status_pembayaran IN ('menunggu_verifikasi','lunas');

CREATE TABLE pembayaran_honor_pengajar (
    id_pembayaran_honor bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_jadwal           bigint NOT NULL UNIQUE REFERENCES jadwal_kelas (id_jadwal),
    id_pengajar         bigint NOT NULL REFERENCES profil_pengajar (id_pengajar),  -- diisi trigger
    id_admin_pemroses   bigint,
    peran_admin         varchar(10) GENERATED ALWAYS AS ('admin') STORED,
    jumlah_honor        numeric(14,2) NOT NULL CHECK (jumlah_honor >= 0),          -- snapshot
    status_pembayaran   varchar(10) NOT NULL DEFAULT 'menunggu'
                        CHECK (status_pembayaran IN ('menunggu','diproses','dibayar')),
    nomor_referensi     varchar(100),
    bukti_pembayaran    varchar(255),
    tanggal_pembayaran  timestamptz,
    FOREIGN KEY (id_admin_pemroses, peran_admin) REFERENCES pengguna (id_pengguna, peran)
);

-- ---------------------------------------------------------------------
-- PELAKSANAAN
-- ---------------------------------------------------------------------
CREATE TABLE kehadiran (
    id_kehadiran     bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_jadwal        bigint NOT NULL REFERENCES jadwal_kelas (id_jadwal),
    id_peserta       bigint NOT NULL REFERENCES peserta_kelas (id_peserta),
    status_kehadiran varchar(10) NOT NULL
                     CHECK (status_kehadiran IN ('hadir','izin','sakit','alpa','susulan')),
    keterangan       text,
    waktu_pencatatan timestamptz NOT NULL DEFAULT now(),
    UNIQUE (id_jadwal, id_peserta)
);

CREATE TABLE perkembangan_peserta (
    id_perkembangan        bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_peserta             bigint NOT NULL REFERENCES peserta_kelas (id_peserta),
    id_jadwal              bigint NOT NULL REFERENCES jadwal_kelas (id_jadwal),
    deskripsi_perkembangan text,
    evaluasi               text,
    nilai                  int CHECK (nilai BETWEEN 0 AND 100),
    foto_hasil             varchar(255),
    tanggal_dibuat         timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE pengajuan_reschedule (
    id_pengajuan       bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_jadwal          bigint NOT NULL REFERENCES jadwal_kelas (id_jadwal),
    id_pemesanan       bigint REFERENCES pemesanan (id_pemesanan),
    id_pengaju         bigint NOT NULL REFERENCES pengguna (id_pengguna),
    jenis_pengaju      varchar(10) NOT NULL CHECK (jenis_pengaju IN ('murid','guru')),
    id_jadwal_baru     bigint REFERENCES jadwal_kelas (id_jadwal),
    id_admin_peninjau  bigint REFERENCES pengguna (id_pengguna),
    alasan             text NOT NULL,
    bukti_pendukung    varchar(255),
    jenis_penyelesaian varchar(15) CHECK (jenis_penyelesaian IN ('reschedule','guru_pengganti','batal')),
    status_pengajuan   varchar(10) NOT NULL DEFAULT 'menunggu'
                       CHECK (status_pengajuan IN ('menunggu','disetujui','ditolak')),
    catatan_admin      text,
    tanggal_pengajuan  timestamptz NOT NULL DEFAULT now(),
    tanggal_peninjauan timestamptz,
    CHECK (jenis_pengaju <> 'murid' OR id_pemesanan IS NOT NULL)
);

-- ---------------------------------------------------------------------
-- PEMBATALAN
-- ---------------------------------------------------------------------
CREATE TABLE pembatalan_pemesanan (
    id_pembatalan         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pemesanan          bigint NOT NULL REFERENCES pemesanan (id_pemesanan),
    id_pengaju            bigint REFERENCES pengguna (id_pengguna),  -- kosong jika dibuat sistem
    id_admin_peninjau     bigint REFERENCES pengguna (id_pengguna),
    nama_bank_tujuan      varchar(100),
    nomor_rekening_tujuan varchar(50),
    nama_pemilik_rekening varchar(150),
    alasan_pembatalan     text NOT NULL,
    status_pembatalan     varchar(10) NOT NULL DEFAULT 'menunggu'
                          CHECK (status_pembatalan IN ('menunggu','disetujui','ditolak')),
    catatan_admin         text,
    tanggal_pengajuan     timestamptz NOT NULL DEFAULT now(),
    tanggal_peninjauan    timestamptz
);
-- satu pemesanan hanya boleh punya satu pembatalan "hidup"
CREATE UNIQUE INDEX ux_pembatalan_hidup
    ON pembatalan_pemesanan (id_pemesanan)
    WHERE status_pembatalan IN ('menunggu','disetujui');

CREATE TABLE pengembalian_dana (
    id_refund            bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pembatalan        bigint NOT NULL UNIQUE REFERENCES pembatalan_pemesanan (id_pembatalan),
    id_admin_pemroses    bigint REFERENCES pengguna (id_pengguna),
    jumlah_refund        numeric(14,2) NOT NULL CHECK (jumlah_refund >= 0),
    sumber               varchar(10) NOT NULL CHECK (sumber IN ('murid','guru','sistem')),
    status_refund        varchar(10) NOT NULL DEFAULT 'menunggu'
                         CHECK (status_refund IN ('menunggu','diproses','selesai','ditolak')),
    bukti_pengembalian   varchar(255),
    tanggal_pengembalian timestamptz
);

-- ---------------------------------------------------------------------
-- INTERAKSI
-- ---------------------------------------------------------------------
CREATE TABLE ulasan_pengajar (
    id_ulasan     bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pemesanan  bigint NOT NULL UNIQUE REFERENCES pemesanan (id_pemesanan),
    nilai_ulasan  int NOT NULL CHECK (nilai_ulasan BETWEEN 1 AND 5),
    komentar      text,
    status_ulasan varchar(15) NOT NULL DEFAULT 'tampil'
                  CHECK (status_ulasan IN ('tampil','disembunyikan')),
    tanggal_ulasan timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE favorit_kelas (
    id_favorit          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pengguna         bigint NOT NULL REFERENCES pengguna (id_pengguna),
    id_kelas            bigint NOT NULL REFERENCES kelas (id_kelas),
    tanggal_ditambahkan timestamptz NOT NULL DEFAULT now(),
    UNIQUE (id_pengguna, id_kelas)
);

CREATE TABLE notifikasi (
    id_notifikasi    bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pengguna      bigint NOT NULL REFERENCES pengguna (id_pengguna),
    judul            varchar(200) NOT NULL,
    pesan            text NOT NULL,
    jenis_notifikasi varchar(12) NOT NULL DEFAULT 'umum'
                     CHECK (jenis_notifikasi IN
                           ('jadwal','pembayaran','reschedule','pembatalan','refund','honor','umum')),
    tautan           varchar(255),
    status_dibaca    boolean NOT NULL DEFAULT false,
    tanggal_dibuat   timestamptz NOT NULL DEFAULT now()
);

-- ---------------------------------------------------------------------
-- SISTEM
-- ---------------------------------------------------------------------
CREATE TABLE pengaturan (
    kunci     varchar(60) PRIMARY KEY,
    nilai     varchar(100) NOT NULL,
    deskripsi text
);

CREATE TABLE riwayat_aktivitas_admin (
    id_aktivitas       bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_admin           bigint NOT NULL REFERENCES pengguna (id_pengguna),
    aktivitas          varchar(150) NOT NULL,
    deskripsi          text,
    nama_tabel_terkait varchar(80),
    id_data_terkait    bigint,
    alamat_ip          inet,
    tanggal_aktivitas  timestamptz NOT NULL DEFAULT now()
);

-- ---------------------------------------------------------------------
-- INDEKS PENDUKUNG (kolom FK yang sering dipakai join/filter)
-- ---------------------------------------------------------------------
CREATE INDEX ix_kelas_pengajar      ON kelas (id_pengajar);
CREATE INDEX ix_kelas_kategori      ON kelas (id_kategori);
CREATE INDEX ix_batch_opsi          ON batch_kelas (id_opsi);
CREATE INDEX ix_jadwal_batch        ON jadwal_kelas (id_batch);
CREATE INDEX ix_pemesanan_batch     ON pemesanan (id_batch);
CREATE INDEX ix_peserta_pemesanan   ON peserta_kelas (id_pemesanan);
CREATE INDEX ix_pembayaran_pesanan  ON pembayaran (id_pemesanan);
CREATE INDEX ix_notifikasi_pengguna ON notifikasi (id_pengguna, status_dibaca);

-- ---------------------------------------------------------------------
-- ISI AWAL PENGATURAN
-- ---------------------------------------------------------------------
INSERT INTO pengaturan (kunci, nilai, deskripsi) VALUES
 ('batas_bayar_jam',          '24', 'Batas waktu pembayaran sejak pemesanan dibuat (jam)'),
 ('refund_penuh_min_hari',    '7',  'Batal minimal N hari sebelum mulai: refund 100%'),
 ('refund_sebagian_min_hari', '3',  'Batal minimal N hari sebelum mulai (di bawah batas penuh): refund sebagian'),
 ('refund_sebagian_persen',   '50', 'Persentase refund sebagian'),
 ('refund_berjalan_persen',   '0',  'Persentase refund jika batal kurang dari batas sebagian atau kelas sudah berjalan'),
 ('bayar_bank',               'BCA',                  'Bank tujuan transfer'),
 ('bayar_rekening',           '1234567890',           'Nomor rekening tujuan transfer (GANTI dengan rekening asli)'),
 ('bayar_atas_nama',          'Talenta Baking Class', 'Nama pemilik rekening tujuan'),
 ('bayar_qris_gambar',        'assets/qris.png',      'Lokasi gambar QRIS, relatif terhadap folder frontend');
