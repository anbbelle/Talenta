<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class PerkembanganPesertaController extends Controller
{
    // Memastikan jadwal merupakan kelas yang diajar oleh pengajar login
    private function cekAksesJadwal($idJadwal)
    {
        $pengguna = auth()->user();

        $pengajar = DB::table('profil_pengajar')
            ->where('id_pengguna', $pengguna->id_pengguna)
            ->first();

        if (!$pengajar) {
            return null;
        }

        return DB::table('jadwal_kelas')
            ->where('id_jadwal', $idJadwal)
            ->where(function ($query) use ($pengajar) {
                $query->where('id_pengajar_efektif', $pengajar->id_pengajar)
                    ->orWhere('id_pengajar_pengganti', $pengajar->id_pengajar);
            })
            ->first();
    }

    // Melihat seluruh perkembangan peserta dari kelas yang diajar
    public function index(): JsonResponse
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

        $perkembangan = DB::table('perkembangan_peserta as pp')
            ->join('jadwal_kelas as jk', 'pp.id_jadwal', '=', 'jk.id_jadwal')
            ->join('peserta_kelas as pk', 'pp.id_peserta', '=', 'pk.id_peserta')
            ->join('pemesanan as p', 'pk.id_pemesanan', '=', 'p.id_pemesanan')
            ->join('batch_kelas as b', 'jk.id_batch', '=', 'b.id_batch')
            ->join('opsi_kelas as o', 'b.id_opsi', '=', 'o.id_opsi')
            ->join('kelas as k', 'o.id_kelas', '=', 'k.id_kelas')
            ->where(function ($query) use ($pengajar) {
                $query->where('jk.id_pengajar_efektif', $pengajar->id_pengajar)
                    ->orWhere('jk.id_pengajar_pengganti', $pengajar->id_pengajar);
            })
            ->select(
                'pp.id_perkembangan',
                'pp.id_peserta',
                'pp.id_jadwal',
                'pp.deskripsi_perkembangan',
                'pp.evaluasi',
                'pp.nilai',
                'pp.foto_hasil',
                'pp.tanggal_dibuat',
                'pk.nama_peserta',
                'k.nama_kelas',
                'jk.tanggal_kelas'
            )
            ->orderByDesc('pp.tanggal_dibuat')
            ->get();

        return response()->json([
            'message' => 'Data perkembangan peserta berhasil diambil.',
            'data' => $perkembangan
        ]);
    }

    // Melihat perkembangan peserta berdasarkan jadwal
    public function indexByJadwal($idJadwal): JsonResponse
    {
        $jadwal = $this->cekAksesJadwal($idJadwal);

        if (!$jadwal) {
            return response()->json([
                'message' => 'Jadwal tidak ditemukan atau bukan jadwal kelas yang Anda ajar.'
            ], 404);
        }

        $perkembangan = DB::table('perkembangan_peserta as pp')
            ->join('peserta_kelas as pk', 'pp.id_peserta', '=', 'pk.id_peserta')
            ->where('pp.id_jadwal', $idJadwal)
            ->select(
                'pp.id_perkembangan',
                'pp.id_peserta',
                'pp.id_jadwal',
                'pp.deskripsi_perkembangan',
                'pp.evaluasi',
                'pp.nilai',
                'pp.foto_hasil',
                'pp.tanggal_dibuat',
                'pk.nama_peserta'
            )
            ->orderByDesc('pp.tanggal_dibuat')
            ->get();

        return response()->json([
            'message' => 'Data perkembangan peserta berhasil diambil.',
            'data' => $perkembangan
        ]);
    }

    // Menambahkan perkembangan peserta
    public function store(Request $request, $idJadwal): JsonResponse
    {
        $jadwal = $this->cekAksesJadwal($idJadwal);

        if (!$jadwal) {
            return response()->json([
                'message' => 'Jadwal tidak ditemukan atau bukan jadwal kelas yang Anda ajar.'
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'id_peserta' => 'required|integer|exists:peserta_kelas,id_peserta',
            'deskripsi_perkembangan' => 'nullable|string',
            'evaluasi' => 'nullable|string',
            'nilai' => 'nullable|integer|min:0|max:100',
            'foto_hasil' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Data yang dimasukkan tidak valid.',
                'errors' => $validator->errors()
            ], 422);
        }

        // Memastikan peserta terdaftar pada batch jadwal dan pemesanannya aktif
        $peserta = DB::table('peserta_kelas as pk')
            ->join('pemesanan as p', 'pk.id_pemesanan', '=', 'p.id_pemesanan')
            ->where('pk.id_peserta', $request->id_peserta)
            ->where('p.id_batch', $jadwal->id_batch)
            ->where('p.status_pemesanan', 'aktif')
            ->first();

        if (!$peserta) {
            return response()->json([
                'message' => 'Peserta tidak terdaftar atau belum aktif pada batch jadwal ini.'
            ], 422);
        }

        $foto = null;

        if ($request->hasFile('foto_hasil')) {
            $foto = $request->file('foto_hasil')
                ->store('perkembangan-peserta', 'public');
        }

        $idPerkembangan = DB::table('perkembangan_peserta')->insertGetId([
            'id_peserta' => $request->id_peserta,
            'id_jadwal' => $idJadwal,
            'deskripsi_perkembangan' => $request->deskripsi_perkembangan,
            'evaluasi' => $request->evaluasi,
            'nilai' => $request->nilai,
            'foto_hasil' => $foto,
            'tanggal_dibuat' => now(),
        ], 'id_perkembangan');

        $data = DB::table('perkembangan_peserta')
            ->where('id_perkembangan', $idPerkembangan)
            ->first();

        return response()->json([
            'message' => 'Perkembangan peserta berhasil ditambahkan.',
            'data' => $data
        ], 201);
    }

    // Mengubah perkembangan peserta
    public function update(Request $request, $idPerkembangan): JsonResponse
    {
        $perkembangan = DB::table('perkembangan_peserta')
            ->where('id_perkembangan', $idPerkembangan)
            ->first();

        if (!$perkembangan) {
            return response()->json([
                'message' => 'Data perkembangan peserta tidak ditemukan.'
            ], 404);
        }

        $jadwal = $this->cekAksesJadwal($perkembangan->id_jadwal);

        if (!$jadwal) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses untuk mengubah perkembangan ini.'
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'deskripsi_perkembangan' => 'sometimes|nullable|string',
            'evaluasi' => 'sometimes|nullable|string',
            'nilai' => 'sometimes|nullable|integer|min:0|max:100',
            'foto_hasil' => 'sometimes|nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Data yang dimasukkan tidak valid.',
                'errors' => $validator->errors()
            ], 422);
        }

        $dataUpdate = [];

        if ($request->exists('deskripsi_perkembangan')) {
            $dataUpdate['deskripsi_perkembangan'] = $request->deskripsi_perkembangan;
        }

        if ($request->exists('evaluasi')) {
            $dataUpdate['evaluasi'] = $request->evaluasi;
        }

        if ($request->exists('nilai')) {
            $dataUpdate['nilai'] = $request->nilai;
        }

        if ($request->hasFile('foto_hasil')) {
            $fotoBaru = $request->file('foto_hasil')
                ->store('perkembangan-peserta', 'public');

            $dataUpdate['foto_hasil'] = $fotoBaru;
        }

        if (!empty($dataUpdate)) {
            DB::table('perkembangan_peserta')
                ->where('id_perkembangan', $idPerkembangan)
                ->update($dataUpdate);

            if (
                isset($dataUpdate['foto_hasil']) &&
                $perkembangan->foto_hasil
            ) {
                Storage::disk('public')->delete($perkembangan->foto_hasil);
            }
        }

        $data = DB::table('perkembangan_peserta')
            ->where('id_perkembangan', $idPerkembangan)
            ->first();

        return response()->json([
            'message' => 'Perkembangan peserta berhasil diperbarui.',
            'data' => $data
        ]);
    }

    // Menghapus perkembangan peserta
    public function destroy($idPerkembangan): JsonResponse
    {
        $perkembangan = DB::table('perkembangan_peserta')
            ->where('id_perkembangan', $idPerkembangan)
            ->first();

        if (!$perkembangan) {
            return response()->json([
                'message' => 'Data perkembangan peserta tidak ditemukan.'
            ], 404);
        }

        $jadwal = $this->cekAksesJadwal($perkembangan->id_jadwal);

        if (!$jadwal) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses untuk menghapus perkembangan ini.'
            ], 403);
        }

        DB::table('perkembangan_peserta')
            ->where('id_perkembangan', $idPerkembangan)
            ->delete();

        if ($perkembangan->foto_hasil) {
            Storage::disk('public')->delete($perkembangan->foto_hasil);
        }

        return response()->json([
            'message' => 'Perkembangan peserta berhasil dihapus.'
        ]);
    }
}