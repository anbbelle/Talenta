<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UlasanPengajar extends Model
{

    protected $table = 'ulasan_pengajar';
    protected $primaryKey = 'id_ulasan';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_ulasan'];

    protected $casts = [
        'tanggal_ulasan' => 'datetime',
    ];

    // --- Relasi (dibuat dari foreign key) ---

    public function pemesanan()
    {
        return $this->belongsTo(Pemesanan::class, 'id_pemesanan', 'id_pemesanan');
    }
}
