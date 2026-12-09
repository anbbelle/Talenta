<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pemesanan extends Model
{

    protected $table = 'pemesanan';
    protected $primaryKey = 'id_pemesanan';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_pemesanan', 'peran_murid'];

    protected $casts = [
        'harga_satuan' => 'decimal:2',
        'tanggal_pemesanan' => 'datetime',
        'batas_waktu_pembayaran' => 'datetime',
    ];

    // --- Relasi (dibuat dari foreign key) ---

    public function batch()
    {
        return $this->belongsTo(BatchKelas::class, 'id_batch', 'id_batch');
    }

    public function pembatalanPemesanan()
    {
        return $this->hasMany(PembatalanPemesanan::class, 'id_pemesanan', 'id_pemesanan');
    }

    public function pembayaran()
    {
        return $this->hasMany(Pembayaran::class, 'id_pemesanan', 'id_pemesanan');
    }

    public function pengajuanReschedule()
    {
        return $this->hasMany(PengajuanReschedule::class, 'id_pemesanan', 'id_pemesanan');
    }

    public function pengguna()
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }

    public function pesertaKelas()
    {
        return $this->hasMany(PesertaKelas::class, 'id_pemesanan', 'id_pemesanan');
    }

    public function ulasanPengajar()
    {
        return $this->hasOne(UlasanPengajar::class, 'id_pemesanan', 'id_pemesanan');
    }
}
