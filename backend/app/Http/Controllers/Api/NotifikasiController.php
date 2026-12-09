<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotifikasiController extends Controller
{
    // Melihat semua notifikasi milik pengguna yang sedang login
    public function index(Request $request): JsonResponse
    {
        $idPengguna = $request->user()->id_pengguna;

        $notifikasi = Notifikasi::where('id_pengguna', $idPengguna)
            ->orderBy('tanggal_dibuat', 'desc')
            ->paginate(15);

        $belumDibaca = Notifikasi::where('id_pengguna', $idPengguna)
            ->where('status_dibaca', false)
            ->count();

        return response()->json([
            'message' => 'Daftar notifikasi berhasil diambil',
            'jumlah_belum_dibaca' => $belumDibaca,
            'data' => $notifikasi,
        ]);
    }

    // Melihat detail satu notifikasi
    public function show(Request $request, int $id): JsonResponse
    {
        $notifikasi = Notifikasi::where('id_pengguna', $request->user()->id_pengguna)
            ->where('id_notifikasi', $id)
            ->first();

        if (!$notifikasi) {
            return response()->json([
                'message' => 'Notifikasi tidak ditemukan',
            ], 404);
        }

        return response()->json([
            'message' => 'Detail notifikasi berhasil diambil',
            'data' => $notifikasi,
        ]);
    }

    // Menandai satu notifikasi sebagai sudah dibaca
    public function baca(Request $request, int $id): JsonResponse
    {
        $notifikasi = Notifikasi::where('id_pengguna', $request->user()->id_pengguna)
            ->where('id_notifikasi', $id)
            ->first();

        if (!$notifikasi) {
            return response()->json([
                'message' => 'Notifikasi tidak ditemukan',
            ], 404);
        }

        $notifikasi->update([
            'status_dibaca' => true,
        ]);

        return response()->json([
            'message' => 'Notifikasi berhasil ditandai sebagai sudah dibaca',
            'data' => $notifikasi->fresh(),
        ]);
    }

    // Menandai seluruh notifikasi sebagai sudah dibaca
    public function bacaSemua(Request $request): JsonResponse
    {
        $jumlah = Notifikasi::where('id_pengguna', $request->user()->id_pengguna)
            ->where('status_dibaca', false)
            ->update([
                'status_dibaca' => true,
            ]);

        return response()->json([
            'message' => 'Semua notifikasi berhasil ditandai sebagai sudah dibaca',
            'jumlah_diperbarui' => $jumlah,
        ]);
    }

    // Menghapus satu notifikasi
    public function destroy(Request $request, int $id): JsonResponse
    {
        $notifikasi = Notifikasi::where('id_pengguna', $request->user()->id_pengguna)
            ->where('id_notifikasi', $id)
            ->first();

        if (!$notifikasi) {
            return response()->json([
                'message' => 'Notifikasi tidak ditemukan',
            ], 404);
        }

        $notifikasi->delete();

        return response()->json([
            'message' => 'Notifikasi berhasil dihapus',
        ]);
    }
}