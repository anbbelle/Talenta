<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UlasanPengajar extends Model
{

    protected $table = 'ulasan_pengajar';
    protected $primaryKey = 'id_ulasan';
    public $timestamps = false;

    protected $guarded = ['id_ulasan'];

    protected $casts = [
        'tanggal_ulasan' => 'datetime',
    ];

    public function pemesanan()
    {
        return $this->belongsTo(Pemesanan::class, 'id_pemesanan', 'id_pemesanan');
    }
}
