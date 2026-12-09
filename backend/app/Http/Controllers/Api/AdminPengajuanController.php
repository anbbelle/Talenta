<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Berkas;
use App\Support\Notif;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Admin: izin murid dan guru berhalangan (memanggil fungsi database). */
class AdminPengajuanController extends Controller
{
    // ---- Izin murid -----------------------------------------------------

    public function izin(Request $request): JsonResponse
    {
        $status = $request->query('status', 'menunggu');
        $baris = $this->daftar('murid', $status)->map(fn ($r) => tap($r, fn ($x) => $x->bukti_pendukung = Berkas::url($x->bukti_pendukung)));
        return response()->json(['data' => $baris]);
    }

    /**
     * Disetujui: kehadiran semua peserta pemesanan itu di sesi tersebut dicatat 'izin' (atau 'sakit'),
     * dan sesi susulan (id_jadwal_baru) boleh diisi admin.
     */
    public function prosesIzin(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'status' => ['required', Rule::in(['disetujui', 'ditolak'])], 'catatan_admin' => ['nullable', 'string'],
            'status_kehadiran' => ['sometimes', Rule::in(['izin', 'sakit'])], 'id_jadwal_baru' => ['nullable', 'integer'],
        ]);
        $admin = $request->user();

        DB::transaction(function () use ($id, $d, $admin) {
            $x = DB::table('pengajuan_reschedule')->where('id_pengajuan', $id)->where('jenis_pengaju', 'murid')->lockForUpdate()->first();
            abort_if(! $x, 404, 'Pengajuan tidak ditemukan.');
            abort_if($x->status_pengajuan !== 'menunggu', 409, 'Pengajuan sudah diproses.');

            DB::table('pengajuan_reschedule')->where('id_pengajuan', $id)->update([
                'status_pengajuan' => $d['status'], 'catatan_admin' => $d['catatan_admin'] ?? null,
                'id_jadwal_baru' => $d['id_jadwal_baru'] ?? null, 'id_admin_peninjau' => $admin->id_pengguna, 'tanggal_peninjauan' => now(),
            ]);
            if ($d['status'] === 'disetujui') {
                foreach (DB::table('peserta_kelas')->where('id_pemesanan', $x->id_pemesanan)->pluck('id_peserta') as $idPeserta) {
                    DB::table('kehadiran')->updateOrInsert(
                        ['id_jadwal' => $x->id_jadwal, 'id_peserta' => $idPeserta],
                        ['status_kehadiran' => $d['status_kehadiran'] ?? 'izin', 'keterangan' => 'Izin disetujui admin', 'waktu_pencatatan' => now()]
                    );
                }
            }
            Notif::kirim($x->id_pengaju, 'Pengajuan izin ' . $d['status'], 'Pengajuan izin Anda ' . $d['status'] . '.'
                . (! empty($d['id_jadwal_baru']) ? ' Sesi susulan sudah diatur.' : '') . ($d['catatan_admin'] ? ' Catatan: ' . $d['catatan_admin'] : ''),
                'reschedule', '/pemesanan/' . $x->id_pemesanan);
            Audit::catat($admin->id_pengguna, 'Proses izin peserta', $d['status'], 'pengajuan_reschedule', $id);
        });
        return response()->json(['message' => 'Pengajuan izin diproses.']);
    }

    // ---- Guru berhalangan -----------------------------------------------

    public function berhalangan(Request $request): JsonResponse
    {
        $status = $request->query('status', 'menunggu');
        $baris = $this->daftar('guru', $status)->map(fn ($r) => tap($r, fn ($x) => $x->bukti_pendukung = Berkas::url($x->bukti_pendukung)));
        return response()->json(['data' => $baris]);
    }

    /** Pratinjau: sesi mana saja milik guru itu yang bisa diambil pengganti (tanpa mengubah data). */
    public function pratinjau(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['id_pengganti' => ['required', 'integer'], 'sampai' => ['nullable', 'date']]);
        $p = $this->pengajuanGuru($id);
        $hasil = DB::select('select * from fn_cek_ganti_guru_mendatang(?, ?, ?::date, ?::date)', [$p->id_pengajar_efektif, $d['id_pengganti'], $p->tanggal_kelas, $d['sampai'] ?? null]);
        return response()->json(['data' => $hasil, 'semua_bisa' => collect($hasil)->every(fn ($r) => $r->bisa)]);
    }

    /** Menyelesaikan SATU sesi: guru_pengganti, reschedule (butuh id_jadwal_baru), atau batal. */
    public function selesaikan(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'jenis' => ['required', Rule::in(['guru_pengganti', 'reschedule', 'batal'])],
            'id_pengganti' => ['nullable', 'integer'], 'id_jadwal_baru' => ['nullable', 'integer'], 'catatan' => ['nullable', 'string'],
        ]);
        $this->pengajuanGuru($id);
        DB::select('select fn_selesaikan_guru_berhalangan(?, ?, ?, ?, ?, ?)',
            [$id, $request->user()->id_pengguna, $d['jenis'], $d['id_pengganti'] ?? null, $d['id_jadwal_baru'] ?? null, $d['catatan'] ?? null]);
        Audit::catat($request->user()->id_pengguna, 'Selesaikan tutor berhalangan', $d['jenis'], 'pengajuan_reschedule', $id);
        return response()->json(['message' => 'Laporan tutor berhalangan diselesaikan. Peserta terdampak sudah diberi tahu.']);
    }

    /** Guru berhalangan beberapa hari: ganti semua sesi mendatang dengan satu pengganti (semua atau tidak sama sekali). */
    public function gantiSemua(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['id_pengganti' => ['required', 'integer'], 'sampai' => ['nullable', 'date'], 'catatan' => ['nullable', 'string']]);
        $this->pengajuanGuru($id);
        $n = DB::selectOne('select fn_ganti_guru_semua_sesi_mendatang(?, ?, ?, ?::date, ?) as n',
            [$id, $request->user()->id_pengguna, $d['id_pengganti'], $d['sampai'] ?? null, $d['catatan'] ?? null])->n;
        Audit::catat($request->user()->id_pengguna, 'Ganti tutor semua sesi', "$n sesi", 'pengajuan_reschedule', $id);
        return response()->json(['message' => "$n sesi dialihkan ke tutor pengganti.", 'jumlah_sesi' => $n]);
    }

    // ---------------------------------------------------------------

    private function pengajuanGuru(int $id): object
    {
        $p = DB::table('pengajuan_reschedule as x')->join('jadwal_kelas as j', 'j.id_jadwal', '=', 'x.id_jadwal')
            ->where('x.id_pengajuan', $id)->where('x.jenis_pengaju', 'guru')->first(['x.id_pengajuan', 'j.id_pengajar_efektif', 'j.tanggal_kelas']);
        abort_if(! $p, 404, 'Laporan tutor tidak ditemukan.');
        return $p;
    }

    private function daftar(string $jenis, string $status)
    {
        return DB::table('pengajuan_reschedule as x')->join('jadwal_kelas as j', 'j.id_jadwal', '=', 'x.id_jadwal')
            ->join('rincian_materi as m', 'm.id_materi', '=', 'j.id_materi')->join('batch_kelas as b', 'b.id_batch', '=', 'j.id_batch')
            ->join('opsi_kelas as o', 'o.id_opsi', '=', 'b.id_opsi')->join('kelas as k', 'k.id_kelas', '=', 'o.id_kelas')
            ->join('pengguna as u', 'u.id_pengguna', '=', 'x.id_pengaju')
            ->where('x.jenis_pengaju', $jenis)->where('x.status_pengajuan', $status)->orderBy('j.tanggal_kelas')
            ->get(['x.id_pengajuan', 'x.id_jadwal', 'x.id_pemesanan', 'u.nama_lengkap as nama_pengaju', 'k.nama_kelas', 'b.id_batch', 'b.nama_batch',
                   'm.topik', 'j.tanggal_kelas', 'j.waktu_mulai', 'j.id_pengajar_efektif', 'x.alasan', 'x.bukti_pendukung',
                   'x.status_pengajuan', 'x.jenis_penyelesaian', 'x.tanggal_pengajuan']);
    }
}
