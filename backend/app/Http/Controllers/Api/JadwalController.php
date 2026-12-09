<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JadwalController extends Controller
{
    // Mengambil daftar jadwal milik pengajar yang login
    public function indexGuru(Request $request): JsonResponse
    {
        $profil = DB::table('profil_pengajar')
            ->where('id_pengguna', $request->user()->id_pengguna)
            ->first();

        if (!$profil) {
            return response()->json([
                'message' => 'Profil tutor tidak ditemukan.'
            ], 404);
        }

        $jadwal = DB::table('jadwal_kelas as j')
            ->join('batch_kelas as b', 'j.id_batch', '=', 'b.id_batch')
            ->join('rincian_materi as m', 'j.id_materi', '=', 'm.id_materi')
            ->join('kelas as k', 'm.id_kelas', '=', 'k.id_kelas')
            ->where(function ($query) use ($profil) {
                $query->where('j.id_pengajar_efektif', $profil->id_pengajar)
                    ->orWhere('j.id_pengajar_pengganti', $profil->id_pengajar);
            })
            ->select(
                'j.id_jadwal',
                'j.id_batch',
                'j.id_materi',
                'j.tanggal_kelas',
                'j.waktu_mulai',
                'j.waktu_selesai',
                'j.status_jadwal',
                'j.catatan',
                'j.id_pengajar_efektif',
                'j.id_pengajar_pengganti',
                'b.nama_batch',
                'm.urutan_pertemuan',
                'm.topik',
                'm.produk_praktik',
                'm.durasi_menit',
                'k.nama_kelas'
            )
            ->orderBy('j.tanggal_kelas')
            ->orderBy('j.waktu_mulai')
            ->paginate(10);

        return response()->json($jadwal);
    }

    // Melihat detail jadwal pengajar
    public function showGuru(Request $request, int $id): JsonResponse
    {
        $profil = DB::table('profil_pengajar')
            ->where('id_pengguna', $request->user()->id_pengguna)
            ->first();

        if (!$profil) {
            return response()->json([
                'message' => 'Profil tutor tidak ditemukan.'
            ], 404);
        }

        $jadwal = DB::table('jadwal_kelas as j')
            ->join('batch_kelas as b', 'j.id_batch', '=', 'b.id_batch')
            ->join('rincian_materi as m', 'j.id_materi', '=', 'm.id_materi')
            ->join('kelas as k', 'm.id_kelas', '=', 'k.id_kelas')
            ->where('j.id_jadwal', $id)
            ->where(function ($query) use ($profil) {
                $query->where('j.id_pengajar_efektif', $profil->id_pengajar)
                    ->orWhere('j.id_pengajar_pengganti', $profil->id_pengajar);
            })
            ->select(
                'j.*',
                'b.nama_batch',
                'm.urutan_pertemuan',
                'm.topik',
                'm.produk_praktik',
                'm.deskripsi as deskripsi_materi',
                'm.alat_bahan',
                'm.durasi_menit',
                'k.nama_kelas'
            )
            ->first();

        if (!$jadwal) {
            return response()->json([
                'message' => 'Jadwal tidak ditemukan atau bukan tanggung jawab Anda.'
            ], 404);
        }

        return response()->json([
            'data' => $jadwal
        ]);
    }

    // Admin melihat seluruh jadwal
    public function indexAdmin(): JsonResponse
    {
        $jadwal = DB::table('jadwal_kelas as j')
            ->join('batch_kelas as b', 'j.id_batch', '=', 'b.id_batch')
            ->join('rincian_materi as m', 'j.id_materi', '=', 'm.id_materi')
            ->join('kelas as k', 'm.id_kelas', '=', 'k.id_kelas')
            ->select(
                'j.*',
                'b.nama_batch',
                'm.urutan_pertemuan',
                'm.topik',
                'm.produk_praktik',
                'm.durasi_menit',
                'k.nama_kelas'
            )
            ->orderBy('j.tanggal_kelas')
            ->orderBy('j.waktu_mulai')
            ->paginate(10);

        return response()->json($jadwal);
    }

    // Pengajar mengubah status dan catatan jadwal
    public function ubahStatus(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'status_jadwal' => [
                'required',
                'in:terjadwal,selesai,dijadwalkan_ulang,dibatalkan'
            ],
            'catatan' => [
                'nullable',
                'string'
            ]
        ]);

        $profil = DB::table('profil_pengajar')
            ->where('id_pengguna', $request->user()->id_pengguna)
            ->first();

        if (!$profil) {
            return response()->json([
                'message' => 'Profil tutor tidak ditemukan.'
            ], 404);
        }

        $jadwal = DB::table('jadwal_kelas')
            ->where('id_jadwal', $id)
            ->where(function ($query) use ($profil) {
                $query->where('id_pengajar_efektif', $profil->id_pengajar)
                    ->orWhere('id_pengajar_pengganti', $profil->id_pengajar);
            })
            ->first();

        if (!$jadwal) {
            return response()->json([
                'message' => 'Jadwal tidak ditemukan atau bukan tanggung jawab Anda.'
            ], 404);
        }

        if ($jadwal->status_jadwal === 'dibatalkan') {
            return response()->json([
                'message' => 'Jadwal yang sudah dibatalkan tidak dapat diubah.'
            ], 422);
        }

        DB::table('jadwal_kelas')
            ->where('id_jadwal', $id)
            ->update([
                'status_jadwal' => $data['status_jadwal'],
                'catatan' => $data['catatan'] ?? null
            ]);

        return response()->json([
            'message' => 'Status jadwal berhasil diperbarui.'
        ]);
    }
}