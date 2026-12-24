# Talenta: Frontend (HTML/CSS/JS)

Tanpa build step. Buka lewat server statis (agar `fetch` dan URL parameter jalan), misalnya:
```bash
cd frontend
python -m http.server 5500     # lalu buka http://localhost:5500
# di macOS/Linux bisa jadi perintahnya python3
```
Atur alamat API di `js/app.js` (`CONFIG.API`). `MOCK: true` = demo tanpa backend (hanya beranda dan masuk).

| Halaman | Fungsi |
|---|---|
| `index.html` | Beranda dan katalog (cari, filter kategori) |
| `kelas.html?slug=` | Detail kelas: materi, batch, ulasan, favorit |
| `pesan.html?batch=` | Membuat pemesanan untuk diri sendiri (nomor telepon wajib diisi) |
| `pesanan.html` | Daftar pesanan; `?id=` detail: bayar, tracker, izin, batal, ulasan |
| `favorit.html` | Daftar kelas favorit murid |
| `profil.html` | Profil akun |
| `masuk.html` | Masuk, dan daftar sebagai murid atau guru. Daftar guru memuat unggah CV dan sertifikat per kategori (`masuk.html#guru` langsung ke form guru) |
| `pengajar.html` | Tab Guru: daftar guru (cari, filter keahlian); `?id=` profil, sertifikasi, dan kelas yang diajar (tertaut ke detail kelas) |
| `dashboard-guru.html` | Rekap (pendapatan, riwayat mengajar, murid yang diajar), profil dan keahlian, ketersediaan, kelas saya, jadwal berbentuk kalender dengan catatan dan daftar murid per hari (kehadiran, progress, selesai, lapor berhalangan), honor |
| `dashboard-admin.html` | Antrean, tinjau guru, kelas/materi/opsi/batch/jadwal, pembayaran (konfirmasi 2 langkah dan riwayat), pembatalan dan refund, honor, guru berhalangan dan izin, laporan, pengaturan, ulasan |