<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KategoriKelas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KategoriKelasController extends Controller
{
    /** Publik: hanya kategori aktif. */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => KategoriKelas::where('status_kategori', 'aktif')->orderBy('nama_kategori')->get(),
        ]);
    }

    /** Admin: semua kategori. */
    public function semua(): JsonResponse
    {
        return response()->json(['data' => KategoriKelas::orderBy('nama_kategori')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->aturan());
        return response()->json(['data' => KategoriKelas::create($data)->refresh()], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $kategori = KategoriKelas::findOrFail($id);
        $kategori->update($request->validate($this->aturan(true)));
        return response()->json(['data' => $kategori->refresh()]);
    }

    /** Gagal dengan 409 MASIH_DIPAKAI bila sudah dipakai kelas/keahlian (foreign key). */
    public function destroy(int $id): JsonResponse
    {
        KategoriKelas::findOrFail($id)->delete();
        return response()->json(['message' => 'Kategori dihapus.']);
    }

    private function aturan(bool $sebagian = false): array
    {
        $wajib = $sebagian ? 'sometimes' : 'required';
        return [
            'nama_kategori'   => [$wajib, 'string', 'max:100'],
            'deskripsi'       => ['nullable', 'string'],
            'ikon'            => ['nullable', 'string', 'max:100'],
            'status_kategori' => ['sometimes', Rule::in(['aktif', 'nonaktif'])],
        ];
    }
}
