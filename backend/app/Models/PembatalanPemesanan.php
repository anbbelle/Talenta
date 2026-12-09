<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Carbon;

class PembatalanController extends Controller
{
    // Menampilkan riwayat pembatalan milik murid
    public function index(Request $request): JsonResponse
    {
        $pengguna = $request->user();

        $pembatalan = DB::table('pembatalan_pemesanan as p')
            ->join('pemesanan as pm', 'p.id_pemesanan', '=', 'pm.id_pemesanan')
            ->leftJoin('pengembalian_dana as r', 'p.id_pembatalan', '=', 'r.id_pembatalan')
            ->where('p.id_pengaju', $pengguna->id_pengguna)
            ->select(
                'p.*',
                'pm.kode_pemesanan',
                'pm.harga_satuan',
                'pm.status_pemesanan',
                'r.id_refund',
                'r.jumlah_refund',
                'r.status_refund',
                'r.bukti_pengembalian',
                'r.tanggal_pengembalian'
            )
            ->orderByDesc('p.tanggal_pengajuan')
            ->paginate(10);

        return response()->json($pembatalan);
    }

    // Mengajukan pembatalan pemesanan
    public function store(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'alasan_pembatalan' => [
                'required',
                'string',
                'min:5',
            ],
            'nama_bank_tujuan' => [
                'nullable',
                'string',
                'max:100',
            ],
            'nomor_rekening_tujuan' => [
                'nullable',
                'string',
                'max:50',
            ],
            'nama_pemilik_rekening' => [
                'nullable',
                'string',
                'max:150',
            ],
        ]);

        $pengguna = $request->user();

        $pemesanan = DB::table('pemesanan')
            ->where('id_pemesanan', $id)
            ->where('id_pengguna', $pengguna->id_pengguna)
            ->first();

        if (!$pemesanan) {
            return response()->json([
                'message' => 'Pemesanan tidak ditemukan.',
            ], 404);
        }

        if (!in_array($pemesanan->status_pemesanan, [
            'menunggu_pembayaran',
            'aktif',
        ])) {
            return response()->json([
                'message' => 'Pemesanan tidak dapat dibatalkan.',
            ], 422);
        }

        $pembayaran = DB::table('pembayaran')
            ->where('id_pemesanan', $id)
            ->first();

        if ($pembayaran && $pembayaran->status_pembayaran === 'menunggu_verifikasi') {
            return response()->json([
                'message' => 'Pembayaran masih menunggu verifikasi. Pengajuan pembatalan belum dapat dilakukan.',
            ], 422);
        }

        $pengajuanAktif = DB::table('pembatalan_pemesanan')
            ->where('id_pemesanan', $id)
            ->whereIn('status_pembatalan', ['menunggu', 'disetujui'])
            ->exists();

        if ($pengajuanAktif) {
            return response()->json([
                'message' => 'Pemesanan ini sudah memiliki pengajuan pembatalan.',
            ], 422);
        }

        $idPembatalan = DB::table('pembatalan_pemesanan')->insertGetId([
            'id_pemesanan' => $id,
            'id_pengaju' => $pengguna->id_pengguna,
            'nama_bank_tujuan' => $data['nama_bank_tujuan'] ?? null,
            'nomor_rekening_tujuan' => $data['nomor_rekening_tujuan'] ?? null,
            'nama_pemilik_rekening' => $data['nama_pemilik_rekening'] ?? null,
            'alasan_pembatalan' => $data['alasan_pembatalan'],
            'status_pembatalan' => 'menunggu',
            'tanggal_pengajuan' => now(),
        ], 'id_pembatalan');

        return response()->json([
            'message' => 'Pengajuan pembatalan berhasil dikirim dan menunggu pemeriksaan admin.',
            'data' => DB::table('pembatalan_pemesanan')
                ->where('id_pembatalan', $idPembatalan)
                ->first(),
        ], 201);
    }

    // Menampilkan semua pengajuan pembatalan untuk admin
    public function adminIndex(): JsonResponse
    {
        $pembatalan = DB::table('pembatalan_pemesanan as p')
            ->join('pemesanan as pm', 'p.id_pemesanan', '=', 'pm.id_pemesanan')
            ->join('pengguna as u', 'p.id_pengaju', '=', 'u.id_pengguna')
            ->leftJoin('pengembalian_dana as r', 'p.id_pembatalan', '=', 'r.id_pembatalan')
            ->select(
                'p.*',
                'pm.kode_pemesanan',
                'pm.harga_satuan',
                'pm.status_pemesanan',
                'u.nama_lengkap',
                'u.email',
                'r.id_refund',
                'r.jumlah_refund',
                'r.status_refund'
            )
            ->orderByDesc('p.tanggal_pengajuan')
            ->paginate(10);

        return response()->json($pembatalan);
    }

    // Menyetujui atau menolak pengajuan pembatalan oleh admin
    public function review(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'status_pembatalan' => [
                'required',
                'in:disetujui,ditolak',
            ],
            'catatan_admin' => [
                'nullable',
                'string',
            ],
        ]);

        $admin = $request->user();

        try {
            $hasil = DB::transaction(function () use ($id, $data, $admin) {

                $pembatalan = DB::table('pembatalan_pemesanan')
                    ->where('id_pembatalan', $id)
                    ->lockForUpdate()
                    ->first();

                if (!$pembatalan) {
                    return [
                        'error' => 'Pengajuan pembatalan tidak ditemukan.',
                        'status' => 404,
                    ];
                }

                if ($pembatalan->status_pembatalan !== 'menunggu') {
                    return [
                        'error' => 'Pengajuan pembatalan sudah diperiksa.',
                        'status' => 422,
                    ];
                }

                DB::table('pembatalan_pemesanan')
                    ->where('id_pembatalan', $id)
                    ->update([
                        'id_admin_peninjau' => $admin->id_pengguna,
                        'status_pembatalan' => $data['status_pembatalan'],
                        'catatan_admin' => $data['catatan_admin'] ?? null,
                        'tanggal_peninjauan' => now(),
                    ]);

                if ($data['status_pembatalan'] === 'ditolak') {
                    return [
                        'message' => 'Pengajuan pembatalan berhasil ditolak.',
                    ];
                }

                $pemesanan = DB::table('pemesanan')
                    ->where('id_pemesanan', $pembatalan->id_pemesanan)
                    ->lockForUpdate()
                    ->first();

                if (!$pemesanan || !in_array($pemesanan->status_pemesanan, [
                    'menunggu_pembayaran',
                    'aktif',
                ])) {
                    throw new \RuntimeException(
                        'Status pemesanan sudah berubah dan tidak dapat dibatalkan.'
                    );
                }

                $tanggalMulai = DB::table('jadwal_kelas as j')
                    ->join('batch_kelas as b', 'j.id_batch', '=', 'b.id_batch')
                    ->where('b.id_batch', $pemesanan->id_batch)
                    ->min('j.tanggal_kelas');

                if (!$tanggalMulai) {
                    throw new \RuntimeException(
                        'Jadwal kelas belum tersedia sehingga refund tidak dapat dihitung.'
                    );
                }

                $pengaturan = DB::table('pengaturan')
                    ->whereIn('kunci', [
                        'refund_penuh_min_hari',
                        'refund_sebagian_min_hari',
                        'refund_sebagian_persen',
                        'refund_berjalan_persen',
                    ])
                    ->pluck('nilai', 'kunci');

                $hariMenujuKelas = (int) now()
                    ->startOfDay()
                    ->diffInDays(
                        Carbon::parse($tanggalMulai)->startOfDay(),
                        false
                    );

                if ($hariMenujuKelas >= (int) $pengaturan['refund_penuh_min_hari']) {
                    $persentaseRefund = 100;
                } elseif ($hariMenujuKelas >= (int) $pengaturan['refund_sebagian_min_hari']) {
                    $persentaseRefund = (float) $pengaturan['refund_sebagian_persen'];
                } else {
                    $persentaseRefund = (float) $pengaturan['refund_berjalan_persen'];
                }

                $pembayaran = DB::table('pembayaran')
                    ->where('id_pemesanan', $pemesanan->id_pemesanan)
                    ->first();

                if (!$pembayaran || $pembayaran->status_pembayaran !== 'lunas') {
                    $persentaseRefund = 0;
                }

                $jumlahRefund = round(
                    (float) $pemesanan->harga_satuan * $persentaseRefund / 100,
                    2
                );

                DB::table('pemesanan')
                    ->where('id_pemesanan', $pemesanan->id_pemesanan)
                    ->update([
                        'status_pemesanan' => 'dibatalkan',
                    ]);

                DB::table('pengembalian_dana')->insert([
                    'id_pembatalan' => $id,
                    'jumlah_refund' => $jumlahRefund,
                    'sumber' => 'murid',
                    'status_refund' => $jumlahRefund > 0 ? 'menunggu' : 'ditolak',
                ]);

                return [
                    'message' => 'Pengajuan pembatalan berhasil disetujui.',
                    'jumlah_refund' => $jumlahRefund,
                    'persentase_refund' => $persentaseRefund,
                ];
            });

            if (isset($hasil['error'])) {
                return response()->json([
                    'message' => $hasil['error'],
                ], $hasil['status']);
            }

            return response()->json($hasil);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Gagal memproses pengajuan pembatalan.',
                'detail' => $e->getMessage(),
            ], 422);
        }
    }

    // Memproses pengembalian dana oleh admin
    public function prosesRefund(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'status_refund' => [
                'required',
                'in:diproses,selesai,ditolak',
            ],
            'bukti_pengembalian' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:5120',
            ],
        ]);

        $admin = $request->user();

        $refund = DB::table('pengembalian_dana')
            ->where('id_refund', $id)
            ->first();

        if (!$refund) {
            return response()->json([
                'message' => 'Data pengembalian dana tidak ditemukan.',
            ], 404);
        }

        if ($refund->status_refund === 'selesai' || $refund->status_refund === 'ditolak') {
            return response()->json([
                'message' => 'Refund sudah berstatus final dan tidak dapat diubah.',
            ], 422);
        }

        if ($refund->jumlah_refund <= 0) {
            return response()->json([
                'message' => 'Tidak ada dana yang perlu dikembalikan.',
            ], 422);
        }

        $pathBukti = null;

        if ($request->hasFile('bukti_pengembalian')) {
            $pathBukti = $request->file('bukti_pengembalian')
                ->store('bukti-pengembalian', 'public');
        }

        try {
            DB::transaction(function () use (
                $id,
                $data,
                $admin,
                $pathBukti
            ) {
                $update = [
                    'id_admin_pemroses' => $admin->id_pengguna,
                    'status_refund' => $data['status_refund'],
                ];

                if ($pathBukti) {
                    $update['bukti_pengembalian'] = $pathBukti;
                }

                if ($data['status_refund'] === 'selesai') {
                    $update['tanggal_pengembalian'] = now();
                }

                DB::table('pengembalian_dana')
                    ->where('id_refund', $id)
                    ->update($update);
            });

            return response()->json([
                'message' => 'Status pengembalian dana berhasil diperbarui.',
                'data' => DB::table('pengembalian_dana')
                    ->where('id_refund', $id)
                    ->first(),
            ]);

        } catch (\Throwable $e) {
            if ($pathBukti) {
                Storage::disk('public')->delete($pathBukti);
            }

            report($e);

            return response()->json([
                'message' => 'Gagal memperbarui status pengembalian dana.',
            ], 422);
        }
    }
}