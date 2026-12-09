<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class PembatalanController extends Controller
{
    // Mengirim notifikasi
    private function kirimNotifikasi(
        int $idPengguna,
        string $judul,
        string $pesan,
        string $jenis,
        ?string $tautan = null
    ): void {
        DB::table('notifikasi')->insert([
            'id_pengguna' => $idPengguna,
            'judul' => $judul,
            'pesan' => $pesan,
            'jenis_notifikasi' => $jenis,
            'tautan' => $tautan,
            'status_dibaca' => false,
            'tanggal_dibuat' => now(),
        ]);
    }

    // Mengambil nilai pengaturan
    private function ambilPengaturan(string $kunci, float $default = 0): float
    {
        $nilai = DB::table('pengaturan')
            ->where('kunci', $kunci)
            ->value('nilai');

        return $nilai !== null ? (float) $nilai : $default;
    }

    // Menghitung jumlah refund
    private function hitungRefund(int $idBatch, float $jumlahPembayaran): array
    {
        $tanggalMulai = DB::table('jadwal_kelas')
            ->where('id_batch', $idBatch)
            ->min('tanggal_kelas');

        $persenPenuh = 100;
        $persenSebagian = $this->ambilPengaturan('refund_sebagian_persen', 50);
        $persenBerjalan = $this->ambilPengaturan('refund_berjalan_persen', 0);

        $batasPenuh = $this->ambilPengaturan('refund_penuh_min_hari', 7);
        $batasSebagian = $this->ambilPengaturan('refund_sebagian_min_hari', 3);

        if (!$tanggalMulai) {
            $persen = $persenBerjalan;
            $hariTersisa = 0;
        } else {
            $hariTersisa = now()->startOfDay()
                ->diffInDays(
                    \Carbon\Carbon::parse($tanggalMulai)->startOfDay(),
                    false
                );

            if ($hariTersisa >= $batasPenuh) {
                $persen = $persenPenuh;
            } elseif ($hariTersisa >= $batasSebagian) {
                $persen = $persenSebagian;
            } else {
                $persen = $persenBerjalan;
            }
        }

        $jumlahRefund = round(
            $jumlahPembayaran * $persen / 100,
            2
        );

        return [
            'jumlah_refund' => $jumlahRefund,
            'persentase_refund' => $persen,
            'hari_sebelum_kelas' => $hariTersisa,
        ];
    }

    // Melihat riwayat pembatalan milik murid
    public function indexMurid(Request $request): JsonResponse
    {
        $pengguna = $request->user();

        $data = DB::table('pembatalan_pemesanan as pp')
            ->join('pemesanan as p', 'pp.id_pemesanan', '=', 'p.id_pemesanan')
            ->leftJoin('pengembalian_dana as r', 'pp.id_pembatalan', '=', 'r.id_pembatalan')
            ->where('p.id_pengguna', $pengguna->id_pengguna)
            ->select(
                'pp.*',
                'p.kode_pemesanan',
                'p.harga_satuan',
                'p.status_pemesanan',
                'r.id_refund',
                'r.jumlah_refund',
                'r.status_refund',
                'r.bukti_pengembalian',
                'r.tanggal_pengembalian'
            )
            ->orderByDesc('pp.tanggal_pengajuan')
            ->paginate(10);

        return response()->json([
            'message' => 'Riwayat pembatalan berhasil diambil.',
            'data' => $data,
        ]);
    }

    // Murid mengajukan pembatalan pesanan
    public function store(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'alasan_pembatalan' => ['required', 'string'],
            'nama_bank_tujuan' => ['nullable', 'string', 'max:100'],
            'nomor_rekening_tujuan' => ['nullable', 'string', 'max:100'],
            'nama_pemilik_rekening' => ['nullable', 'string', 'max:150'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Data pengajuan tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $pengguna = $request->user();

        $pemesanan = DB::table('pemesanan')
            ->where('id_pemesanan', $id)
            ->where('id_pengguna', $pengguna->id_pengguna)
            ->first();

        if (!$pemesanan) {
            return response()->json([
                'message' => 'Pesanan tidak ditemukan.',
            ], 404);
        }

        if ($pemesanan->status_pemesanan !== 'aktif') {
            return response()->json([
                'message' => 'Hanya pesanan aktif yang dapat dibatalkan.',
            ], 422);
        }

        $pembayaran = DB::table('pembayaran')
            ->where('id_pemesanan', $id)
            ->where('status_pembayaran', 'lunas')
            ->first();

        if (!$pembayaran) {
            return response()->json([
                'message' => 'Pesanan belum memiliki pembayaran yang lunas.',
            ], 422);
        }

        $sudahMengajukan = DB::table('pembatalan_pemesanan')
            ->where('id_pemesanan', $id)
            ->exists();

        if ($sudahMengajukan) {
            return response()->json([
                'message' => 'Pesanan ini sudah memiliki pengajuan pembatalan.',
            ], 422);
        }

        try {
            $hasil = DB::transaction(function () use (
                $request,
                $pengguna,
                $pemesanan,
                $pembayaran
            ) {
                $idPembatalan = DB::table('pembatalan_pemesanan')
                    ->insertGetId([
                        'id_pemesanan' => $pemesanan->id_pemesanan,
                        'id_pengaju' => $pengguna->id_pengguna,
                        'nama_bank_tujuan' => $request->nama_bank_tujuan,
                        'nomor_rekening_tujuan' => $request->nomor_rekening_tujuan,
                        'nama_pemilik_rekening' => $request->nama_pemilik_rekening,
                        'alasan_pembatalan' => $request->alasan_pembatalan,
                        'status_pembatalan' => 'menunggu',
                        'tanggal_pengajuan' => now(),
                    ], 'id_pembatalan');

                $admins = DB::table('pengguna')
                    ->where('peran', 'admin')
                    ->pluck('id_pengguna');

                foreach ($admins as $idAdmin) {
                    $this->kirimNotifikasi(
                        $idAdmin,
                        'Pengajuan Pembatalan Baru',
                        'Peserta mengajukan pembatalan pesanan ' . $pemesanan->kode_pemesanan . '.',
                        'pembatalan'
                    );
                }

                return DB::table('pembatalan_pemesanan')
                    ->where('id_pembatalan', $idPembatalan)
                    ->first();
            });

            return response()->json([
                'message' => 'Pengajuan pembatalan berhasil dikirim dan menunggu peninjauan admin.',
                'data' => $hasil,
            ], 201);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Gagal mengajukan pembatalan.',
            ], 500);
        }
    }

    // Admin melihat seluruh pengajuan pembatalan
    public function indexAdmin(): JsonResponse
    {
        $data = DB::table('pembatalan_pemesanan as pp')
            ->join('pemesanan as p', 'pp.id_pemesanan', '=', 'p.id_pemesanan')
            ->join('pengguna as u', 'p.id_pengguna', '=', 'u.id_pengguna')
            ->leftJoin('pengembalian_dana as r', 'pp.id_pembatalan', '=', 'r.id_pembatalan')
            ->select(
                'pp.*',
                'p.kode_pemesanan',
                'p.harga_satuan',
                'p.status_pemesanan',
                'u.nama_lengkap',
                'u.email',
                'r.id_refund',
                'r.jumlah_refund',
                'r.status_refund',
                'r.bukti_pengembalian'
            )
            ->orderByDesc('pp.tanggal_pengajuan')
            ->paginate(15);

        return response()->json([
            'message' => 'Daftar pengajuan pembatalan berhasil diambil.',
            'data' => $data,
        ]);
    }

    // Admin menyetujui atau menolak pembatalan
    public function review(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'status_pembatalan' => ['required', 'in:disetujui,ditolak'],
            'catatan_admin' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Data peninjauan tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $admin = $request->user();

        try {
            $hasil = DB::transaction(function () use ($request, $id, $admin) {
                $pembatalan = DB::table('pembatalan_pemesanan')
                    ->where('id_pembatalan', $id)
                    ->lockForUpdate()
                    ->first();

                if (!$pembatalan) {
                    return null;
                }

                if ($pembatalan->status_pembatalan !== 'menunggu') {
                    throw new \RuntimeException('Pengajuan pembatalan sudah ditinjau.');
                }

                $pemesanan = DB::table('pemesanan')
                    ->where('id_pemesanan', $pembatalan->id_pemesanan)
                    ->first();

                DB::table('pembatalan_pemesanan')
                    ->where('id_pembatalan', $id)
                    ->update([
                        'id_admin_peninjau' => $admin->id_pengguna,
                        'status_pembatalan' => $request->status_pembatalan,
                        'catatan_admin' => $request->catatan_admin,
                        'tanggal_peninjauan' => now(),
                    ]);

                if ($request->status_pembatalan === 'disetujui') {
                    $pembayaran = DB::table('pembayaran')
                        ->where('id_pemesanan', $pemesanan->id_pemesanan)
                        ->where('status_pembayaran', 'lunas')
                        ->first();

                    if (!$pembayaran) {
                        throw new \RuntimeException('Pembayaran lunas tidak ditemukan.');
                    }

                    $refund = $this->hitungRefund(
                        $pemesanan->id_batch,
                        (float) $pembayaran->jumlah_pembayaran
                    );

                    DB::table('pemesanan')
                        ->where('id_pemesanan', $pemesanan->id_pemesanan)
                        ->update([
                            'status_pemesanan' => 'dibatalkan',
                        ]);

                    DB::table('pengembalian_dana')->insert([
                        'id_pembatalan' => $id,
                        'jumlah_refund' => $refund['jumlah_refund'],
                        'sumber' => 'murid',
                        'status_refund' => $refund['jumlah_refund'] > 0
                            ? 'menunggu'
                            : 'selesai',
                        'tanggal_pengembalian' => $refund['jumlah_refund'] > 0
                            ? null
                            : now(),
                    ]);

                    $pesan = 'Pembatalan pesanan ' . $pemesanan->kode_pemesanan .
                        ' disetujui. Jumlah refund: Rp ' .
                        number_format($refund['jumlah_refund'], 0, ',', '.') . '.';

                    $this->kirimNotifikasi(
                        $pembatalan->id_pengaju,
                        'Pembatalan Disetujui',
                        $pesan,
                        'pembatalan'
                    );

                    $this->kirimNotifikasi(
                        $pembatalan->id_pengaju,
                        'Informasi Refund',
                        'Refund sebesar Rp ' .
                            number_format($refund['jumlah_refund'], 0, ',', '.') .
                            ' telah dibuat dan menunggu proses admin.',
                        'refund'
                    );

                    return [
                        'pembatalan' => DB::table('pembatalan_pemesanan')
                            ->where('id_pembatalan', $id)->first(),
                        'refund' => $refund,
                    ];
                }

                $this->kirimNotifikasi(
                    $pembatalan->id_pengaju,
                    'Pembatalan Ditolak',
                    'Pengajuan pembatalan pesanan ' . $pemesanan->kode_pemesanan .
                        ' ditolak oleh admin.',
                    'pembatalan'
                );

                return [
                    'pembatalan' => DB::table('pembatalan_pemesanan')
                        ->where('id_pembatalan', $id)->first(),
                ];
            });

            if (!$hasil) {
                return response()->json([
                    'message' => 'Pengajuan pembatalan tidak ditemukan.',
                ], 404);
            }

            return response()->json([
                'message' => 'Peninjauan pembatalan berhasil dilakukan.',
                'data' => $hasil,
            ]);

        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Gagal memproses peninjauan pembatalan.',
            ], 500);
        }
    }

    // Admin memproses refund
    public function prosesRefund(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'status_refund' => ['required', 'in:diproses,selesai,ditolak'],
            'bukti_pengembalian' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Data refund tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $admin = $request->user();
        $pathBukti = null;

        if ($request->hasFile('bukti_pengembalian')) {
            $pathBukti = $request->file('bukti_pengembalian')
                ->store('bukti-pengembalian', 'public');
        }

        try {
            $hasil = DB::transaction(function () use (
                $request,
                $id,
                $admin,
                $pathBukti
            ) {
                $refund = DB::table('pengembalian_dana')
                    ->where('id_refund', $id)
                    ->lockForUpdate()
                    ->first();

                if (!$refund) {
                    return null;
                }

                if (in_array($refund->status_refund, ['selesai', 'ditolak'])) {
                    throw new \RuntimeException('Refund sudah berada dalam status final.');
                }

                if ($request->status_refund === 'selesai' && $refund->jumlah_refund > 0 && !$pathBukti && !$refund->bukti_pengembalian) {
                    throw new \RuntimeException('Bukti pengembalian wajib diunggah sebelum refund diselesaikan.');
                }

                $update = [
                    'id_admin_pemroses' => $admin->id_pengguna,
                    'status_refund' => $request->status_refund,
                ];

                if ($pathBukti) {
                    $update['bukti_pengembalian'] = $pathBukti;
                }

                if ($request->status_refund === 'selesai') {
                    $update['tanggal_pengembalian'] = now();
                }

                DB::table('pengembalian_dana')
                    ->where('id_refund', $id)
                    ->update($update);

                $dataRefund = DB::table('pengembalian_dana')
                    ->where('id_refund', $id)
                    ->first();

                $pembatalan = DB::table('pembatalan_pemesanan')
                    ->where('id_pembatalan', $refund->id_pembatalan)
                    ->first();

                if ($pembatalan && $pembatalan->id_pengaju) {
                    $judul = match ($request->status_refund) {
                        'diproses' => 'Refund Sedang Diproses',
                        'selesai' => 'Refund Berhasil',
                        'ditolak' => 'Refund Ditolak',
                    };

                    $pesan = match ($request->status_refund) {
                        'diproses' => 'Refund pesanan Anda sedang diproses oleh admin.',
                        'selesai' => 'Refund pesanan Anda telah selesai diproses.',
                        'ditolak' => 'Refund pesanan Anda ditolak oleh admin.',
                    };

                    $this->kirimNotifikasi(
                        $pembatalan->id_pengaju,
                        $judul,
                        $pesan,
                        'refund'
                    );
                }

                return $dataRefund;
            });

            if (!$hasil) {
                if ($pathBukti) {
                    Storage::disk('public')->delete($pathBukti);
                }

                return response()->json([
                    'message' => 'Data refund tidak ditemukan.',
                ], 404);
            }

            return response()->json([
                'message' => 'Proses refund berhasil diperbarui.',
                'data' => $hasil,
                'url_bukti_pengembalian' => $hasil->bukti_pengembalian
                    ? Storage::disk('public')->url($hasil->bukti_pengembalian)
                    : null,
            ]);

        } catch (\RuntimeException $e) {
            if ($pathBukti) {
                Storage::disk('public')->delete($pathBukti);
            }

            return response()->json([
                'message' => $e->getMessage(),
            ], 422);

        } catch (\Throwable $e) {
            if ($pathBukti) {
                Storage::disk('public')->delete($pathBukti);
            }

            report($e);

            return response()->json([
                'message' => 'Gagal memproses refund.',
            ], 500);
        }
    }
}