<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Berkas;
use App\Support\Notif;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Murid: memesan batch, membayar, memantau kelas, membatalkan, mengajukan izin, dan mengulas. */
class PemesananController extends Controller
{
    /**
     * Membuat pemesanan + peserta dalam satu transaksi. Murid hanya memesan untuk dirinya sendiri:
     * satu peserta, namanya selalu diambil dari akun (bukan dari kiriman klien), nomor telepon wajib.
     * Kursi ditahan begitu peserta dimasukkan; kursi penuh dijawab 409 KURSI_PENUH oleh database.
     * Harga dan batas bayar diisi trigger.
     */
    public function store(Request $request): JsonResponse
    {
        $d = $request->validate([
            'id_batch' => ['required', 'integer', 'exists:batch_kelas,id_batch'],
            'catatan_murid' => ['nullable', 'string'],
            'peserta' => ['required', 'array', 'size:1'],
            'peserta.0.nomor_telepon' => ['required', 'string', 'regex:/^\+?[0-9][0-9\s\-]{7,18}[0-9]$/'],
            'peserta.0.catatan_alergi' => ['nullable', 'string'],
        ], [
            'peserta.size' => 'Pemesanan hanya untuk satu peserta, yaitu akun Anda sendiri.',
            'peserta.0.nomor_telepon.required' => 'Nomor telepon wajib diisi.',
            'peserta.0.nomor_telepon.regex' => 'Nomor telepon tidak valid. Contoh: 081234567890.',
        ]);

        $pengguna = $request->user();
        $peserta = $d['peserta'][0];

        $id = DB::transaction(function () use ($d, $pengguna, $peserta) {
            $id = DB::table('pemesanan')->insertGetId([
                'id_pengguna' => $pengguna->id_pengguna, 'id_batch' => $d['id_batch'],
                'catatan_murid' => $d['catatan_murid'] ?? null,
            ], 'id_pemesanan');
            DB::table('peserta_kelas')->insert([
                'id_pemesanan' => $id, 'nama_peserta' => mb_substr($pengguna->nama_lengkap, 0, 150),
                'nomor_telepon' => trim($peserta['nomor_telepon']), 'catatan_alergi' => $peserta['catatan_alergi'] ?? null,
            ]);
            return $id;
        });

        $pm = $this->ringkasan($id);
        Notif::kirim($pengguna->id_pengguna, 'Pemesanan dibuat',
            'Selesaikan pembayaran sebelum ' . substr($pm->batas_waktu_pembayaran, 0, 16) . ' agar kursi Anda aman.', 'pembayaran', '/pemesanan/' . $id);
        return response()->json(['data' => $pm], 201);
    }

    /** Tujuan pembayaran (rekening bank dan gambar QRIS) yang diatur admin di tabel pengaturan. */
    public function infoPembayaran(): JsonResponse
    {
        $p = DB::table('pengaturan')->whereIn('kunci', ['bayar_bank', 'bayar_rekening', 'bayar_atas_nama', 'bayar_qris_gambar'])->pluck('nilai', 'kunci');
        return response()->json(['data' => [
            'bank' => $p['bayar_bank'] ?? null,
            'nomor_rekening' => $p['bayar_rekening'] ?? null,
            'atas_nama' => $p['bayar_atas_nama'] ?? null,
            'qris_gambar' => ($p['bayar_qris_gambar'] ?? null) ?: 'assets/qris.png',   // bawaan bila baris pengaturan belum ada
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        $baris = $this->dasar()->where('v.id_pengguna', $request->user()->id_pengguna)->orderByDesc('pm.tanggal_pemesanan')->get();
        return response()->json(['data' => $baris]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $pm = $this->milik($request, $id);
        $pembayaran = DB::table('pembayaran')->where('id_pemesanan', $id)->orderByDesc('tanggal_pembayaran')
            ->get(['id_pembayaran', 'metode_pembayaran', 'nama_bank_pengirim', 'jumlah_pembayaran', 'status_pembayaran', 'catatan_verifikasi', 'bukti_pembayaran', 'tanggal_pembayaran', 'tanggal_verifikasi'])
            ->map(fn ($r) => tap($r, fn ($x) => $x->bukti_pembayaran = Berkas::url($x->bukti_pembayaran)));
        $pembatalan = DB::table('pembatalan_pemesanan as b')->leftJoin('pengembalian_dana as r', 'r.id_pembatalan', '=', 'b.id_pembatalan')
            ->where('b.id_pemesanan', $id)->orderByDesc('b.tanggal_pengajuan')
            ->first(['b.status_pembatalan', 'b.alasan_pembatalan', 'b.catatan_admin', 'r.jumlah_refund', 'r.status_refund']);
        $foto = fn ($r) => tap($r, fn ($x) => $x->foto_hasil = Berkas::url($x->foto_hasil));

        return response()->json(['data' => [
            'pemesanan' => $pm,
            'peserta' => DB::table('peserta_kelas')->where('id_pemesanan', $id)->get(['id_peserta', 'nama_peserta', 'catatan_alergi']),
            'pembayaran' => $pembayaran,
            'tracker' => DB::table('v_tracker_murid')->where('id_pemesanan', $id)->orderBy('urutan_pertemuan')->orderBy('nama_peserta')->get()->map($foto),
            'pembatalan' => $pembatalan,
            'sudah_diulas' => DB::table('ulasan_pengajar')->where('id_pemesanan', $id)->exists(),
        ]]);
    }

    /** Unggah bukti pembayaran (jumlah selalu dihitung server dari total pemesanan). */
    public function bayar(Request $request, int $id): JsonResponse
    {
        $pm = $this->milik($request, $id);
        $d = $request->validate([
            'metode_pembayaran' => ['required', Rule::in(['transfer_bank', 'qris'])],
            'nama_bank_pengirim' => ['required', 'string', 'max:100'],
            'bukti' => array_merge(['required'], Berkas::DOKUMEN),
        ]);
        if ($pm->status_pemesanan !== 'menunggu_pembayaran') {
            return response()->json(['message' => 'Pemesanan ini tidak menunggu pembayaran.', 'kode' => 'STATUS_SALAH'], 409);
        }
        if (DB::table('pemesanan')->where('id_pemesanan', $id)->whereRaw('batas_waktu_pembayaran < now()')->exists()) {
            return response()->json(['message' => 'Batas waktu pembayaran sudah lewat.', 'kode' => 'KEDALUWARSA'], 409);
        }
        // Satu pembayaran "hidup" per pemesanan (ux_pembayaran_hidup) -> 409 bila sudah ada yang menunggu verifikasi.
        DB::table('pembayaran')->insert([
            'id_pemesanan' => $id, 'metode_pembayaran' => $d['metode_pembayaran'], 'nama_bank_pengirim' => $d['nama_bank_pengirim'] ?? null,
            'jumlah_pembayaran' => $pm->total_harga, 'bukti_pembayaran' => Berkas::simpan($request->file('bukti'), 'bukti-bayar'),
        ]);
        Notif::keAdmin('Pembayaran menunggu verifikasi', "Pemesanan {$pm->kode_pemesanan} mengunggah bukti bayar.", 'pembayaran', '/admin/pembayaran');
        return response()->json(['message' => 'Bukti pembayaran terkirim. Menunggu verifikasi admin.'], 201);
    }

    /** Perkiraan refund bila murid membatalkan hari ini. */
    public function estimasiRefund(Request $request, int $id): JsonResponse
    {
        $this->milik($request, $id);
        return response()->json(['data' => ['estimasi_refund' => (float) DB::selectOne('select fn_hitung_refund(?, ?) as v', [$id, 'murid'])->v]]);
    }

    /**
     * Belum ada pembayaran yang lunas atau menunggu: dibatalkan langsung tanpa refund.
     * Selain itu: diajukan ke admin beserta rekening tujuan refund.
     */
    public function batal(Request $request, int $id): JsonResponse
    {
        $pm = $this->milik($request, $id);
        $d = $request->validate([
            'alasan_pembatalan' => ['required', 'string'],
            'nama_bank_tujuan' => ['nullable', 'string', 'max:100'],
            'nomor_rekening_tujuan' => ['nullable', 'string', 'max:50'],
            'nama_pemilik_rekening' => ['nullable', 'string', 'max:150'],
        ]);
        if (! in_array($pm->status_pemesanan, ['menunggu_pembayaran', 'aktif'], true)) {
            return response()->json(['message' => 'Pemesanan ini tidak bisa dibatalkan.', 'kode' => 'STATUS_SALAH'], 409);
        }

        $adaBayar = DB::table('pembayaran')->where('id_pemesanan', $id)->whereIn('status_pembayaran', ['lunas', 'menunggu_verifikasi'])->exists();
        if ($pm->status_pemesanan === 'menunggu_pembayaran' && ! $adaBayar) {
            DB::table('pemesanan')->where('id_pemesanan', $id)->update(['status_pemesanan' => 'dibatalkan']);
            return response()->json(['message' => 'Pemesanan dibatalkan.']);
        }
        if ($pm->status_pemesanan === 'menunggu_pembayaran') {
            return response()->json(['message' => 'Pembayaran Anda sedang diverifikasi. Tunggu hasilnya sebelum membatalkan.', 'kode' => 'MENUNGGU_VERIFIKASI'], 409);
        }
        if (empty($d['nomor_rekening_tujuan']) || empty($d['nama_bank_tujuan']) || empty($d['nama_pemilik_rekening'])) {
            return response()->json(['message' => 'Isi rekening tujuan refund (bank, nomor, dan nama pemilik).', 'kode' => 'REKENING_WAJIB'], 422);
        }
        // Satu pembatalan hidup per pemesanan (ux_pembatalan_hidup) -> 409 bila sudah diajukan.
        DB::table('pembatalan_pemesanan')->insert($d + ['id_pemesanan' => $id, 'id_pengaju' => $request->user()->id_pengguna]);
        Notif::keAdmin('Pengajuan pembatalan', "Pemesanan {$pm->kode_pemesanan} diajukan batal.", 'pembatalan', '/admin/pembatalan');
        return response()->json(['message' => 'Pengajuan pembatalan terkirim ke admin.'], 201);
    }

    /** Murid berhalangan hadir di satu sesi. Admin menyetujui dan mengatur susulan. */
    public function izin(Request $request, int $id): JsonResponse
    {
        $this->milik($request, $id);
        $d = $request->validate([
            'id_jadwal' => ['required', 'integer'], 'alasan' => ['required', 'string', 'max:1000'],
            'bukti' => array_merge(['nullable'], Berkas::DOKUMEN),
        ]);
        // Kepemilikan pemesanan di batch sesi ini dijaga trigger (fn_reschedule_cek_pengaju).
        DB::table('pengajuan_reschedule')->insert([
            'id_jadwal' => $d['id_jadwal'], 'id_pemesanan' => $id, 'id_pengaju' => $request->user()->id_pengguna, 'jenis_pengaju' => 'murid',
            'alasan' => $d['alasan'], 'bukti_pendukung' => Berkas::simpan($request->file('bukti'), 'bukti-izin'),
        ]);
        Notif::keAdmin('Izin peserta', 'Seorang peserta mengajukan izin untuk satu sesi.', 'reschedule', '/admin/izin');
        return response()->json(['message' => 'Pengajuan izin terkirim ke admin.'], 201);
    }

    /** Satu ulasan per pemesanan; hanya setelah kelas selesai (dijaga trigger). */
    public function ulasan(Request $request, int $id): JsonResponse
    {
        $this->milik($request, $id);
        $d = $request->validate(['nilai_ulasan' => ['required', 'integer', 'between:1,5'], 'komentar' => ['nullable', 'string', 'max:2000']]);
        DB::table('ulasan_pengajar')->insert(['id_pemesanan' => $id] + $d);
        return response()->json(['message' => 'Terima kasih atas ulasan Anda.'], 201);
    }

    // ---------------------------------------------------------------

    private function dasar()
    {
        return DB::table('v_pemesanan_ringkas as v')
            ->join('pemesanan as pm', 'pm.id_pemesanan', '=', 'v.id_pemesanan')
            ->join('batch_kelas as b', 'b.id_batch', '=', 'v.id_batch')
            ->join('opsi_kelas as o', 'o.id_opsi', '=', 'b.id_opsi')
            ->join('kelas as k', 'k.id_kelas', '=', 'o.id_kelas')
            ->select('v.id_pemesanan', 'v.kode_pemesanan', 'v.status_pemesanan', 'v.jumlah_peserta', 'v.harga_satuan', 'v.total_harga',
                'v.total_dibayar', 'pm.batas_waktu_pembayaran', 'pm.tanggal_pemesanan', 'k.id_kelas', 'k.nama_kelas', 'k.slug',
                'b.id_batch', 'b.nama_batch', 'o.tipe_kelas');
    }

    private function ringkasan(int $id): object
    {
        return $this->dasar()->where('v.id_pemesanan', $id)->first();
    }

    private function milik(Request $request, int $id): object
    {
        $pm = $this->dasar()->where('v.id_pemesanan', $id)->where('v.id_pengguna', $request->user()->id_pengguna)->first();
        abort_if(! $pm, 404, 'Pemesanan tidak ditemukan.');
        return $pm;
    }
}
