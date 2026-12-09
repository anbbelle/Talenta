# Talenta: Frontend (HTML/CSS/JS)

Tanpa build step. Buka lewat server statis (agar `fetch` dan URL parameter jalan), misalnya:
```bash
cd frontend && python3 -m http.server 5500     # lalu buka http://localhost:5500
```
Atur alamat API di `js/app.js` (`CONFIG.API`). `MOCK: true` = demo tanpa backend (hanya beranda dan masuk).

| Halaman | Fungsi |
|---|---|
| `index.html` | Beranda dan katalog (cari, filter kategori) |
| `kelas.html?slug=` | Detail kelas: materi, batch, ulasan, favorit |
| `pesan.html?batch=` | Mengisi peserta dan membuat pemesanan |
| `pesanan.html` | Daftar pesanan; `?id=` detail: bayar, tracker, izin, batal, ulasan |
| `masuk.html` | Masuk, dan daftar sebagai murid atau guru. Daftar guru memuat unggah CV dan sertifikat per kategori (`masuk.html#guru` langsung ke form guru) |
| `pengajar.html` | Tab Guru: daftar guru (cari, filter keahlian); `?id=` profil, sertifikasi, dan kelas yang diajar (tertaut ke detail kelas) |
| `dashboard-guru.html` | Profil dan keahlian (unggah sertifikat), ketersediaan, kelas saya, jadwal (kehadiran, progress, selesai, lapor berhalangan), honor |
| `dashboard-admin.html` | Antrean, tinjau guru, kelas/materi/opsi/batch/jadwal, pembayaran, pembatalan dan refund, honor, guru berhalangan dan izin, laporan, pengaturan, ulasan |

Belum ada: kelola akun pengguna dan riwayat aktivitas admin di dashboard (API-nya sudah ada), peta dan pencarian lokasi terdekat.
