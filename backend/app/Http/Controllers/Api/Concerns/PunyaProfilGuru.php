<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\ProfilPengajar;
use Illuminate\Http\Request;

trait PunyaProfilGuru
{
    /** Profil guru milik akun yang sedang masuk. Dengan $wajibAktif, profil harus berstatus 'aktif'. */
    protected function profilGuru(Request $request, bool $wajibAktif = true): ProfilPengajar
    {
        $profil = ProfilPengajar::where('id_pengguna', $request->user()->id_pengguna)->first();
        if (! $profil) {
            abort(403, 'Profil tutor tidak ditemukan.');
        }
        if ($wajibAktif && $profil->status_pengajar !== 'aktif') {
            abort(403, 'Profil tutor Anda belum aktif.');
        }
        return $profil;
    }
}
