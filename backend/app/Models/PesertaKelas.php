<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PesertaKelas extends Model
{

    protected $table = 'peserta_kelas';
    protected $primaryKey = 'id_peserta';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_peserta'];


    // --- Relasi (dibuat dari foreign key) ---

    public function kehadiran()
    {
        return $this->hasMany(Kehadiran::class, 'id_peserta', 'id_peserta');
    }

    public function pemesanan()
    {
        return $this->belongsTo(Pemesanan::class, 'id_pemesanan', 'id_pemesanan');
    }

    public function perkembanganPeserta()
    {
        return $this->hasMany(PerkembanganPeserta::class, 'id_peserta', 'id_peserta');
    }
}
