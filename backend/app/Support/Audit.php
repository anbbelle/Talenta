<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Mencatat aksi admin ke riwayat_aktivitas_admin. */
class Audit
{
    public static function catat(int $idAdmin, string $aktivitas, ?string $deskripsi = null, ?string $tabel = null, ?int $idData = null): void
    {
        DB::table('riwayat_aktivitas_admin')->insert([
            'id_admin' => $idAdmin, 'aktivitas' => $aktivitas, 'deskripsi' => $deskripsi,
            'nama_tabel_terkait' => $tabel, 'id_data_terkait' => $idData, 'alamat_ip' => request()->ip(),
        ]);
    }
}
