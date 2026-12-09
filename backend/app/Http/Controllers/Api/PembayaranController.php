<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pemesanan;
use App\Models\Pembayaran;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PembayaranController extends Controller
{
    // Mengirim bukti pembayaran
    public function store(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'metode_pembayaran' => [
                'required',
                'in:transfer_bank,qris',
            ],
            'nama_bank_pengirim' => [
                'nullable',
                'string',
                'max:100',
            ],
            'bukti_pembayaran' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:5120',
            ],
        ]);

        $pengguna = $request->user();

        $pemesanan = Pemesanan::where('id_pemesanan', $id)
            ->where('id_pengguna', $pengguna->id_pengguna)
            ->first();

        if (!$pemesanan) {
            return response()->json([
                'message' => 'Pemesanan tidak ditemukan.',
            ], 404);
        }

        if ($pemesanan->status_pemesanan !== 'menunggu_pembayaran') {
            return response()->json([
                'message' => 'Pemesanan tidak dapat dibayar.',
            ], 422);
        }

        if (now()->greaterThan($pemesanan->batas_waktu_pembayaran)) {
            return response()->json([
                'message' => 'Batas waktu pembayaran telah berakhir.',
            ], 422);
        }

        $pembayaranLama = Pembayaran::where(
            'id_pemesanan',
            $pemesanan->id_pemesanan
        )->first();

        if ($pembayaranLama && $pembayaranLama->status_pembayaran === 'lunas') {
            return response()->json([
                'message' => 'Pemesanan ini sudah lunas.',
            ], 422);
        }

        if ($pembayaranLama && $pembayaranLama->status_pembayaran === 'menunggu_verifikasi') {
            return response()->json([
                'message' => 'Bukti pembayaran sedang menunggu verifikasi.',
            ], 422);
        }

        $pathBukti = $request->file('bukti_pembayaran')
            ->store('bukti-pembayaran', 'public');

        try {
            $pembayaran = DB::transaction(function () use (
                $pemesanan,
                $data,
                $pathBukti,
                $pembayaranLama
            ) {
                // Membuat atau memperbarui pembayaran
                if ($pembayaranLama) {
                    $pembayaranLama->update([
                        'metode_pembayaran' => $data['metode_pembayaran'],
                        'nama_bank_pengirim' => $data['nama_bank_pengirim'] ?? null,
                        'jumlah_pembayaran' => $pemesanan->harga_satuan,
                        'bukti_pembayaran' => $pathBukti,
                        'status_pembayaran' => 'menunggu_verifikasi',
                        'id_admin_verifikator' => null,
                        'catatan_verifikasi' => null,
                        'tanggal_verifikasi' => null,
                    ]);

                    $pembayaran = $pembayaranLama->fresh();
                } else {
                    $pembayaran = Pembayaran::create([
                        'id_pemesanan' => $pemesanan->id_pemesanan,
                        'metode_pembayaran' => $data['metode_pembayaran'],
                        'nama_bank_pengirim' => $data['nama_bank_pengirim'] ?? null,
                        'jumlah_pembayaran' => $pemesanan->harga_satuan,
                        'bukti_pembayaran' => $pathBukti,
                        'status_pembayaran' => 'menunggu_verifikasi',
                    ]);
                }

                // Mengambil seluruh admin
                $daftarAdmin = DB::table('pengguna')
                    ->where('peran', 'admin')
                    ->pluck('id_pengguna');

                // Membuat notifikasi untuk admin
                if ($daftarAdmin->isNotEmpty()) {
                    $notifikasi = [];

                    foreach ($daftarAdmin as $idAdmin) {
                        $notifikasi[] = [
                            'id_pengguna' => $idAdmin,
                            'judul' => 'Pembayaran Baru',
                            'pesan' => 'Ada bukti pembayaran baru yang perlu diverifikasi untuk pemesanan '
                                . $pemesanan->kode_pemesanan . '.',
                            'jenis_notifikasi' => 'pembayaran',
                            'tautan' => null,
                            'status_dibaca' => false,
                            'tanggal_dibuat' => now(),
                        ];
                    }

                    DB::table('notifikasi')->insert($notifikasi);
                }

                return $pembayaran;
            });

            return response()->json([
                'message' => 'Bukti pembayaran berhasil dikirim dan menunggu verifikasi admin.',
                'data' => $pembayaran,
                'url_bukti_pembayaran' => Storage::disk('public')->url($pathBukti),
            ], 201);

        } catch (\Throwable $e) {
            Storage::disk('public')->delete($pathBukti);

            report($e);

            return response()->json([
                'message' => 'Gagal mengirim bukti pembayaran.',
            ], 500);
        }
    }
}