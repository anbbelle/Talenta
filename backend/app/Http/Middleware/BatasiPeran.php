<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pakai setelah auth:sanctum, contoh: BatasiPeran::class.':admin'
 * atau BatasiPeran::class.':admin,pengajar'
 */
class BatasiPeran
{
    public function handle(Request $request, Closure $next, string ...$peran): Response
    {
        $pengguna = $request->user();

        if (! $pengguna) {
            return response()->json(['message' => 'Silakan masuk terlebih dahulu.', 'kode' => 'BELUM_MASUK'], 401);
        }
        if ($pengguna->status_akun !== 'aktif') {
            return response()->json(['message' => 'Akun Anda tidak aktif.', 'kode' => 'AKUN_TIDAK_AKTIF'], 403);
        }
        if (! in_array($pengguna->peran, $peran, true)) {
            return response()->json(['message' => 'Anda tidak berhak mengakses ini.', 'kode' => 'DILARANG'], 403);
        }
        return $next($request);
    }
}
