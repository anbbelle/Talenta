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

/** Admin: antrean persetujuan, verifikasi pembayaran, pembatalan, refund, honor, dan laporan. */
class AdminTransaksiController extends Controller
{
    public function antrean(): JsonResponse
    {
        return response()->json(['data' => DB::table('v_antrean_persetujuan')->orderBy('tanggal_pengajuan')->get()]);
    }

    // ---- Pembayaran -----------------------------------------------------

    public function pembayaran(Request $request): JsonResponse
    {
        $status = $request->query('status', 'menunggu_verifikasi');
        $baris = DB::table('pembayaran as p')->join('pemesanan as pm', 'pm.id_pemesanan', '=', 'p.id_pemesanan')
            ->join('pengguna as u', 'u.id_pengguna', '=', 'pm.id_pengguna')->where('p.status_pembayaran', $status)
            ->orderBy('p.tanggal_pembayaran')
            ->get(['p.id_pembayaran', 'p.id_pemesanan', 'pm.kode_pemesanan', 'pm.status_pemesanan', 'u.nama_lengkap as nama_murid',
                   'p.metode_pembayaran', 'p.nama_bank_pengirim', 'p.jumlah_pembayaran', 'p.bukti_pembayaran', 'p.status_pembayaran', 'p.tanggal_pembayaran'])
            ->map(fn ($r) => tap($r, fn ($x) => $x->bukti_pembayaran = Berkas::url($x->bukti_pembayaran)));
        return response()->json(['data' => $baris]);
    }

    /** Lunas -> database otomatis mengaktifkan pemesanan. Ditolak -> murid mengunggah ulang. */
    public function verifikasiPembayaran(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['status' => ['required', Rule::in(['lunas', 'ditolak'])], 'catatan_verifikasi' => ['nullable', 'string']]);
        $admin = $request->user();

        DB::transaction(function () use ($id, $d, $admin) {
            $p = DB::table('pembayaran as p')->join('pemesanan as pm', 'pm.id_pemesanan', '=', 'p.id_pemesanan')
                ->where('p.id_pembayaran', $id)->lockForUpdate()
                ->first(['p.status_pembayaran', 'pm.id_pemesanan', 'pm.id_pengguna', 'pm.status_pemesanan', 'pm.kode_pemesanan']);
            abort_if(! $p, 404, 'Pembayaran tidak ditemukan.');
            abort_if($p->status_pembayaran !== 'menunggu_verifikasi', 409, 'Pembayaran sudah diverifikasi.');
            if ($d['status'] === 'lunas' && $p->status_pemesanan !== 'menunggu_pembayaran') {
                abort(409, 'Pemesanan sudah ' . $p->status_pemesanan . '. Tolak pembayaran ini dan proses pengembaliannya secara manual.');
            }
            DB::table('pembayaran')->where('id_pembayaran', $id)->update([
                'status_pembayaran' => $d['status'], 'catatan_verifikasi' => $d['catatan_verifikasi'] ?? null,
                'id_admin_verifikator' => $admin->id_pengguna, 'tanggal_verifikasi' => now(),
            ]);
            Notif::kirim($p->id_pengguna, $d['status'] === 'lunas' ? 'Pembayaran diterima' : 'Pembayaran ditolak',
                $d['status'] === 'lunas'
                    ? "Pembayaran {$p->kode_pemesanan} diterima. Kursi Anda aktif."
                    : "Bukti bayar {$p->kode_pemesanan} ditolak. " . ($d['catatan_verifikasi'] ?? 'Silakan unggah ulang.'),
                'pembayaran', '/pemesanan/' . $p->id_pemesanan);
            Audit::catat($admin->id_pengguna, 'Verifikasi pembayaran', $p->kode_pemesanan . ': ' . $d['status'], 'pembayaran', $id);
        });
        return response()->json(['message' => 'Pembayaran diverifikasi.']);
    }

    // ---- Pembatalan -----------------------------------------------------

    public function pembatalan(Request $request): JsonResponse
    {
        $status = $request->query('status', 'menunggu');
        $baris = DB::table('pembatalan_pemesanan as b')->join('pemesanan as pm', 'pm.id_pemesanan', '=', 'b.id_pemesanan')
            ->leftJoin('pengguna as u', 'u.id_pengguna', '=', 'pm.id_pengguna')->where('b.status_pembatalan', $status)
            ->orderBy('b.tanggal_pengajuan')
            ->get(['b.id_pembatalan', 'b.id_pemesanan', 'pm.kode_pemesanan', 'u.nama_lengkap as nama_murid', 'b.alasan_pembatalan',
                   'b.nama_bank_tujuan', 'b.nomor_rekening_tujuan', 'b.nama_pemilik_rekening', 'b.status_pembatalan', 'b.tanggal_pengajuan'])
            ->map(fn ($r) => tap($r, fn ($x) => $x->estimasi_refund = (float) DB::selectOne('select fn_hitung_refund(?, ?, ?::date) as v', [$x->id_pemesanan, 'murid', substr($x->tanggal_pengajuan, 0, 10)])->v));
        return response()->json(['data' => $baris]);
    }

    /** Disetujui: pemesanan dibatalkan dan (bila sudah bayar) refund dibuat menurut kebijakan pada tanggal pengajuan. */
    public function prosesPembatalan(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['status' => ['required', Rule::in(['disetujui', 'ditolak'])], 'catatan_admin' => ['nullable', 'string']]);
        $admin = $request->user();

        $hasil = DB::transaction(function () use ($id, $d, $admin) {
            $b = DB::table('pembatalan_pemesanan')->where('id_pembatalan', $id)->lockForUpdate()->first();
            abort_if(! $b, 404, 'Pembatalan tidak ditemukan.');
            abort_if($b->status_pembatalan !== 'menunggu', 409, 'Pembatalan sudah diproses.');
            $pm = DB::table('pemesanan')->where('id_pemesanan', $b->id_pemesanan)->first(['id_pengguna', 'kode_pemesanan']);

            $refund = 0.0;
            if ($d['status'] === 'disetujui') {
                $refund = (float) DB::selectOne('select fn_hitung_refund(?, ?, ?::date) as v', [$b->id_pemesanan, 'murid', substr($b->tanggal_pengajuan, 0, 10)])->v;
                DB::table('pemesanan')->where('id_pemesanan', $b->id_pemesanan)->update(['status_pemesanan' => 'dibatalkan']);
                if ($refund > 0) {
                    DB::table('pengembalian_dana')->insert(['id_pembatalan' => $id, 'jumlah_refund' => $refund, 'sumber' => 'murid', 'status_refund' => 'menunggu']);
                }
            }
            DB::table('pembatalan_pemesanan')->where('id_pembatalan', $id)->update([
                'status_pembatalan' => $d['status'], 'catatan_admin' => $d['catatan_admin'] ?? null,
                'id_admin_peninjau' => $admin->id_pengguna, 'tanggal_peninjauan' => now(),
            ]);
            Notif::kirim($pm->id_pengguna, 'Pembatalan ' . $d['status'],
                $d['status'] === 'disetujui'
                    ? ("Pemesanan {$pm->kode_pemesanan} dibatalkan." . ($refund > 0 ? ' Refund Rp' . number_format($refund, 0, ',', '.') . ' akan diproses.' : ' Tidak ada refund sesuai kebijakan.'))
                    : "Pengajuan pembatalan {$pm->kode_pemesanan} ditolak.",
                'pembatalan', '/pemesanan/' . $b->id_pemesanan);
            Audit::catat($admin->id_pengguna, 'Proses pembatalan', $pm->kode_pemesanan . ': ' . $d['status'], 'pembatalan_pemesanan', $id);
            return $refund;
        });
        return response()->json(['message' => 'Pembatalan diproses.', 'jumlah_refund' => $hasil]);
    }

    // ---- Refund ---------------------------------------------------------

    public function refund(Request $request): JsonResponse
    {
        $status = $request->query('status', 'menunggu');
        $baris = DB::table('pengembalian_dana as r')->join('pembatalan_pemesanan as b', 'b.id_pembatalan', '=', 'r.id_pembatalan')
            ->join('pemesanan as pm', 'pm.id_pemesanan', '=', 'b.id_pemesanan')->leftJoin('pengguna as u', 'u.id_pengguna', '=', 'pm.id_pengguna')
            ->where('r.status_refund', $status)->orderBy('b.tanggal_pengajuan')
            ->get(['r.id_refund', 'pm.kode_pemesanan', 'u.nama_lengkap as nama_murid', 'r.jumlah_refund', 'r.sumber', 'r.status_refund',
                   'b.nama_bank_tujuan', 'b.nomor_rekening_tujuan', 'b.nama_pemilik_rekening']);
        return response()->json(['data' => $baris]);
    }

    /** menunggu -> diproses -> selesai (bukti transfer opsional). Setelah selesai data terkunci. */
    public function prosesRefund(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['status' => ['required', Rule::in(['diproses', 'selesai', 'ditolak'])], 'bukti' => array_merge(['nullable'], Berkas::DOKUMEN)]);
        $admin = $request->user();
        $r = DB::table('pengembalian_dana as r')->join('pembatalan_pemesanan as b', 'b.id_pembatalan', '=', 'r.id_pembatalan')
            ->join('pemesanan as pm', 'pm.id_pemesanan', '=', 'b.id_pemesanan')->where('r.id_refund', $id)
            ->first(['r.status_refund', 'r.jumlah_refund', 'pm.id_pengguna', 'pm.id_pemesanan', 'pm.kode_pemesanan']);
        abort_if(! $r, 404, 'Refund tidak ditemukan.');

        $isi = ['status_refund' => $d['status'], 'id_admin_pemroses' => $admin->id_pengguna];
        if ($d['status'] === 'selesai') {
            $isi['tanggal_pengembalian'] = now();
        }
        if ($request->hasFile('bukti')) {
            $isi['bukti_pengembalian'] = Berkas::simpan($request->file('bukti'), 'bukti-refund');
        }
        DB::table('pengembalian_dana')->where('id_refund', $id)->update($isi);

        if ($d['status'] === 'selesai') {
            Notif::kirim($r->id_pengguna, 'Refund selesai', "Refund Rp" . number_format($r->jumlah_refund, 0, ',', '.') . " untuk {$r->kode_pemesanan} sudah ditransfer.", 'refund', '/pemesanan/' . $r->id_pemesanan);
        }
        Audit::catat($admin->id_pengguna, 'Proses refund', $r->kode_pemesanan . ': ' . $d['status'], 'pengembalian_dana', $id);
        return response()->json(['message' => 'Refund diperbarui.']);
    }

    // ---- Honor ----------------------------------------------------------

    public function honor(Request $request): JsonResponse
    {
        $status = $request->query('status', 'menunggu');
        $baris = DB::table('pembayaran_honor_pengajar as h')->join('jadwal_kelas as j', 'j.id_jadwal', '=', 'h.id_jadwal')
            ->join('profil_pengajar as p', 'p.id_pengajar', '=', 'h.id_pengajar')->join('pengguna as u', 'u.id_pengguna', '=', 'p.id_pengguna')
            ->join('batch_kelas as b', 'b.id_batch', '=', 'j.id_batch')->join('opsi_kelas as o', 'o.id_opsi', '=', 'b.id_opsi')
            ->join('kelas as k', 'k.id_kelas', '=', 'o.id_kelas')
            ->where('h.status_pembayaran', $status)->orderBy('j.tanggal_kelas')
            ->get(['h.id_pembayaran_honor', 'u.nama_lengkap as nama_guru', 'p.nama_bank', 'p.nomor_rekening', 'p.nama_pemilik_rekening',
                   'k.nama_kelas', 'b.nama_batch', 'j.tanggal_kelas', 'h.jumlah_honor', 'h.status_pembayaran', 'h.nomor_referensi']);
        return response()->json(['data' => $baris]);
    }

    /** menunggu -> diproses -> dibayar. Guru diberi notifikasi oleh trigger saat dibayar. */
    public function prosesHonor(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'status' => ['required', Rule::in(['diproses', 'dibayar'])],
            'nomor_referensi' => ['nullable', 'string', 'max:100'], 'bukti' => array_merge(['nullable'], Berkas::DOKUMEN),
        ]);
        $admin = $request->user();
        $isi = ['status_pembayaran' => $d['status'], 'id_admin_pemroses' => $admin->id_pengguna];
        if ($d['status'] === 'dibayar') {
            $isi['tanggal_pembayaran'] = now();
        }
        if (! empty($d['nomor_referensi'])) {
            $isi['nomor_referensi'] = $d['nomor_referensi'];
        }
        if ($request->hasFile('bukti')) {
            $isi['bukti_pembayaran'] = Berkas::simpan($request->file('bukti'), 'bukti-honor');
        }
        $n = DB::table('pembayaran_honor_pengajar')->where('id_pembayaran_honor', $id)->update($isi);
        abort_if($n === 0, 404, 'Honor tidak ditemukan.');
        Audit::catat($admin->id_pengguna, 'Proses honor', $d['status'], 'pembayaran_honor_pengajar', $id);
        return response()->json(['message' => 'Honor diperbarui.']);
    }

    // ---- Laporan --------------------------------------------------------

    public function laporan(): JsonResponse
    {
        $batch = DB::table('v_laporan_batch')->orderByDesc('id_batch')->get();
        return response()->json(['data' => [
            'total' => [
                'pemasukan' => (float) $batch->sum('pemasukan'), 'honor_dibayar' => (float) $batch->sum('honor_dibayar'),
                'refund_selesai' => (float) $batch->sum('refund_selesai'), 'profit' => (float) $batch->sum('profit'),
            ],
            'per_batch' => $batch,
            'margin_opsi' => DB::table('v_proyeksi_margin_opsi')->orderByDesc('rugi_di_kuota_min')->get(),
        ]]);
    }
}
