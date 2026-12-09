# Talenta: Backend API (Laravel 12 + PostgreSQL)

Platform marketplace kelas baking. Aturan bisnis penting (kursi, jadwal bentrok, keahlian guru,
honor, refund) dijaga langsung oleh database; API hanya memanggil dan menerjemahkan hasilnya.

## Persyaratan
PHP 8.2+ (ekstensi `pdo_pgsql`, `mbstring`, `fileinfo`), Composer, PostgreSQL 13+ (diuji di 16).

## Pasang
```bash
composer install
cp .env.example .env
php artisan key:generate
```
Buat database kosong lalu isi `DB_*` di `.env`:
```bash
createdb baking_class        # atau lewat pgAdmin
```
```bash
php artisan migrate          # memuat skema, 22 trigger, fungsi, view, dan tabel token
php artisan db:seed          # akun dan kategori contoh
php artisan storage:link     # agar bukti bayar/sertifikat/foto bisa diakses
php artisan serve            # http://localhost:8000
```
Akun contoh (kata sandi `password123`): `admin@baking.test`, `guru@baking.test`, `murid@baking.test`.

## Proses otomatis
Kedaluwarsa pemesanan, penutupan batch, pembatalan batch kurang kuota, dan pengingat jadwal berjalan
tiap jam lewat scheduler. Di server, pasang satu cron:
```
* * * * * cd /path/ke/proyek && php artisan schedule:run >> /dev/null 2>&1
```
Untuk mencoba manual: `php artisan schedule:test`.

## Frontend
Folder `frontend/` memanggil API ini. Atur `CORS_ORIGINS` di `.env` bila frontend di domain lain.

## Dokumentasi
`docs/API.md` (daftar rute), `database/sql/` (sumber skema). Ubah skema dengan mengedit file SQL
di `database/sql/`, bukan dengan migration tambahan yang menduplikasi isinya.

## Struktur
| Lokasi | Isi |
|---|---|
| `database/sql/` | Skema, fungsi, trigger, view (sumber kebenaran) |
| `app/Models/` | 25 model (dibuat dari katalog database) |
| `app/Http/Controllers/Api/` | Controller per peran: Auth, Katalog, Pemesanan, Guru*, Admin* |
| `app/Support/` | Penerjemah error database, notifikasi, audit, unggah berkas |
| `routes/api.php` | Semua rute; `routes/console.php`: jadwal scheduler |
