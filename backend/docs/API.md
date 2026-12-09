# Daftar API Talenta

Semua respons JSON. Kecuali rute publik, kirim header `Authorization: Bearer <token>` dan `Accept: application/json`.
Format error: `{"message": "...", "kode": "..."}`; validasi: `{"message": "...", "errors": {...}}`.

Kode error database: `KURSI_PENUH` 409, `ATURAN_BISNIS` 422, `DATA_SUDAH_ADA` 409, `MASIH_DIPAKAI` 409, `BENTROK` 409, `DATA_TIDAK_VALID` 422.


## Publik

| Metode | Rute | Controller |
|---|---|---|
| POST | `/api/register` | Auth@register |
| POST | `/api/daftar-guru` | GuruProfil@daftar |
| POST | `/api/login` | Auth@login |
| GET | `/api/kategori` | KategoriKelas@index |
| GET | `/api/kelas` | Katalog@index |
| GET | `/api/kelas/{slug}` | Katalog@show |
| GET | `/api/pengajar` | Katalog@guru |
| GET | `/api/pengajar/{id}` | Katalog@guruDetail |

## Sudah masuk

| Metode | Rute | Controller |
|---|---|---|
| POST | `/api/logout` | Auth@logout |
| GET | `/api/saya` | Auth@saya |
| GET | `/api/notifikasi` | Notifikasi@index |
| POST | `/api/notifikasi/baca-semua` | Interaksi@bacaSemua |
| PATCH | `/api/notifikasi/{id}/baca` | Notifikasi@baca |

## Murid

| Metode | Rute | Controller |
|---|---|---|
| GET | `/api/favorit` | Interaksi@favorit |
| POST | `/api/favorit` | Interaksi@tambahFavorit |
| DELETE | `/api/favorit/{idKelas}` | Interaksi@hapusFavorit |
| GET | `/api/pemesanan` | Pemesanan@index |
| POST | `/api/pemesanan` | Pemesanan@store |
| GET | `/api/pemesanan/{id}` | Pemesanan@show |
| POST | `/api/pemesanan/{id}/bayar` | Pemesanan@bayar |
| GET | `/api/pemesanan/{id}/estimasi-refund` | Pemesanan@estimasiRefund |
| POST | `/api/pemesanan/{id}/batal` | Pemesanan@batal |
| POST | `/api/pemesanan/{id}/izin` | Pemesanan@izin |
| POST | `/api/pemesanan/{id}/ulasan` | Pemesanan@ulasan |

## Guru

| Metode | Rute | Controller |
|---|---|---|
| GET | `/api/guru/profil` | GuruProfil@profil |
| POST | `/api/guru/profil` | GuruProfil@ubahProfil |
| POST | `/api/guru/keahlian` | GuruProfil@simpanKeahlian |
| DELETE | `/api/guru/keahlian/{id}` | GuruProfil@hapusKeahlian |
| POST | `/api/guru/ketersediaan` | GuruProfil@tambahKetersediaan |
| DELETE | `/api/guru/ketersediaan/{id}` | GuruProfil@hapusKetersediaan |
| GET | `/api/guru/kelas` | KelasGuru@index |
| POST | `/api/guru/kelas` | KelasGuru@store |
| GET | `/api/guru/kelas/{id}` | KelasGuru@show |
| PUT | `/api/guru/kelas/{id}` | KelasGuru@update |
| DELETE | `/api/guru/kelas/{id}` | KelasGuru@destroy |
| GET | `/api/guru/jadwal` | GuruMengajar@jadwal |
| GET | `/api/guru/sesi/{id}` | GuruMengajar@sesi |
| POST | `/api/guru/sesi/{id}/kehadiran` | GuruMengajar@kehadiran |
| POST | `/api/guru/sesi/{id}/progress/{idPeserta}` | GuruMengajar@progress |
| POST | `/api/guru/sesi/{id}/selesai` | GuruMengajar@selesai |
| POST | `/api/guru/sesi/{id}/berhalangan` | GuruMengajar@berhalangan |
| GET | `/api/guru/honor` | GuruMengajar@honor |

## Admin

| Metode | Rute | Controller |
|---|---|---|
| GET | `/api/admin/antrean` | AdminTransaksi@antrean |
| GET | `/api/admin/laporan` | AdminTransaksi@laporan |
| GET | `/api/admin/guru` | AdminGuru@index |
| GET | `/api/admin/guru/{id}` | AdminGuru@show |
| PATCH | `/api/admin/guru/{id}/status` | AdminGuru@ubahStatus |
| PATCH | `/api/admin/keahlian/{id}` | AdminGuru@verifikasiKeahlian |
| GET | `/api/admin/perubahan-profil` | AdminGuru@perubahanProfil |
| PATCH | `/api/admin/perubahan-profil/{id}` | AdminGuru@prosesPerubahanProfil |
| GET | `/api/admin/kategori` | KategoriKelas@semua |
| POST | `/api/admin/kategori` | KategoriKelas@store |
| PUT | `/api/admin/kategori/{id}` | KategoriKelas@update |
| DELETE | `/api/admin/kategori/{id}` | KategoriKelas@destroy |
| GET | `/api/admin/kelas` | KelasAdmin@index |
| POST | `/api/admin/kelas` | KelasAdmin@store |
| GET | `/api/admin/kelas/{id}` | KelasAdmin@show |
| PUT | `/api/admin/kelas/{id}` | KelasAdmin@update |
| PATCH | `/api/admin/kelas/{id}/status` | KelasAdmin@ubahStatus |
| POST | `/api/admin/kelas/{id}/materi` | AdminKatalog@tambahMateri |
| PUT | `/api/admin/materi/{id}` | AdminKatalog@ubahMateri |
| DELETE | `/api/admin/materi/{id}` | AdminKatalog@hapusMateri |
| POST | `/api/admin/kelas/{id}/opsi` | AdminKatalog@tambahOpsi |
| PUT | `/api/admin/opsi/{id}` | AdminKatalog@ubahOpsi |
| DELETE | `/api/admin/opsi/{id}` | AdminKatalog@hapusOpsi |
| POST | `/api/admin/opsi/{id}/batch` | AdminKatalog@tambahBatch |
| GET | `/api/admin/batch/{id}` | AdminKatalog@showBatch |
| PUT | `/api/admin/batch/{id}` | AdminKatalog@ubahBatch |
| POST | `/api/admin/batch/{id}/batalkan` | AdminKatalog@batalkanBatch |
| POST | `/api/admin/batch/{id}/jadwal` | AdminKatalog@tambahJadwal |
| PUT | `/api/admin/jadwal/{id}` | AdminKatalog@ubahJadwal |
| DELETE | `/api/admin/jadwal/{id}` | AdminKatalog@hapusJadwal |
| GET | `/api/admin/pembayaran` | AdminTransaksi@pembayaran |
| PATCH | `/api/admin/pembayaran/{id}` | AdminTransaksi@verifikasiPembayaran |
| GET | `/api/admin/pembatalan` | AdminTransaksi@pembatalan |
| PATCH | `/api/admin/pembatalan/{id}` | AdminTransaksi@prosesPembatalan |
| GET | `/api/admin/refund` | AdminTransaksi@refund |
| POST | `/api/admin/refund/{id}` | AdminTransaksi@prosesRefund |
| GET | `/api/admin/honor` | AdminTransaksi@honor |
| POST | `/api/admin/honor/{id}` | AdminTransaksi@prosesHonor |
| GET | `/api/admin/izin` | AdminPengajuan@izin |
| PATCH | `/api/admin/izin/{id}` | AdminPengajuan@prosesIzin |
| GET | `/api/admin/berhalangan` | AdminPengajuan@berhalangan |
| GET | `/api/admin/berhalangan/{id}/pratinjau` | AdminPengajuan@pratinjau |
| POST | `/api/admin/berhalangan/{id}/selesaikan` | AdminPengajuan@selesaikan |
| POST | `/api/admin/berhalangan/{id}/ganti-semua` | AdminPengajuan@gantiSemua |
| GET | `/api/admin/ulasan` | AdminSistem@ulasan |
| PATCH | `/api/admin/ulasan/{id}` | AdminSistem@ubahUlasan |
| GET | `/api/admin/pengaturan` | AdminSistem@pengaturan |
| PUT | `/api/admin/pengaturan/{kunci}` | AdminSistem@ubahPengaturan |
| GET | `/api/admin/pengguna` | AdminSistem@pengguna |
| PATCH | `/api/admin/pengguna/{id}/status` | AdminSistem@ubahStatusAkun |
| GET | `/api/admin/aktivitas` | AdminSistem@aktivitas |

## Tambahan dari versi blm_lese (belum dipakai frontend)

| Metode | Rute | Controller |
|---|---|---|
| GET | `/api/notifikasi/{id}` | Notifikasi@show |
| PATCH | `/api/notifikasi/baca-semua` | Notifikasi@bacaSemua |
| DELETE | `/api/notifikasi/{id}` | Notifikasi@destroy |
| GET | `/api/pemesanan/pembatalan` | Pembatalan@indexMurid |
| POST | `/api/pemesanan/{id}/pembayaran` | Pembayaran@store |
| POST | `/api/pemesanan/{id}/pembatalan` | Pembatalan@store |
| GET, POST | `/api/ulasan` | UlasanPengajar@index, store |
| PUT, DELETE | `/api/ulasan/{id}` | UlasanPengajar@update, destroy |
| GET | `/api/guru/jadwal/{id}` | Jadwal@showGuru |
| PATCH | `/api/guru/jadwal/{id}/status` | Jadwal@ubahStatus |
| GET, POST | `/api/guru/jadwal/{id}/kehadiran` | Kehadiran@index, store |
| PUT | `/api/guru/kehadiran/{id}` | Kehadiran@update |
| GET | `/api/guru/jadwal/{id}/perkembangan` | PerkembanganPeserta@indexByJadwal |
| GET, POST | `/api/guru/perkembangan` | PerkembanganPeserta@index, store |
| PUT, DELETE | `/api/guru/perkembangan/{id}` | PerkembanganPeserta@update, destroy |
| GET | `/api/guru/ulasan` | UlasanPengajar@indexGuru |
| GET | `/api/admin/jadwal` | Jadwal@indexAdmin |
| PATCH | `/api/admin/pembatalan/{id}/review` | Pembatalan@review |
| PATCH | `/api/admin/refund/{id}` | Pembatalan@prosesRefund |

Tidak dipasang karena bentrok dengan rute yang dipakai frontend: `GET /api/guru/jadwal` (Jadwal@indexGuru) dan `GET /api/admin/pembatalan` (Pembatalan@indexAdmin).
