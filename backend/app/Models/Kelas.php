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

    protected $guarded = ['id_kelas'];

    protected $casts = [
        'tanggal_dibuat' => 'datetime',
        'dihapus_pada' => 'datetime',
    ];

    public function favoritKelas()
    {
        return $this->hasMany(FavoritKelas::class, 'id_kelas', 'id_kelas');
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
