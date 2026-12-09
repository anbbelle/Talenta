<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Notif;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Admin: materi per pertemuan, opsi kelas (harga dan honor), batch, dan jadwal. */
class AdminKatalogController extends Controller
{
    // ---- Materi ---------------------------------------------------------

    public function tambahMateri(Request $request, int $idKelas): JsonResponse
    {
        abort_if(! DB::table('kelas')->where('id_kelas', $idKelas)->exists(), 404, 'Kelas tidak ditemukan.');
        $d = $request->validate($this->aturanMateri());
        $id = DB::table('rincian_materi')->insertGetId(['id_kelas' => $idKelas] + $d, 'id_materi');
        return response()->json(['data' => DB::table('rincian_materi')->where('id_materi', $id)->first()], 201);
    }

    public function ubahMateri(Request $request, int $id): JsonResponse
    {
        $d = $request->validate($this->aturanMateri(true));
        $n = DB::table('rincian_materi')->where('id_materi', $id)->update($d + ['tanggal_diperbarui' => now()]);
        abort_if($n === 0, 404, 'Materi tidak ditemukan.');
        return response()->json(['data' => DB::table('rincian_materi')->where('id_materi', $id)->first()]);
    }

    /** Gagal 409 MASIH_DIPAKAI bila materi sudah punya jadwal. */
    public function hapusMateri(int $id): JsonResponse
    {
        $n = DB::table('rincian_materi')->where('id_materi', $id)->delete();
        abort_if($n === 0, 404, 'Materi tidak ditemukan.');
        return response()->json(['message' => 'Materi dihapus.']);
    }

    // ---- Opsi kelas -----------------------------------------------------

    public function tambahOpsi(Request $request, int $idKelas): JsonResponse
    {
        abort_if(! DB::table('kelas')->where('id_kelas', $idKelas)->exists(), 404, 'Kelas tidak ditemukan.');
        $d = $this->rapikanOpsi($request->validate($this->aturanOpsi()));
        $id = DB::table('opsi_kelas')->insertGetId(['id_kelas' => $idKelas] + $d, 'id_opsi');
        Audit::catat($request->user()->id_pengguna, 'Buat opsi kelas', $d['tipe_kelas'], 'opsi_kelas', $id);
        return response()->json(['data' => DB::table('opsi_kelas')->where('id_opsi', $id)->first()], 201);
    }

    public function ubahOpsi(Request $request, int $id): JsonResponse
    {
        $d = $request->validate($this->aturanOpsi(true));
        $ada = DB::table('opsi_kelas')->where('id_opsi', $id)->first();
        abort_if(! $ada, 404, 'Opsi tidak ditemukan.');
        $d = $this->rapikanOpsi($d + ['tipe_kelas' => $ada->tipe_kelas]);
        DB::table('opsi_kelas')->where('id_opsi', $id)->update($d);
        Audit::catat($request->user()->id_pengguna, 'Ubah opsi kelas', null, 'opsi_kelas', $id);
        return response()->json(['data' => DB::table('opsi_kelas')->where('id_opsi', $id)->first()]);
    }

    public function hapusOpsi(int $id): JsonResponse
    {
        $n = DB::table('opsi_kelas')->where('id_opsi', $id)->delete();
        abort_if($n === 0, 404, 'Opsi tidak ditemukan.');
        return response()->json(['message' => 'Opsi dihapus.']);
    }

    // ---- Batch ----------------------------------------------------------

    public function tambahBatch(Request $request, int $idOpsi): JsonResponse
    {
        abort_if(! DB::table('opsi_kelas')->where('id_opsi', $idOpsi)->exists(), 404, 'Opsi tidak ditemukan.');
        $d = $request->validate([
            'nama_batch' => ['required', 'string', 'max:150'],
            'batas_pendaftaran' => ['required', 'date', 'after_or_equal:today'],
        ]);
        $id = DB::table('batch_kelas')->insertGetId(['id_opsi' => $idOpsi] + $d, 'id_batch');
        Audit::catat($request->user()->id_pengguna, 'Buat batch', $d['nama_batch'], 'batch_kelas', $id);
        return response()->json(['data' => DB::table('v_batch_ringkas')->where('id_batch', $id)->first()], 201);
    }

    public function ubahBatch(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'nama_batch' => ['sometimes', 'string', 'max:150'],
            'batas_pendaftaran' => ['sometimes', 'date'],
        ]);
        $n = DB::table('batch_kelas')->where('id_batch', $id)->where('status_batch', 'dibuka')->update($d);
        abort_if($n === 0, 409, 'Batch tidak ditemukan atau sudah tidak berstatus dibuka.');
        return response()->json(['data' => DB::table('v_batch_ringkas')->where('id_batch', $id)->first()]);
    }

    public function showBatch(int $id): JsonResponse
    {
        $b = DB::table('v_batch_ringkas')->where('id_batch', $id)->first();
        abort_if(! $b, 404, 'Batch tidak ditemukan.');
        $jadwal = DB::table('jadwal_kelas as j')->join('rincian_materi as m', 'm.id_materi', '=', 'j.id_materi')
            ->join('profil_pengajar as p', 'p.id_pengajar', '=', 'j.id_pengajar_efektif')
            ->join('pengguna as u', 'u.id_pengguna', '=', 'p.id_pengguna')
            ->where('j.id_batch', $id)->orderBy('j.tanggal_kelas')->orderBy('j.waktu_mulai')
            ->get(['j.id_jadwal', 'j.id_materi', 'm.urutan_pertemuan', 'm.topik', 'j.tanggal_kelas', 'j.waktu_mulai', 'j.waktu_selesai',
                   'j.status_jadwal', 'j.id_pengajar_pengganti', 'j.id_pengajar_efektif', 'u.nama_lengkap as nama_pengajar']);
        $pemesanan = DB::table('pemesanan as pm')->join('pengguna as u', 'u.id_pengguna', '=', 'pm.id_pengguna')
            ->where('pm.id_batch', $id)->orderBy('pm.tanggal_pemesanan')
            ->get(['pm.id_pemesanan', 'pm.kode_pemesanan', 'pm.status_pemesanan', 'u.nama_lengkap as nama_murid']);
        return response()->json(['data' => ['batch' => $b, 'jadwal' => $jadwal, 'pemesanan' => $pemesanan]]);
    }

    /**
     * Membatalkan batch oleh admin (misalnya guru tidak bisa mengajar dan tidak ada pengganti).
     * sumber 'guru' = refund proporsional sesi yang belum terlaksana; 'sistem' = refund penuh.
     */
    public function batalkanBatch(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string'], 'sumber' => ['required', Rule::in(['guru', 'sistem'])]]);
        $admin = $request->user();

        $jumlah = DB::transaction(function () use ($id, $d, $admin) {
            $b = DB::table('batch_kelas')->where('id_batch', $id)->lockForUpdate()->first();
            abort_if(! $b, 404, 'Batch tidak ditemukan.');
            abort_if(! in_array($b->status_batch, ['dibuka', 'berjalan'], true), 409, 'Batch ini sudah selesai atau dibatalkan.');

            DB::table('batch_kelas')->where('id_batch', $id)->update(['status_batch' => 'dibatalkan']);
            $n = 0;
            foreach (DB::table('pemesanan')->where('id_batch', $id)->where('status_pemesanan', 'aktif')->get(['id_pemesanan', 'id_pengguna']) as $pm) {
                // Hitung refund SEBELUM jadwal diubah, supaya proporsi sesi tersisa benar.
                $refund = DB::selectOne('select fn_hitung_refund(?, ?) as v', [$pm->id_pemesanan, $d['sumber']])->v;
                $idBatal = DB::table('pembatalan_pemesanan')->insertGetId([
                    'id_pemesanan' => $pm->id_pemesanan, 'id_pengaju' => null, 'alasan_pembatalan' => 'Batch dibatalkan: ' . $d['alasan'],
                    'status_pembatalan' => 'disetujui', 'id_admin_peninjau' => $admin->id_pengguna, 'tanggal_peninjauan' => now(),
                ], 'id_pembatalan');
                DB::table('pengembalian_dana')->insert([
                    'id_pembatalan' => $idBatal, 'jumlah_refund' => $refund, 'sumber' => $d['sumber'], 'status_refund' => 'menunggu',
                ]);
                DB::table('pemesanan')->where('id_pemesanan', $pm->id_pemesanan)->update(['status_pemesanan' => 'dibatalkan']);
                Notif::kirim($pm->id_pengguna, 'Batch dibatalkan', 'Batch kelas Anda dibatalkan. Refund akan diproses admin.', 'pembatalan', '/pemesanan/' . $pm->id_pemesanan);
                $n++;
            }
            DB::table('pemesanan')->where('id_batch', $id)->where('status_pemesanan', 'menunggu_pembayaran')->update(['status_pemesanan' => 'dibatalkan']);
            DB::table('jadwal_kelas')->where('id_batch', $id)->where('status_jadwal', 'terjadwal')->update(['status_jadwal' => 'dibatalkan']);
            Audit::catat($admin->id_pengguna, 'Batalkan batch', $d['alasan'], 'batch_kelas', $id);
            return $n;
        });
        return response()->json(['message' => "Batch dibatalkan. $jumlah pemesanan aktif masuk antrean refund."]);
    }

    // ---- Jadwal ---------------------------------------------------------

    /** Membuat jadwal banyak pertemuan sekaligus untuk satu batch (semua atau tidak sama sekali). */
    public function tambahJadwal(Request $request, int $idBatch): JsonResponse
    {
        abort_if(! DB::table('batch_kelas')->where('id_batch', $idBatch)->exists(), 404, 'Batch tidak ditemukan.');
        $d = $request->validate([
            'jadwal' => ['required', 'array', 'min:1', 'max:30'],
            'jadwal.*.id_materi' => ['required', 'integer'],
            'jadwal.*.tanggal_kelas' => ['required', 'date', 'after_or_equal:today'],
            'jadwal.*.waktu_mulai' => ['required', 'date_format:H:i'],
            'jadwal.*.id_pengajar_pengganti' => ['nullable', 'integer'],
            'jadwal.*.catatan' => ['nullable', 'string'],
        ]);
        $ids = DB::transaction(fn () => array_map(
            fn ($j) => DB::table('jadwal_kelas')->insertGetId(['id_batch' => $idBatch] + $j, 'id_jadwal'),
            $d['jadwal']
        ));
        Audit::catat($request->user()->id_pengguna, 'Buat jadwal', count($ids) . ' sesi', 'batch_kelas', $idBatch);
        return response()->json(['message' => count($ids) . ' sesi dijadwalkan.', 'id_jadwal' => $ids], 201);
    }

    /** Mengubah tanggal/jam sesi yang masih terjadwal; murid dan guru diberi tahu. */
    public function ubahJadwal(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'tanggal_kelas' => ['sometimes', 'date'], 'waktu_mulai' => ['sometimes', 'date_format:H:i'], 'catatan' => ['sometimes', 'nullable', 'string'],
        ]);
        $j = DB::table('jadwal_kelas')->where('id_jadwal', $id)->first();
        abort_if(! $j, 404, 'Sesi tidak ditemukan.');
        abort_if($j->status_jadwal !== 'terjadwal', 409, 'Hanya sesi terjadwal yang bisa diubah.');
        DB::table('jadwal_kelas')->where('id_jadwal', $id)->update($d);

        $baru = DB::table('jadwal_kelas')->where('id_jadwal', $id)->first();
        $teks = 'Jadwal sesi diubah menjadi ' . $baru->tanggal_kelas . ' pukul ' . substr($baru->waktu_mulai, 0, 5) . '.';
        $penerima = DB::table('pemesanan')->where('id_batch', $j->id_batch)->whereIn('status_pemesanan', ['aktif', 'menunggu_pembayaran'])->pluck('id_pengguna');
        foreach ($penerima as $idPengguna) {
            Notif::kirim($idPengguna, 'Jadwal berubah', $teks, 'reschedule', '/jadwal/' . $id);
        }
        Notif::kirim(DB::table('profil_pengajar')->where('id_pengajar', $baru->id_pengajar_efektif)->value('id_pengguna'), 'Jadwal berubah', $teks, 'reschedule', '/jadwal/' . $id);
        Audit::catat($request->user()->id_pengguna, 'Ubah jadwal', $teks, 'jadwal_kelas', $id);
        return response()->json(['data' => $baru]);
    }

    public function hapusJadwal(int $id): JsonResponse
    {
        $n = DB::table('jadwal_kelas')->where('id_jadwal', $id)->where('status_jadwal', 'terjadwal')->delete();
        abort_if($n === 0, 409, 'Sesi tidak ditemukan atau sudah tidak terjadwal.');
        return response()->json(['message' => 'Sesi dihapus.']);
    }

    // ---------------------------------------------------------------

    private function aturanMateri(bool $sebagian = false): array
    {
        $w = $sebagian ? 'sometimes' : 'required';
        return [
            'urutan_pertemuan' => [$w, 'integer', 'min:1'], 'topik' => [$w, 'string', 'max:200'],
            'produk_praktik' => ['nullable', 'string', 'max:200'], 'deskripsi' => ['nullable', 'string'],
            'alat_bahan' => ['nullable', 'string'], 'durasi_menit' => [$w, 'integer', 'between:15,480'],
        ];
    }

    private function aturanOpsi(bool $sebagian = false): array
    {
        $w = $sebagian ? 'sometimes' : 'required';
        return [
            'tipe_kelas' => [$w, Rule::in(['individu', 'kelompok'])],
            'honor_per_pertemuan' => [$w, 'numeric', 'min:0'], 'harga_paket' => [$w, 'numeric', 'gt:0'],
            'kuota_minimum' => [$w, 'integer', 'min:1'], 'kuota_maksimal' => [$w, 'integer', 'min:1', 'gte:kuota_minimum'],
            'status_opsi' => ['sometimes', Rule::in(['aktif', 'nonaktif'])],
        ];
    }

    /** Opsi Individu selalu berkuota 1 (aturan database). */
    private function rapikanOpsi(array $d): array
    {
        if (($d['tipe_kelas'] ?? null) === 'individu') {
            $d['kuota_minimum'] = 1;
            $d['kuota_maksimal'] = 1;
        }
        return $d;
    }
}
