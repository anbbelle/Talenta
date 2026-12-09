<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Admin: membuat, melihat, mengubah, dan menerbitkan kelas. */
class KelasAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $request->validate([
            'status' => ['nullable', Rule::in(['draf', 'dipublikasikan', 'diarsipkan'])],
        ])['status'] ?? null;

        $query = Kelas::with(['kategori:id_kategori,nama_kategori', 'pengajar:id_pengajar,id_pengguna', 'pengajar.pengguna:id_pengguna,nama_lengkap'])
            ->withCount('rincianMateri')
            ->withCount(['opsiKelas as opsi_aktif_count' => fn ($q) => $q->where('status_opsi', 'aktif')]);
        if ($status) {
            $query->where('status_kelas', $status);
        }
        return response()->json($query->orderByDesc('tanggal_dibuat')->paginate(20));
    }

    /** Detail lengkap untuk pengelolaan: materi, opsi (beserta proyeksi margin), dan batch. */
    public function show(int $id): JsonResponse
    {
        $kelas = Kelas::with(['kategori', 'pengajar:id_pengajar,id_pengguna', 'pengajar.pengguna:id_pengguna,nama_lengkap'])->findOrFail($id);
        $opsi = DB::table('opsi_kelas as o')->leftJoin('v_proyeksi_margin_opsi as v', 'v.id_opsi', '=', 'o.id_opsi')
            ->where('o.id_kelas', $id)->orderBy('o.tipe_kelas')
            ->get(['o.*', 'v.total_honor', 'v.markup_kuota_min_persen', 'v.markup_kuota_maks_persen', 'v.rugi_di_kuota_min']);
        return response()->json(['data' => [
            'kelas' => $kelas,
            'materi' => DB::table('rincian_materi')->where('id_kelas', $id)->orderBy('urutan_pertemuan')->get(),
            'opsi' => $opsi,
            'batch' => DB::table('v_batch_ringkas')->where('id_kelas', $id)->orderByDesc('tanggal_mulai')->get(),
        ]]);
    }

    /** Admin membuat kelas untuk seorang guru (setelah konsultasi garis besar course). */
    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['id_pengajar' => ['required', 'integer', 'exists:profil_pengajar,id_pengajar']] + $this->aturan());
        $kelas = Kelas::create($d + ['slug' => $this->buatSlug($d['nama_kelas']), 'status_kelas' => 'draf']);
        Audit::catat($request->user()->id_pengguna, 'Buat kelas', $kelas->nama_kelas, 'kelas', $kelas->id_kelas);
        return response()->json(['data' => $kelas->refresh()], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $kelas = Kelas::findOrFail($id);
        // id_pengajar boleh diubah admin; database menolaknya bila masih ada sesi terjadwal.
        $d = $request->validate(['id_pengajar' => ['sometimes', 'integer', 'exists:profil_pengajar,id_pengajar']] + $this->aturan(true));
        $kelas->update($d);
        Audit::catat($request->user()->id_pengguna, 'Ubah kelas', $kelas->nama_kelas, 'kelas', $id);
        return response()->json(['data' => $kelas->refresh()]);
    }

    public function ubahStatus(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['status_kelas' => ['required', Rule::in(['draf', 'dipublikasikan', 'diarsipkan'])]]);
        $kelas = Kelas::findOrFail($id);

        if ($data['status_kelas'] === 'dipublikasikan') {
            $materi = $kelas->rincianMateri()->count();
            $opsi = $kelas->opsiKelas()->where('status_opsi', 'aktif')->count();
            if ($materi < 1 || $opsi < 1) {
                return response()->json([
                    'message' => 'Kelas belum bisa diterbitkan: butuh minimal 1 materi pertemuan dan 1 opsi kelas aktif.',
                    'kode' => 'SYARAT_PUBLIKASI',
                ], 422);
            }
        }
        $kelas->update($data);
        Audit::catat($request->user()->id_pengguna, 'Ubah status kelas', $data['status_kelas'], 'kelas', $id);
        return response()->json(['data' => $kelas->refresh()]);
    }

    private function aturan(bool $sebagian = false): array
    {
        $w = $sebagian ? 'sometimes' : 'required';
        return [
            'id_kategori'      => [$w, 'integer', 'exists:kategori_kelas,id_kategori'],
            'nama_kelas'       => [$w, 'string', 'max:200'],
            'deskripsi'        => ['nullable', 'string'],
            'level'            => [$w, Rule::in(['dasar', 'menengah', 'lanjutan'])],
            'tipe_pelaksanaan' => [$w, Rule::in(['tatap_muka', 'online'])],
            'nama_lokasi'      => ['nullable', 'string', 'max:200'],
            'alamat_lengkap'   => ['nullable', 'string'],
            'kota'             => ['nullable', 'string', 'max:100'],
            'persyaratan'      => ['nullable', 'string'],
            'gambar_kelas'     => ['nullable', 'string', 'max:255'],
        ];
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
