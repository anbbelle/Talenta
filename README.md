# Talenta

Marketplace kelas baking. Murid mencari dan memesan kelas, tutor mengajar dan melihat honornya, admin memverifikasi tutor, pembayaran, dan refund. Dibuat sebagai proyek akhir mata kuliah basis data.

Stack: Laravel (API), PostgreSQL, dan frontend HTML/CSS/JS biasa tanpa framework.

## Isi folder

- `backend/` : proyek Laravel. Penjelasan rute ada di `backend/docs/API.md`.
- `frontend/` : halaman web (beranda, detail kelas, pesan, pesanan saya, masuk/daftar, dashboard admin, dashboard tutor).
- `database/` : salinan file SQL (skema, fungsi/trigger/view, patch). Yang dibaca Laravel ada di `backend/database/sql/`.
- `dokumen/` : dokumen perancangan sistem (ERD dan kamus data).

## Cara menjalankan

Butuh PHP, Composer, dan PostgreSQL.

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Buat database `baking_class` di PostgreSQL, lalu isi bagian `DB_*` di `.env`. Setelah itu:

```bash
php artisan migrate
php artisan db:seed
php artisan storage:link
php artisan serve
```

API jalan di `http://localhost:8000`. Untuk frontend, buka terminal lain:

```bash
cd frontend
python -m http.server 5500
```

Lalu buka `http://localhost:5500`.

## Akun contoh

Kata sandi semua akun contoh: `pass123`

- `admin@baking.test`
- `guru@baking.test`
- `murid@baking.test`

Akun hasil seeder lain (tutor dan murid) memakai kata sandi yang sama.

## Pengaturan pembayaran

Rekening tujuan transfer disimpan di tabel `pengaturan`, tidak ada halamannya di dashboard. Ubah langsung lewat SQL:

```sql
UPDATE pengaturan SET nilai = '...' WHERE kunci = 'bayar_rekening';
```

Kunci yang dipakai: `bayar_bank`, `bayar_rekening`, `bayar_atas_nama`. Gambar QRIS diambil dari `frontend/assets/qris.png`. Gambar bawaan hanya contoh, ganti dengan QRIS aslinya.

Kalau database sudah terlanjur dibuat sebelum bagian ini ada, jalankan `database/patch_batch_private_dan_info_bayar.sql`. Patch itu menambah baris pengaturan di atas dan membuat Batch Private untuk kelas yang belum punya.

## Status

- Alur murid sudah jalan dari cari kelas, pesan, bayar (transfer atau QRIS), sampai melihat struk dan tracker kelas.
- Dashboard admin dan dashboard tutor sudah ada.
- Skema, trigger, dan fungsi database sudah dicoba di PostgreSQL 16.