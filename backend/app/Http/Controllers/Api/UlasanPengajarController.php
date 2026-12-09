<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Database\QueryException;

class UlasanPengajarController extends Controller
{
    // Melihat ulasan milik murid yang sedang login
    public function index(): JsonResponse
    {
        $pengguna = auth()->user();

        $ulasan = DB::table('ulasan_pengajar as u')
            ->join('pemesanan as p', 'u.id_pemesanan', '=', 'p.id_pemesanan')
            ->join('batch_kelas as b', 'p.id_batch', '=', 'b.id_batch')
            ->join('opsi_kelas as o', 'b.id_opsi', '=', 'o.id_opsi')
            ->join('kelas as k', 'o.id_kelas', '=', 'k.id_kelas')
            ->where('p.id_pengguna', $pengguna->id_pengguna)
            ->select(
                'u.id_ulasan',
                'u.id_pemesanan',
                'u.nilai_ulasan',
                'u.komentar',
                'u.status_ulasan',
                'u.tanggal_ulasan',
                'k.nama_kelas'
            )
            ->orderByDesc('u.tanggal_ulasan')
            ->get();

        return response()->json([
            'message' => 'Riwayat ulasan berhasil diambil.',
            'data' => $ulasan
        ]);
    }

    // Membuat ulasan pengajar
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_pemesanan' => 'required|integer|exists:pemesanan,id_pemesanan',
            'nilai_ulasan' => 'required|integer|min:1|max:5',
            'komentar' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Data yang dimasukkan tidak valid.',
                'errors' => $validator->errors()
            ], 422);
        }

        $pengguna = auth()->user();

        $pemesanan = DB::table('pemesanan')
            ->where('id_pemesanan', $request->id_pemesanan)
            ->where('id_pengguna', $pengguna->id_pengguna)
            ->first();

        if (!$pemesanan) {
            return response()->json([
                'message' => 'Pemesanan tidak ditemukan atau bukan milik Anda.'
            ], 404);
        }

        if ($pemesanan->status_pemesanan !== 'selesai') {
            return response()->json([
                'message' => 'Ulasan hanya dapat diberikan untuk pemesanan yang sudah selesai.'
            ], 422);
        }

        $sudahMengulas = DB::table('ulasan_pengajar')
            ->where('id_pemesanan', $request->id_pemesanan)
            ->exists();

        if ($sudahMengulas) {
            return response()->json([
                'message' => 'Pemesanan ini sudah memiliki ulasan.'
            ], 409);
        }

        try {
            $idUlasan = DB::table('ulasan_pengajar')->insertGetId([
                'id_pemesanan' => $request->id_pemesanan,
                'nilai_ulasan' => $request->nilai_ulasan,
                'komentar' => $request->komentar,
            ], 'id_ulasan');

            $ulasan = DB::table('ulasan_pengajar')
                ->where('id_ulasan', $idUlasan)
                ->first();

            return response()->json([
                'message' => 'Ulasan berhasil ditambahkan.',
                'data' => $ulasan
            ], 201);

        } catch (QueryException $e) {
            return response()->json([
                'message' => 'Ulasan gagal ditambahkan. Pastikan pemesanan belum pernah diulas dan sudah selesai.'
            ], 422);
        }
    }

    // Mengubah ulasan milik murid
    public function update(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nilai_ulasan' => 'sometimes|required|integer|min:1|max:5',
            'komentar' => 'sometimes|nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Data yang dimasukkan tidak valid.',
                'errors' => $validator->errors()
            ], 422);
        }

        $pengguna = auth()->user();

        $ulasan = DB::table('ulasan_pengajar as u')
            ->join('pemesanan as p', 'u.id_pemesanan', '=', 'p.id_pemesanan')
            ->where('u.id_ulasan', $id)
            ->where('p.id_pengguna', $pengguna->id_pengguna)
            ->select('u.id_ulasan')
            ->first();

        if (!$ulasan) {
            return response()->json([
                'message' => 'Ulasan tidak ditemukan atau bukan milik Anda.'
            ], 404);
        }

        $dataUpdate = [];

        if ($request->exists('nilai_ulasan')) {
            $dataUpdate['nilai_ulasan'] = $request->nilai_ulasan;
        }

        if ($request->exists('komentar')) {
            $dataUpdate['komentar'] = $request->komentar;
        }

        if (empty($dataUpdate)) {
            return response()->json([
                'message' => 'Tidak ada data yang diubah.'
            ], 422);
        }

        DB::table('ulasan_pengajar')
            ->where('id_ulasan', $id)
            ->update($dataUpdate);

        $data = DB::table('ulasan_pengajar')
            ->where('id_ulasan', $id)
            ->first();

        return response()->json([
            'message' => 'Ulasan berhasil diperbarui.',
            'data' => $data
        ]);
    }

    // Menghapus ulasan milik murid
    public function destroy($id): JsonResponse
    {
        $pengguna = auth()->user();

        $ulasan = DB::table('ulasan_pengajar as u')
            ->join('pemesanan as p', 'u.id_pemesanan', '=', 'p.id_pemesanan')
            ->where('u.id_ulasan', $id)
            ->where('p.id_pengguna', $pengguna->id_pengguna)
            ->select('u.id_ulasan')
            ->first();

        if (!$ulasan) {
            return response()->json([
                'message' => 'Ulasan tidak ditemukan atau bukan milik Anda.'
            ], 404);
        }

        DB::table('ulasan_pengajar')
            ->where('id_ulasan', $id)
            ->delete();

        return response()->json([
            'message' => 'Ulasan berhasil dihapus.'
        ]);
    }

    // Pengajar melihat ulasan untuk kelas yang diajarnya
    public function indexGuru(): JsonResponse
    {
        $pengguna = auth()->user();

        $pengajar = DB::table('profil_pengajar')
            ->where('id_pengguna', $pengguna->id_pengguna)
            ->first();

        if (!$pengajar) {
            return response()->json([
                'message' => 'Profil tutor tidak ditemukan.'
            ], 404);
        }

        $ulasan = DB::table('ulasan_pengajar as u')
            ->join('pemesanan as p', 'u.id_pemesanan', '=', 'p.id_pemesanan')
            ->join('batch_kelas as b', 'p.id_batch', '=', 'b.id_batch')
            ->join('opsi_kelas as o', 'b.id_opsi', '=', 'o.id_opsi')
            ->join('kelas as k', 'o.id_kelas', '=', 'k.id_kelas')
            ->where('k.id_pengajar', $pengajar->id_pengajar)
            ->where('u.status_ulasan', 'tampil')
            ->select(
                'u.id_ulasan',
                'u.nilai_ulasan',
                'u.komentar',
                'u.tanggal_ulasan',
                'k.nama_kelas'
            )
            ->orderByDesc('u.tanggal_ulasan')
            ->get();

        return response()->json([
            'message' => 'Ulasan kelas berhasil diambil.',
            'data' => $ulasan
        ]);
    }
}