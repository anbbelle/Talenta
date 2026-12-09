<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Berkas;
use App\Support\Notif;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Admin: peninjauan guru, verifikasi keahlian, dan QC perubahan profil. */
class AdminGuruController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(['menunggu', 'revisi', 'aktif', 'ditolak', 'nonaktif'])]])['status'] ?? null;
        $baris = DB::table('profil_pengajar as p')->join('pengguna as u', 'u.id_pengguna', '=', 'p.id_pengguna')
            ->when($status, fn ($q) => $q->where('p.status_pengajar', $status))
            ->selectRaw("p.id_pengajar, u.nama_lengkap, u.email, p.kota, p.pengalaman_tahun, p.status_pengajar, p.tanggal_pendaftaran,
                (select count(*) from keahlian_pengajar k where k.id_pengajar = p.id_pengajar and k.status_verifikasi = 'menunggu') as keahlian_menunggu,
                (select count(*) from keahlian_pengajar k where k.id_pengajar = p.id_pengajar and k.status_verifikasi = 'terverifikasi') as keahlian_terverifikasi")
            ->orderByDesc('p.tanggal_pendaftaran')->paginate(20);
        return response()->json($baris);
    }

    public function show(int $id): JsonResponse
    {
        $p = DB::table('profil_pengajar as p')->join('pengguna as u', 'u.id_pengguna', '=', 'p.id_pengguna')
            ->where('p.id_pengajar', $id)->first(['p.*', 'u.nama_lengkap', 'u.email', 'u.nomor_telepon']);
        abort_if(! $p, 404, 'Tutor tidak ditemukan.');
        $p->foto_url = Berkas::url($p->foto_profil);
        $p->cv_tersedia = (bool) $p->file_cv;
        unset($p->file_cv);
        $keahlian = DB::table('keahlian_pengajar as k')->join('kategori_kelas as c', 'c.id_kategori', '=', 'k.id_kategori')
            ->where('k.id_pengajar', $id)->get(['k.*', 'c.nama_kategori'])
            ->map(fn ($r) => tap($r, fn ($x) => $x->file_sertifikat_url = Berkas::url($x->file_sertifikat)));
        return response()->json(['data' => [
            'profil' => $p, 'keahlian' => $keahlian,
            'ketersediaan' => DB::table('ketersediaan_pengajar')->where('id_pengajar', $id)->orderBy('hari')->get(),
        ]]);
    }

    /** Unduh CV guru (privat, hanya admin). */
    public function cv(int $id)
    {
        $path = DB::table('profil_pengajar')->where('id_pengajar', $id)->value('file_cv');
        abort_if(! $path || ! Storage::disk('local')->exists($path), 404, 'CV tidak tersedia.');
        return Storage::disk('local')->download($path, "cv-guru-$id." . pathinfo($path, PATHINFO_EXTENSION));
    }

    public function ubahStatus(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'status_pengajar' => ['required', Rule::in(['aktif', 'revisi', 'ditolak', 'nonaktif'])],
            'catatan_admin' => ['nullable', 'string'],
        ]);
        $admin = $request->user();
        $n = DB::table('profil_pengajar')->where('id_pengajar', $id)->update($d + [
            'id_admin_peninjau' => $admin->id_pengguna, 'tanggal_peninjauan' => now(),
        ]);
        abort_if($n === 0, 404, 'Tutor tidak ditemukan.');

        $idPengguna = DB::table('profil_pengajar')->where('id_pengajar', $id)->value('id_pengguna');
        $teks = ['aktif' => 'Profil Anda disetujui. Anda bisa mulai mengajukan keahlian dan kelas.',
                 'revisi' => 'Profil Anda perlu direvisi. Lihat catatan admin.', 'ditolak' => 'Pendaftaran Anda ditolak.',
                 'nonaktif' => 'Profil Anda dinonaktifkan.'][$d['status_pengajar']];
        Notif::kirim($idPengguna, 'Status profil tutor', $teks . ($d['catatan_admin'] ? ' Catatan: ' . $d['catatan_admin'] : ''), 'umum', '/guru/profil');
        Audit::catat($admin->id_pengguna, 'Tinjau profil tutor', "Status menjadi {$d['status_pengajar']}", 'profil_pengajar', $id);
        return response()->json(['message' => 'Status tutor diperbarui.']);
    }

    public function verifikasiKeahlian(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'status_verifikasi' => ['required', Rule::in(['terverifikasi', 'ditolak'])],
            'catatan_admin' => ['nullable', 'string'],
        ]);
        $admin = $request->user();
        $k = DB::table('keahlian_pengajar as k')->join('profil_pengajar as p', 'p.id_pengajar', '=', 'k.id_pengajar')
            ->join('kategori_kelas as c', 'c.id_kategori', '=', 'k.id_kategori')
            ->where('k.id_keahlian', $id)->first(['p.id_pengguna', 'c.nama_kategori', 'k.status_verifikasi']);
        abort_if(! $k, 404, 'Keahlian tidak ditemukan.');

        DB::table('keahlian_pengajar')->where('id_keahlian', $id)->update($d + [
            'id_admin_peninjau' => $admin->id_pengguna, 'tanggal_peninjauan' => now(),
        ]);
        Notif::kirim($k->id_pengguna, 'Verifikasi keahlian',
            "Keahlian {$k->nama_kategori} " . ($d['status_verifikasi'] === 'terverifikasi' ? 'terverifikasi.' : 'ditolak.')
            . ($d['catatan_admin'] ? ' Catatan: ' . $d['catatan_admin'] : ''), 'umum', '/guru/profil');
        Audit::catat($admin->id_pengguna, 'Verifikasi keahlian', "{$k->nama_kategori}: {$d['status_verifikasi']}", 'keahlian_pengajar', $id);
        return response()->json(['message' => 'Keahlian diperbarui.']);
    }

    public function perubahanProfil(Request $request): JsonResponse
    {
        $status = $request->query('status', 'menunggu');
        $baris = DB::table('pengajuan_perubahan_profil as x')->join('profil_pengajar as p', 'p.id_pengajar', '=', 'x.id_pengajar')
            ->join('pengguna as u', 'u.id_pengguna', '=', 'p.id_pengguna')->where('x.status_pengajuan', $status)
            ->orderBy('x.tanggal_pengajuan')->get(['x.id_pengajuan', 'x.id_pengajar', 'u.nama_lengkap', 'x.data_perubahan', 'x.status_pengajuan', 'x.tanggal_pengajuan'])
            ->map(fn ($r) => tap($r, fn ($x) => $x->data_perubahan = json_decode($x->data_perubahan, true)));
        return response()->json(['data' => $baris]);
    }

    /** Disetujui: isi perubahan diterapkan ke profil guru. */
    public function prosesPerubahanProfil(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['status' => ['required', Rule::in(['disetujui', 'ditolak'])], 'catatan_admin' => ['nullable', 'string']]);
        $admin = $request->user();

        DB::transaction(function () use ($id, $d, $admin) {
            $x = DB::table('pengajuan_perubahan_profil')->where('id_pengajuan', $id)->lockForUpdate()->first();
            abort_if(! $x, 404, 'Pengajuan tidak ditemukan.');
            abort_if($x->status_pengajuan !== 'menunggu', 409, 'Pengajuan sudah diproses.');

            DB::table('pengajuan_perubahan_profil')->where('id_pengajuan', $id)->update([
                'status_pengajuan' => $d['status'], 'catatan_admin' => $d['catatan_admin'] ?? null,
                'id_admin_peninjau' => $admin->id_pengguna, 'tanggal_peninjauan' => now(),
            ]);
            if ($d['status'] === 'disetujui') {
                DB::table('profil_pengajar')->where('id_pengajar', $x->id_pengajar)->update(json_decode($x->data_perubahan, true));
            }
            Notif::kirim(DB::table('profil_pengajar')->where('id_pengajar', $x->id_pengajar)->value('id_pengguna'),
                'Perubahan profil', 'Pengajuan perubahan profil Anda ' . $d['status'] . '.', 'umum', '/guru/profil');
            Audit::catat($admin->id_pengguna, 'Proses perubahan profil', $d['status'], 'pengajuan_perubahan_profil', $id);
        });
        return response()->json(['message' => 'Pengajuan diproses.']);
    }
}
