<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiwayatAktivitasAdmin extends Model
{

    protected $table = 'riwayat_aktivitas_admin';
    protected $primaryKey = 'id_aktivitas';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_aktivitas'];

    protected $casts = [
        'tanggal_aktivitas' => 'datetime',
    ];

    // --- Relasi (dibuat dari foreign key) ---

    public function admin()
    {
        return $this->belongsTo(Pengguna::class, 'id_admin', 'id_pengguna');
    }
}
