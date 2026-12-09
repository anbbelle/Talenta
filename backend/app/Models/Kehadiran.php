<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Kehadiran extends Model
{

    protected $table = 'kehadiran';
    protected $primaryKey = 'id_kehadiran';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_kehadiran'];

    protected $casts = [
        'waktu_pencatatan' => 'datetime',
    ];

    // --- Relasi (dibuat dari foreign key) ---

    public function jadwal()
    {
        return $this->belongsTo(JadwalKelas::class, 'id_jadwal', 'id_jadwal');
    }

    public function peserta()
    {
        return $this->belongsTo(PesertaKelas::class, 'id_peserta', 'id_peserta');
    }
}
