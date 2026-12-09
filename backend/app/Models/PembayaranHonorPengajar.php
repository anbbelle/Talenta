<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PembayaranHonorPengajar extends Model
{

    protected $table = 'pembayaran_honor_pengajar';
    protected $primaryKey = 'id_pembayaran_honor';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_pembayaran_honor', 'peran_admin', 'id_pengajar'];

    protected $casts = [
        'jumlah_honor' => 'decimal:2',
        'tanggal_pembayaran' => 'datetime',
    ];

    // --- Relasi (dibuat dari foreign key) ---

    public function adminPemroses()
    {
        return $this->belongsTo(Pengguna::class, 'id_admin_pemroses', 'id_pengguna');
    }

    public function jadwal()
    {
        return $this->belongsTo(JadwalKelas::class, 'id_jadwal', 'id_jadwal');
    }

    public function pengajar()
    {
        return $this->belongsTo(ProfilPengajar::class, 'id_pengajar', 'id_pengajar');
    }
}
