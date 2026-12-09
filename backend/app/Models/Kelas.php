<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Kelas extends Model
{
    use SoftDeletes;

    const DELETED_AT = 'dihapus_pada';

    protected $table = 'kelas';
    protected $primaryKey = 'id_kelas';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_kelas'];

    protected $casts = [
        'tanggal_dibuat' => 'datetime',
        'dihapus_pada' => 'datetime',
    ];

    // --- Relasi (dibuat dari foreign key) ---

    public function favoritKelas()
    {
        return $this->hasMany(FavoritKelas::class, 'id_kelas', 'id_kelas');
    }

    public function kategori()
    {
        return $this->belongsTo(KategoriKelas::class, 'id_kategori', 'id_kategori');
    }

    public function opsiKelas()
    {
        return $this->hasMany(OpsiKelas::class, 'id_kelas', 'id_kelas');
    }

    public function pengajar()
    {
        return $this->belongsTo(ProfilPengajar::class, 'id_pengajar', 'id_pengajar');
    }

    public function rincianMateri()
    {
        return $this->hasMany(RincianMateri::class, 'id_kelas', 'id_kelas');
    }
}
