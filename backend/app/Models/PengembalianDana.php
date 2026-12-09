<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PengembalianDana extends Model
{

    protected $table = 'pengembalian_dana';
    protected $primaryKey = 'id_refund';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_refund'];

    protected $casts = [
        'jumlah_refund' => 'decimal:2',
        'tanggal_pengembalian' => 'datetime',
    ];

    // --- Relasi (dibuat dari foreign key) ---

    public function adminPemroses()
    {
        return $this->belongsTo(Pengguna::class, 'id_admin_pemroses', 'id_pengguna');
    }

    public function pembatalan()
    {
        return $this->belongsTo(PembatalanPemesanan::class, 'id_pembatalan', 'id_pembatalan');
    }
}
