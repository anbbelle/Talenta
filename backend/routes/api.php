<?php

use App\Http\Controllers\Api\AdminGuruController;
use App\Http\Controllers\Api\AdminKatalogController;
use App\Http\Controllers\Api\AdminPengajuanController;
use App\Http\Controllers\Api\AdminSistemController;
use App\Http\Controllers\Api\AdminTransaksiController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\GuruMengajarController;
use App\Http\Controllers\Api\GuruProfilController;
use App\Http\Controllers\Api\InteraksiController;
use App\Http\Controllers\Api\KatalogController;
use App\Http\Controllers\Api\KategoriKelasController;
use App\Http\Controllers\Api\KelasAdminController;
use App\Http\Controllers\Api\KelasGuruController;
use App\Http\Controllers\Api\PemesananController;
use App\Http\Controllers\Api\JadwalController;
use App\Http\Controllers\Api\KehadiranController;
use App\Http\Controllers\Api\NotifikasiController;
use App\Http\Controllers\Api\PembayaranController;
use App\Http\Controllers\Api\PembatalanController;
use App\Http\Controllers\Api\PerkembanganPesertaController;
use App\Http\Controllers\Api\UlasanPengajarController;
use App\Http\Middleware\BatasiPeran;
use Illuminate\Support\Facades\Route;

// ======================= Publik =======================
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/daftar-guru', [GuruProfilController::class, 'daftar'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::get('/kategori', [KategoriKelasController::class, 'index']);
Route::get('/kelas', [KatalogController::class, 'index']);
Route::get('/kelas/{slug}', [KatalogController::class, 'show']);
Route::get('/pengajar', [KatalogController::class, 'guru']);
Route::get('/pengajar/{id}', [KatalogController::class, 'guruDetail']);

// ======================= Harus masuk =======================
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/saya', [AuthController::class, 'saya']);
    Route::put('/saya', [AuthController::class, 'ubahSaya']);

    // Notifikasi: NotifikasiController (blm_lese). POST baca-semua dipertahankan dari versi lengkap.
    Route::prefix('notifikasi')->group(function () {
        Route::get('/', [NotifikasiController::class, 'index']);
        Route::post('/baca-semua', [InteraksiController::class, 'bacaSemua']);
        Route::patch('/baca-semua', [NotifikasiController::class, 'bacaSemua']);
        Route::get('/{id}', [NotifikasiController::class, 'show'])->whereNumber('id');
        Route::patch('/{id}/baca', [NotifikasiController::class, 'baca'])->whereNumber('id');
        Route::delete('/{id}', [NotifikasiController::class, 'destroy'])->whereNumber('id');
    });

    // ---------------- Murid ----------------
    Route::middleware(BatasiPeran::class . ':murid')->group(function () {
        Route::get('/favorit', [InteraksiController::class, 'favorit']);
        Route::post('/favorit', [InteraksiController::class, 'tambahFavorit']);
        Route::delete('/favorit/{idKelas}', [InteraksiController::class, 'hapusFavorit']);

        Route::get('/info-pembayaran', [PemesananController::class, 'infoPembayaran']);
        Route::get('/pemesanan', [PemesananController::class, 'index']);
        Route::post('/pemesanan', [PemesananController::class, 'store']);
        Route::get('/pemesanan/pembatalan', [PembatalanController::class, 'indexMurid']);   // blm_lese (harus sebelum {id})
        Route::get('/pemesanan/{id}', [PemesananController::class, 'show'])->whereNumber('id');
        Route::post('/pemesanan/{id}/bayar', [PemesananController::class, 'bayar']);
        Route::get('/pemesanan/{id}/estimasi-refund', [PemesananController::class, 'estimasiRefund']);
        Route::post('/pemesanan/{id}/batal', [PemesananController::class, 'batal']);
        Route::post('/pemesanan/{id}/izin', [PemesananController::class, 'izin']);
        Route::post('/pemesanan/{id}/ulasan', [PemesananController::class, 'ulasan']);

        // --- tambahan dari blm_lese (belum dipakai frontend) ---
        Route::post('/pemesanan/{id}/pembayaran', [PembayaranController::class, 'store']);
        Route::post('/pemesanan/{id}/pembatalan', [PembatalanController::class, 'store']);
        Route::get('/ulasan', [UlasanPengajarController::class, 'index']);
        Route::post('/ulasan', [UlasanPengajarController::class, 'store']);
        Route::put('/ulasan/{id}', [UlasanPengajarController::class, 'update']);
        Route::delete('/ulasan/{id}', [UlasanPengajarController::class, 'destroy']);
    });

    // ---------------- Guru ----------------
    Route::middleware(BatasiPeran::class . ':pengajar')->prefix('guru')->group(function () {
        Route::get('/profil', [GuruProfilController::class, 'profil']);
        Route::post('/profil', [GuruProfilController::class, 'ubahProfil']);
        Route::post('/keahlian', [GuruProfilController::class, 'simpanKeahlian']);
        Route::delete('/keahlian/{id}', [GuruProfilController::class, 'hapusKeahlian']);
        Route::post('/ketersediaan', [GuruProfilController::class, 'tambahKetersediaan']);
        Route::delete('/ketersediaan/{id}', [GuruProfilController::class, 'hapusKetersediaan']);

        Route::get('/kelas', [KelasGuruController::class, 'index']);
        Route::post('/kelas', [KelasGuruController::class, 'store']);
        Route::get('/kelas/{id}', [KelasGuruController::class, 'show']);
        Route::put('/kelas/{id}', [KelasGuruController::class, 'update']);
        Route::delete('/kelas/{id}', [KelasGuruController::class, 'destroy']);

        Route::get('/jadwal', [GuruMengajarController::class, 'jadwal']);
        Route::get('/sesi/{id}', [GuruMengajarController::class, 'sesi']);
        Route::post('/sesi/{id}/kehadiran', [GuruMengajarController::class, 'kehadiran']);
        Route::post('/sesi/{id}/progress/{idPeserta}', [GuruMengajarController::class, 'progress']);
        Route::post('/sesi/{id}/selesai', [GuruMengajarController::class, 'selesai']);
        Route::post('/sesi/{id}/berhalangan', [GuruMengajarController::class, 'berhalangan']);
        Route::get('/honor', [GuruMengajarController::class, 'honor']);

        // --- tambahan dari blm_lese (belum dipakai frontend) ---
        Route::get('/jadwal/{id}', [JadwalController::class, 'showGuru']);
        Route::patch('/jadwal/{id}/status', [JadwalController::class, 'ubahStatus']);
        Route::get('/jadwal/{id}/kehadiran', [KehadiranController::class, 'index']);
        Route::post('/jadwal/{id}/kehadiran', [KehadiranController::class, 'store']);
        Route::put('/kehadiran/{id}', [KehadiranController::class, 'update']);
        Route::get('/jadwal/{id}/perkembangan', [PerkembanganPesertaController::class, 'indexByJadwal']);
        Route::get('/perkembangan', [PerkembanganPesertaController::class, 'index']);
        Route::post('/perkembangan', [PerkembanganPesertaController::class, 'store']);
        Route::put('/perkembangan/{id}', [PerkembanganPesertaController::class, 'update']);
        Route::delete('/perkembangan/{id}', [PerkembanganPesertaController::class, 'destroy']);
        Route::get('/ulasan', [UlasanPengajarController::class, 'indexGuru']);
    });

    // ---------------- Admin ----------------
    Route::middleware(BatasiPeran::class . ':admin')->prefix('admin')->group(function () {
        Route::get('/antrean', [AdminTransaksiController::class, 'antrean']);
        Route::get('/laporan', [AdminTransaksiController::class, 'laporan']);

        // Guru
        Route::get('/guru', [AdminGuruController::class, 'index']);
        Route::get('/guru/{id}', [AdminGuruController::class, 'show']);
        Route::get('/guru/{id}/cv', [AdminGuruController::class, 'cv']);
        Route::patch('/guru/{id}/status', [AdminGuruController::class, 'ubahStatus']);
        Route::patch('/keahlian/{id}', [AdminGuruController::class, 'verifikasiKeahlian']);
        Route::get('/perubahan-profil', [AdminGuruController::class, 'perubahanProfil']);
        Route::patch('/perubahan-profil/{id}', [AdminGuruController::class, 'prosesPerubahanProfil']);

        // Katalog
        Route::get('/kategori', [KategoriKelasController::class, 'semua']);
        Route::post('/kategori', [KategoriKelasController::class, 'store']);
        Route::put('/kategori/{id}', [KategoriKelasController::class, 'update']);
        Route::delete('/kategori/{id}', [KategoriKelasController::class, 'destroy']);

        Route::get('/kelas', [KelasAdminController::class, 'index']);
        Route::post('/kelas', [KelasAdminController::class, 'store']);
        Route::get('/kelas/{id}', [KelasAdminController::class, 'show']);
        Route::put('/kelas/{id}', [KelasAdminController::class, 'update']);
        Route::patch('/kelas/{id}/status', [KelasAdminController::class, 'ubahStatus']);

        Route::post('/kelas/{id}/materi', [AdminKatalogController::class, 'tambahMateri']);
        Route::put('/materi/{id}', [AdminKatalogController::class, 'ubahMateri']);
        Route::delete('/materi/{id}', [AdminKatalogController::class, 'hapusMateri']);

        Route::post('/kelas/{id}/opsi', [AdminKatalogController::class, 'tambahOpsi']);
        Route::put('/opsi/{id}', [AdminKatalogController::class, 'ubahOpsi']);
        Route::delete('/opsi/{id}', [AdminKatalogController::class, 'hapusOpsi']);

        Route::post('/opsi/{id}/batch', [AdminKatalogController::class, 'tambahBatch']);
        Route::get('/batch/{id}', [AdminKatalogController::class, 'showBatch']);
        Route::put('/batch/{id}', [AdminKatalogController::class, 'ubahBatch']);
        Route::post('/batch/{id}/batalkan', [AdminKatalogController::class, 'batalkanBatch']);
        Route::post('/batch/{id}/jadwal', [AdminKatalogController::class, 'tambahJadwal']);
        Route::put('/jadwal/{id}', [AdminKatalogController::class, 'ubahJadwal']);
        Route::delete('/jadwal/{id}', [AdminKatalogController::class, 'hapusJadwal']);

        // Transaksi
        Route::get('/pembayaran', [AdminTransaksiController::class, 'pembayaran']);
        Route::patch('/pembayaran/{id}', [AdminTransaksiController::class, 'verifikasiPembayaran']);
        Route::get('/pembatalan', [AdminTransaksiController::class, 'pembatalan']);
        Route::patch('/pembatalan/{id}', [AdminTransaksiController::class, 'prosesPembatalan']);
        Route::get('/refund', [AdminTransaksiController::class, 'refund']);
        Route::post('/refund/{id}', [AdminTransaksiController::class, 'prosesRefund']);   // POST: bisa unggah bukti
        Route::get('/honor', [AdminTransaksiController::class, 'honor']);
        Route::post('/honor/{id}', [AdminTransaksiController::class, 'prosesHonor']);     // POST: bisa unggah bukti

        // Pengajuan
        Route::get('/izin', [AdminPengajuanController::class, 'izin']);
        Route::patch('/izin/{id}', [AdminPengajuanController::class, 'prosesIzin']);
        Route::get('/berhalangan', [AdminPengajuanController::class, 'berhalangan']);
        Route::get('/berhalangan/{id}/pratinjau', [AdminPengajuanController::class, 'pratinjau']);
        Route::post('/berhalangan/{id}/selesaikan', [AdminPengajuanController::class, 'selesaikan']);
        Route::post('/berhalangan/{id}/ganti-semua', [AdminPengajuanController::class, 'gantiSemua']);

        // Sistem
        Route::get('/ulasan', [AdminSistemController::class, 'ulasan']);
        Route::patch('/ulasan/{id}', [AdminSistemController::class, 'ubahUlasan']);
        Route::get('/pengaturan', [AdminSistemController::class, 'pengaturan']);
        Route::put('/pengaturan/{kunci}', [AdminSistemController::class, 'ubahPengaturan']);
        Route::get('/pengguna', [AdminSistemController::class, 'pengguna']);
        Route::patch('/pengguna/{id}/status', [AdminSistemController::class, 'ubahStatusAkun']);
        Route::get('/aktivitas', [AdminSistemController::class, 'aktivitas']);

        // --- tambahan dari blm_lese (belum dipakai frontend) ---
        Route::get('/jadwal', [JadwalController::class, 'indexAdmin']);
        Route::patch('/pembatalan/{id}/review', [PembatalanController::class, 'review']);
        Route::patch('/refund/{id}', [PembatalanController::class, 'prosesRefund']);
    });
});
