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

Di Windows (Command Prompt), ganti `cp` menjadi `copy`:

```bat
copy .env.example .env
```

Buat database `baking_class` di PostgreSQL, lalu buka `backend/.env` dan sesuaikan bagian ini:

```env
DB_DATABASE=baking_class
DB_PASSWORD=password_postgresql_kamu
```

`DB_PASSWORD` diisi password PostgreSQL di komputer masing-masing. Kalau username PostgreSQL kamu bukan `postgres`, ubah juga `DB_USERNAME`. Setelah itu:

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

Akun dummy dibuat oleh `DataAwalSeeder`. Kata sandi semua akun: `pass123`

**Admin**

- `admintalenta@gmail.com`

**Pengajar (tutor)**

- `renata@gmail.com`
- `arnold@gmail.com`
- `juna@gmail.com`
- `devina@gmail.com`

**Murid**

- `alysa@gmail.com`
- `diva@gmail.com`
- `bintang@gmail.com`
- `verena@gmail.com`
- `daffa@gmail.com`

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