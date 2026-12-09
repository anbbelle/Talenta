<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Admin: moderasi ulasan, pengaturan kebijakan, akun pengguna, dan riwayat aktivitas. */
class AdminSistemController extends Controller
{
    public function ulasan(Request $request): JsonResponse
    {
        $status = $request->query('status', 'tampil');
        $baris = DB::table('ulasan_pengajar as ul')->join('pemesanan as pm', 'pm.id_pemesanan', '=', 'ul.id_pemesanan')
            ->join('pengguna as u', 'u.id_pengguna', '=', 'pm.id_pengguna')->join('batch_kelas as b', 'b.id_batch', '=', 'pm.id_batch')
            ->join('opsi_kelas as o', 'o.id_opsi', '=', 'b.id_opsi')->join('kelas as k', 'k.id_kelas', '=', 'o.id_kelas')
            ->where('ul.status_ulasan', $status)->orderByDesc('ul.tanggal_ulasan')
            ->get(['ul.id_ulasan', 'u.nama_lengkap as nama_murid', 'k.nama_kelas', 'ul.nilai_ulasan', 'ul.komentar', 'ul.status_ulasan', 'ul.tanggal_ulasan']);
        return response()->json(['data' => $baris]);
    }

    public function ubahUlasan(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['status_ulasan' => ['required', Rule::in(['tampil', 'disembunyikan'])]]);
        $n = DB::table('ulasan_pengajar')->where('id_ulasan', $id)->update($d);
        abort_if($n === 0, 404, 'Ulasan tidak ditemukan.');
        Audit::catat($request->user()->id_pengguna, 'Moderasi ulasan', $d['status_ulasan'], 'ulasan_pengajar', $id);
        return response()->json(['message' => 'Status ulasan diperbarui.']);
    }

    public function pengaturan(): JsonResponse
    {
        return response()->json(['data' => DB::table('pengaturan')->orderBy('kunci')->get()]);
    }

    public function ubahPengaturan(Request $request, string $kunci): JsonResponse
    {
        // Kunci bayar_* berisi teks (nama bank, nomor rekening, dll); kunci kebijakan lain tetap angka.
        $teks = str_starts_with($kunci, 'bayar_');
        $d = $request->validate(['nilai' => $teks ? ['required', 'string', 'max:100'] : ['required', 'numeric', 'min:0']]);
        $n = DB::table('pengaturan')->where('kunci', $kunci)->update(['nilai' => $d['nilai']]);
        abort_if($n === 0, 404, 'Pengaturan tidak ditemukan.');
        Audit::catat($request->user()->id_pengguna, 'Ubah pengaturan', "$kunci = {$d['nilai']}", 'pengaturan');
        return response()->json(['message' => 'Pengaturan disimpan.']);
    }

    public function pengguna(Request $request): JsonResponse
    {
        $peran = $request->query('peran');
        $q = $request->query('q');
        $baris = DB::table('pengguna')->whereNull('dihapus_pada')
            ->when($peran, fn ($x) => $x->where('peran', $peran))
            ->when($q, fn ($x) => $x->where(fn ($y) => $y->where('nama_lengkap', 'ilike', '%' . addcslashes($q, '%_\\') . '%')->orWhere('email', 'ilike', '%' . addcslashes($q, '%_\\') . '%')))
            ->orderByDesc('tanggal_dibuat')->select('id_pengguna', 'nama_lengkap', 'email', 'nomor_telepon', 'peran', 'status_akun', 'terakhir_login', 'tanggal_dibuat')
            ->paginate(20);
        return response()->json($baris);
    }

    public function ubahStatusAkun(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['status_akun' => ['required', Rule::in(['aktif', 'nonaktif', 'diblokir'])]]);
        abort_if($id === $request->user()->id_pengguna, 422, 'Anda tidak bisa mengubah status akun sendiri.');
        $n = DB::table('pengguna')->where('id_pengguna', $id)->update($d);
        abort_if($n === 0, 404, 'Pengguna tidak ditemukan.');
        if ($d['status_akun'] !== 'aktif') {
            DB::table('personal_access_tokens')->where('tokenable_type', 'App\\Models\\Pengguna')->where('tokenable_id', $id)->delete();
        }
        Audit::catat($request->user()->id_pengguna, 'Ubah status akun', $d['status_akun'], 'pengguna', $id);
        return response()->json(['message' => 'Status akun diperbarui.']);
    }

    public function aktivitas(): JsonResponse
    {
        return response()->json(DB::table('riwayat_aktivitas_admin as r')->join('pengguna as u', 'u.id_pengguna', '=', 'r.id_admin')
            ->orderByDesc('r.tanggal_aktivitas')->select('r.id_aktivitas', 'u.nama_lengkap as nama_admin', 'r.aktivitas', 'r.deskripsi', 'r.nama_tabel_terkait', 'r.tanggal_aktivitas')->paginate(30));
    }
}
