<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\ProfilPengajar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Kelas milik guru yang sedang masuk. Guru hanya bisa menyimpan 'draf' atau 'diarsipkan';
 * menerbitkan ('dipublikasikan') dilakukan admin setelah konsultasi (lihat KelasAdminController).
 * Aturan "pengajar harus terverifikasi di kategori ini" dijaga trigger database.
 */
class KelasGuruController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $profil = $this->profil($request);
        return response()->json([
            'data' => Kelas::where('id_pengajar', $profil->id_pengajar)
                ->with('kategori:id_kategori,nama_kategori')
                ->withCount('rincianMateri')
                ->orderByDesc('tanggal_dibuat')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $profil = $this->profil($request);
        $data = $request->validate([
            'id_kategori'      => ['required', 'integer', 'exists:kategori_kelas,id_kategori'],
            'nama_kelas'       => ['required', 'string', 'max:200'],
            'deskripsi'        => ['nullable', 'string'],
            'level'            => ['required', Rule::in(['dasar', 'menengah', 'lanjutan'])],
            'tipe_pelaksanaan' => ['required', Rule::in(['tatap_muka', 'online'])],
            'nama_lokasi'      => ['nullable', 'string', 'max:200'],
            'alamat_lengkap'   => ['nullable', 'string'],
            'kota'             => ['nullable', 'string', 'max:100',
                                   Rule::requiredIf(fn () => $request->input('tipe_pelaksanaan') === 'tatap_muka')],
            'persyaratan'      => ['nullable', 'string'],
            'gambar_kelas'     => ['nullable', 'string', 'max:255'],
        ]);

        $kelas = Kelas::create($data + [
            'id_pengajar' => $profil->id_pengajar,
            'slug'        => $this->buatSlug($data['nama_kelas']),
            'status_kelas' => 'draf',
        ]);

        return response()->json(['data' => $kelas->refresh()], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $kelas = $this->milik($request, $id)->load(['kategori', 'rincianMateri', 'opsiKelas']);
        return response()->json(['data' => $kelas]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $kelas = $this->milik($request, $id);
        $data = $request->validate([
            'id_kategori'      => ['sometimes', 'integer', 'exists:kategori_kelas,id_kategori'],
            'nama_kelas'       => ['sometimes', 'string', 'max:200'],
            'deskripsi'        => ['nullable', 'string'],
            'level'            => ['sometimes', Rule::in(['dasar', 'menengah', 'lanjutan'])],
            'tipe_pelaksanaan' => ['sometimes', Rule::in(['tatap_muka', 'online'])],
            'nama_lokasi'      => ['nullable', 'string', 'max:200'],
            'alamat_lengkap'   => ['nullable', 'string'],
            'kota'             => ['nullable', 'string', 'max:100'],
            'persyaratan'      => ['nullable', 'string'],
            'gambar_kelas'     => ['nullable', 'string', 'max:255'],
            'status_kelas'     => ['sometimes', Rule::in(['draf', 'diarsipkan'])],
        ]);

        if (isset($data['status_kelas']) && $kelas->status_kelas === 'dipublikasikan'
            && $this->adaBatchAktif($kelas->id_kelas)) {
            return $this->tolakBatchAktif();
        }

        $kelas->update($data);   // slug sengaja tidak berubah agar tautan lama tetap berlaku
        return response()->json(['data' => $kelas->refresh()]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $kelas = $this->milik($request, $id);
        if ($this->adaBatchAktif($kelas->id_kelas)) {
            return $this->tolakBatchAktif();
        }
        $kelas->delete();   // soft delete (dihapus_pada)
        return response()->json(['message' => 'Kelas dihapus.']);
    }

    // ---------------------------------------------------------------

    private function profil(Request $request): ProfilPengajar
    {
        $profil = ProfilPengajar::where('id_pengguna', $request->user()->id_pengguna)->first();
        if (! $profil || $profil->status_pengajar !== 'aktif') {
            abort(403, 'Profil tutor Anda belum aktif.');
        }
        return $profil;
    }

    private function milik(Request $request, int $id): Kelas
    {
        return Kelas::where('id_pengajar', $this->profil($request)->id_pengajar)->findOrFail($id);
    }

    private function adaBatchAktif(int $idKelas): bool
    {
        return DB::table('batch_kelas as b')
            ->join('opsi_kelas as o', 'o.id_opsi', '=', 'b.id_opsi')
            ->where('o.id_kelas', $idKelas)
            ->whereIn('b.status_batch', ['dibuka', 'berjalan'])
            ->exists();
    }

    private function tolakBatchAktif(): JsonResponse
    {
        return response()->json([
            'message' => 'Kelas masih punya batch yang dibuka atau berjalan.',
            'kode'    => 'BATCH_AKTIF',
        ], 409);
    }

    private function buatSlug(string $nama): string
    {
        $dasar = Str::slug($nama) ?: 'kelas';
        $slug = $dasar;
        for ($i = 2; Kelas::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = $dasar . '-' . $i;
        }
        return $slug;
    }
}
