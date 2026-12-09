<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Pembuat notifikasi. Jenis yang valid: jadwal, pembayaran, reschedule, pembatalan, refund, honor, umum. */
class Notif
{
    public static function kirim(?int $idPengguna, string $judul, string $pesan, string $jenis = 'umum', ?string $tautan = null): void
    {
        if (! $idPengguna) {
            return;
        }
        DB::table('notifikasi')->insert([
            'id_pengguna' => $idPengguna, 'judul' => $judul, 'pesan' => $pesan,
            'jenis_notifikasi' => $jenis, 'tautan' => $tautan,
        ]);
    }

    public static function keAdmin(string $judul, string $pesan, string $jenis = 'umum', ?string $tautan = null): void
    {
        DB::statement(
            "insert into notifikasi (id_pengguna, judul, pesan, jenis_notifikasi, tautan)
             select id_pengguna, ?::varchar, ?::text, ?::varchar, ?::varchar from pengguna
             where peran = 'admin' and status_akun = 'aktif' and dihapus_pada is null",
            [$judul, $pesan, $jenis, $tautan]
        );
    }
}
