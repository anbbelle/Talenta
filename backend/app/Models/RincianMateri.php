<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RincianMateri extends Model
{

    protected $table = 'rincian_materi';
    protected $primaryKey = 'id_materi';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_materi'];

    protected $casts = [
        'tanggal_diperbarui' => 'datetime',
    ];

    // --- Relasi (dibuat dari foreign key) ---

    public function jadwalKelas()
    {
        return $this->hasMany(JadwalKelas::class, 'id_materi', 'id_materi');
    }

    public function kelas()
    {
        return $this->belongsTo(Kelas::class, 'id_kelas', 'id_kelas');
    }
}
