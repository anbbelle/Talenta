<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KehadiranController extends Controller
{
    // Memastikan jadwal merupakan tanggung jawab pengajar yang login
    private function cekAksesJadwal(Request $request, int $id)
    {
        $profil = DB::table('profil_pengajar')
            ->where('id_pengguna', $request->user()->id_pengguna)
            ->first();

        if (!$profil) {
            return null;
        }

        return DB::table('jadwal_kelas')
            ->where('id_jadwal', $id)
            ->where(function ($query) use ($profil) {
                $query->where('id_pengajar_efektif', $profil->id_pengajar)
                    ->orWhere('id_pengajar_pengganti', $profil->id_pengajar);
            })
            ->first();
    }

    // Melihat daftar peserta dan kehadiran dalam suatu jadwal
    public function index(Request $request, int $id): JsonResponse
    {
        $jadwal = $this->cekAksesJadwal($request, $id);

        if (!$jadwal) {
            return response()->json([
                'message' => 'Jadwal tidak ditemukan atau bukan tanggung jawab Anda.'
            ], 404);
        }

        $peserta = DB::table('peserta_kelas as pk')
            ->join('pemesanan as p', 'pk.id_pemesanan', '=', 'p.id_pemesanan')
            ->leftJoin('kehadiran as kh', function ($join) use ($id) {
                $join->on('pk.id_peserta', '=', 'kh.id_peserta')
                    ->where('kh.id_jadwal', '=', $id);
            })
            ->where('p.id_batch', $jadwal->id_batch)
            ->where('p.status_pemesanan', 'aktif')
            ->select(
                'pk.id_peserta',
                'pk.nama_peserta',
                'pk.nomor_telepon',
                'pk.catatan_alergi',
                'kh.id_kehadiran',
                'kh.status_kehadiran',
                'kh.keterangan',
                'kh.waktu_pencatatan'
            )
            ->orderBy('pk.nama_peserta')
            ->get();

        return response()->json([
            'jadwal' => $jadwal,
            'jumlah_peserta' => $peserta->count(),
            'data' => $peserta
        ]);
    }

    // Mencatat kehadiran peserta
    public function store(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'id_peserta' => [
                'required',
                'integer',
                'exists:peserta_kelas,id_peserta'
            ],
            'status_kehadiran' => [
                'required',
                'in:hadir,izin,sakit,alpa,susulan'
            ],
            'keterangan' => [
                'nullable',
                'string'
            ]
        ]);

        $jadwal = $this->cekAksesJadwal($request, $id);

        if (!$jadwal) {
            return response()->json([
                'message' => 'Jadwal tidak ditemukan atau bukan tanggung jawab Anda.'
            ], 404);
        }

        if (in_array($jadwal->status_jadwal, ['dibatalkan', 'dijadwalkan_ulang'])) {
            return response()->json([
                'message' => 'Kehadiran tidak dapat dicatat untuk jadwal ini.'
            ], 422);
        }

        $pesertaTerdaftar = DB::table('peserta_kelas as pk')
            ->join('pemesanan as p', 'pk.id_pemesanan', '=', 'p.id_pemesanan')
            ->where('pk.id_peserta', $data['id_peserta'])
            ->where('p.id_batch', $jadwal->id_batch)
            ->where('p.status_pemesanan', 'aktif')
            ->exists();

        if (!$pesertaTerdaftar) {
            return response()->json([
                'message' => 'Peserta tidak terdaftar pada batch jadwal ini.'
            ], 422);
        }

        $kehadiran = DB::table('kehadiran')
            ->where('id_jadwal', $id)
            ->where('id_peserta', $data['id_peserta'])
            ->first();

        if ($kehadiran) {
            return response()->json([
                'message' => 'Kehadiran peserta sudah dicatat. Gunakan endpoint pembaruan untuk mengubahnya.'
            ], 422);
        }

        $idKehadiran = DB::table('kehadiran')->insertGetId([
            'id_jadwal' => $id,
            'id_peserta' => $data['id_peserta'],
            'status_kehadiran' => $data['status_kehadiran'],
            'keterangan' => $data['keterangan'] ?? null
        ], 'id_kehadiran');

        $hasil = DB::table('kehadiran')
            ->where('id_kehadiran', $idKehadiran)
            ->first();

        return response()->json([
            'message' => 'Kehadiran berhasil dicatat.',
            'data' => $hasil
        ], 201);
    }

    // Memperbarui catatan kehadiran peserta
    public function update(Request $request, int $id, int $idPeserta): JsonResponse
    {
        $data = $request->validate([
            'status_kehadiran' => [
                'required',
                'in:hadir,izin,sakit,alpa,susulan'
            ],
            'keterangan' => [
                'nullable',
                'string'
            ]
        ]);

        $jadwal = $this->cekAksesJadwal($request, $id);

        if (!$jadwal) {
            return response()->json([
                'message' => 'Jadwal tidak ditemukan atau bukan tanggung jawab Anda.'
            ], 404);
        }

        if (in_array($jadwal->status_jadwal, ['dibatalkan', 'dijadwalkan_ulang'])) {
            return response()->json([
                'message' => 'Kehadiran tidak dapat diubah untuk jadwal ini.'
            ], 422);
        }

        $kehadiran = DB::table('kehadiran')
            ->where('id_jadwal', $id)
            ->where('id_peserta', $idPeserta)
            ->first();

        if (!$kehadiran) {
            return response()->json([
                'message' => 'Data kehadiran tidak ditemukan.'
            ], 404);
        }

        DB::table('kehadiran')
            ->where('id_kehadiran', $kehadiran->id_kehadiran)
            ->update([
                'status_kehadiran' => $data['status_kehadiran'],
                'keterangan' => $data['keterangan'] ?? null
            ]);

        $hasil = DB::table('kehadiran')
            ->where('id_kehadiran', $kehadiran->id_kehadiran)
            ->first();

        return response()->json([
            'message' => 'Kehadiran berhasil diperbarui.',
            'data' => $hasil
        ]);
    }
}
