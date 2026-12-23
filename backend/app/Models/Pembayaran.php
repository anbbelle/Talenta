<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pembayaran extends Model
{

    protected $table = 'pembayaran';
    protected $primaryKey = 'id_pembayaran';
    public $timestamps = false;

    protected $guarded = ['id_pembayaran', 'peran_admin'];

    protected $casts = [
        'jumlah_pembayaran' => 'decimal:2',
        'tanggal_pembayaran' => 'datetime',
        'tanggal_verifikasi' => 'datetime',
    ];

    public function adminVerifikator()
    {
        return $this->belongsTo(Pengguna::class, 'id_admin_verifikator', 'id_pengguna');
    }

    public function pemesanan()
    {
        return $this->belongsTo(Pemesanan::class, 'id_pemesanan', 'id_pemesanan');
    }
}
