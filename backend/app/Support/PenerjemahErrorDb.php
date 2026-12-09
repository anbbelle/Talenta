<?php

namespace App\Support;

/**
 * Menerjemahkan error PostgreSQL (SQLSTATE + teks pesan) menjadi respons API.
 * Murni PHP, tanpa ketergantungan Laravel, jadi mudah diuji.
 *
 * Kontrak dari 02_fungsi_view_trigger.sql:
 *   23514 + HINT 'KURSI_PENUH' -> kursi batch penuh
 *   P0001                      -> aturan bisnis (pesan Indonesia dari trigger/fungsi)
 */
class PenerjemahErrorDb
{
    /** Pesan ramah untuk constraint unik yang sering muncul. */
    private const PESAN_UNIK = [
        'ux_pengguna_email'                  => 'Email sudah terdaftar.',
        'kategori_kelas_nama_kategori_key'   => 'Nama kategori sudah ada.',
        'kelas_slug_key'                     => 'Slug kelas sudah dipakai.',
        'profil_pengajar_id_pengguna_key'    => 'Pengguna ini sudah punya profil tutor.',
        'keahlian_pengajar_id_pengajar_id_kategori_key' => 'Keahlian di kategori ini sudah diajukan.',
        'favorit_kelas_id_pengguna_id_kelas_key' => 'Kelas ini sudah ada di favorit.',
        'ux_pemesanan_aktif_murid_batch'     => 'Anda sudah punya pemesanan aktif di batch ini.',
        'ux_pembayaran_hidup'                => 'Pembayaran untuk pemesanan ini sudah ada.',
        'ux_pembayaran_nomor_transaksi'      => 'Nomor transaksi ini sudah dipakai.',
        'ux_pembatalan_hidup'                => 'Pembatalan untuk pemesanan ini sudah diajukan.',
    ];

    /** Pesan ramah untuk constraint exclusion (jadwal bentrok). */
    private const PESAN_EXCLUDE = [
        'ex_jadwal_guru_bentrok'          => 'Jadwal tutor bentrok dengan sesi lain.',
        'ex_ketersediaan_tumpang_tindih'  => 'Jam ketersediaan tumpang tindih dengan yang sudah ada.',
    ];

    /**
     * @return array{status:int,kode:string,pesan:string,constraint:?string}|null
     *         null = bukan error yang kita kenali (biarkan jadi 500).
     */
    public static function terjemahkan(string $sqlstate, string $infoPesan): ?array
    {
        $teks       = self::ambilPesan($infoPesan);
        $hint       = self::ambilBagian($infoPesan, 'HINT');
        $constraint = preg_match('/constraint "([^"]+)"/', $infoPesan, $m) ? $m[1] : null;

        $hasil = static fn (int $status, string $kode, string $pesan) =>
            ['status' => $status, 'kode' => $kode, 'pesan' => $pesan, 'constraint' => $constraint];

        switch (true) {
            case $sqlstate === '23514' && $hint === 'KURSI_PENUH':
                return $hasil(409, 'KURSI_PENUH', 'Kursi batch ini sudah penuh.');

            case $sqlstate === 'P0001':
                return $hasil(422, 'ATURAN_BISNIS', $teks);

            case $sqlstate === '23514':
                return $hasil(422, 'DATA_TIDAK_VALID', 'Ada isian yang tidak memenuhi aturan data.');

            case $sqlstate === '23505':
                return $hasil(409, 'DATA_SUDAH_ADA', self::PESAN_UNIK[$constraint] ?? 'Data yang sama sudah ada.');

            case $sqlstate === '23503':
                $hapus = str_contains($infoPesan, 'update or delete on table');
                return $hasil(409, $hapus ? 'MASIH_DIPAKAI' : 'DATA_RUJUKAN_TIDAK_ADA',
                    $hapus ? 'Data tidak bisa dihapus karena masih dipakai data lain.'
                           : 'Data yang dirujuk tidak ditemukan.');

            case $sqlstate === '23P01':
                return $hasil(409, 'BENTROK', self::PESAN_EXCLUDE[$constraint] ?? 'Data bertabrakan dengan data lain yang sudah ada.');

            case $sqlstate === '23502':
                return $hasil(422, 'DATA_TIDAK_LENGKAP', 'Ada isian wajib yang masih kosong.');

            case str_starts_with($sqlstate, '22'):
                return $hasil(422, 'FORMAT_TIDAK_VALID', 'Format salah satu isian tidak valid.');
        }
        return null;
    }

    /** Baris pertama setelah "ERROR:" (tanpa DETAIL/HINT/CONTEXT). */
    private static function ambilPesan(string $info): string
    {
        $baris = preg_split('/\R/', trim($info));
        return trim(preg_replace('/^ERROR:\s*/', '', $baris[0] ?? ''));
    }

    private static function ambilBagian(string $info, string $nama): ?string
    {
        return preg_match('/^' . $nama . ':\s*(.+)$/m', $info, $m) ? trim($m[1]) : null;
    }
}
