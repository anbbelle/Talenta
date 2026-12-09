<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Favorit kelas (murid) dan notifikasi (semua peran). */
class InteraksiController extends Controller
{
    public function favorit(Request $request): JsonResponse
    {
        $baris = DB::table('favorit_kelas as f')->join('kelas as k', 'k.id_kelas', '=', 'f.id_kelas')
            ->join('kategori_kelas as c', 'c.id_kategori', '=', 'k.id_kategori')
            ->where('f.id_pengguna', $request->user()->id_pengguna)->where('k.status_kelas', 'dipublikasikan')->whereNull('k.dihapus_pada')
            ->orderByDesc('f.tanggal_ditambahkan')
            ->selectRaw("k.id_kelas, k.nama_kelas, k.slug, k.level, k.kota, c.nama_kategori,
                (select min(harga_paket) from opsi_kelas o where o.id_kelas = k.id_kelas and o.status_opsi = 'aktif') as harga_mulai")->get();
        return response()->json(['data' => $baris]);
    }

    public function tambahFavorit(Request $request): JsonResponse
    {
        $d = $request->validate(['id_kelas' => ['required', 'integer', 'exists:kelas,id_kelas']]);
        // Idempoten: menyimpan kelas yang sudah ada di favorit tidak error (UNIQUE id_pengguna + id_kelas).
        DB::table('favorit_kelas')->insertOrIgnore(['id_pengguna' => $request->user()->id_pengguna, 'id_kelas' => $d['id_kelas']]);
        return response()->json(['message' => 'Ditambahkan ke favorit.'], 201);
    }

    public function hapusFavorit(Request $request, int $idKelas): JsonResponse
    {
        DB::table('favorit_kelas')->where('id_pengguna', $request->user()->id_pengguna)->where('id_kelas', $idKelas)->delete();
        return response()->json(['message' => 'Dihapus dari favorit.']);
    }

    public function notifikasi(Request $request): JsonResponse
    {
        $id = $request->user()->id_pengguna;
        return response()->json([
            'data' => DB::table('notifikasi')->where('id_pengguna', $id)->orderByDesc('tanggal_dibuat')->limit(50)->get(),
            'belum_dibaca' => DB::table('notifikasi')->where('id_pengguna', $id)->where('status_dibaca', false)->count(),
        ]);
    }

    public function baca(Request $request, int $id): JsonResponse
    {
        DB::table('notifikasi')->where('id_notifikasi', $id)->where('id_pengguna', $request->user()->id_pengguna)->update(['status_dibaca' => true]);
        return response()->json(['message' => 'Ditandai dibaca.']);
    }

    public function bacaSemua(Request $request): JsonResponse
    {
        DB::table('notifikasi')->where('id_pengguna', $request->user()->id_pengguna)->where('status_dibaca', false)->update(['status_dibaca' => true]);
        return response()->json(['message' => 'Semua ditandai dibaca.']);
    }
}
