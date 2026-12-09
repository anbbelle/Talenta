<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KategoriKelas extends Model
{

    protected $table = 'kategori_kelas';
    protected $primaryKey = 'id_kategori';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_kategori'];


    // --- Relasi (dibuat dari foreign key) ---

    public function keahlianPengajar()
    {
        return $this->hasMany(KeahlianPengajar::class, 'id_kategori', 'id_kategori');
    }

    public function kelas()
    {
        return $this->hasMany(Kelas::class, 'id_kategori', 'id_kategori');
    }
}
