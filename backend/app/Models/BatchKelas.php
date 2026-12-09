<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BatchKelas extends Model
{

    protected $table = 'batch_kelas';
    protected $primaryKey = 'id_batch';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_batch'];

    protected $casts = [
        'batas_pendaftaran' => 'date:Y-m-d',
    ];

    // --- Relasi (dibuat dari foreign key) ---

    public function jadwalKelas()
    {
        return $this->hasMany(JadwalKelas::class, 'id_batch', 'id_batch');
    }

    public function opsi()
    {
        return $this->belongsTo(OpsiKelas::class, 'id_opsi', 'id_opsi');
    }

    public function pemesanan()
    {
        return $this->hasMany(Pemesanan::class, 'id_batch', 'id_batch');
    }
}
