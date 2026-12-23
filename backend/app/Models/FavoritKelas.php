<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FavoritKelas extends Model
{

    protected $table = 'favorit_kelas';
    protected $primaryKey = 'id_favorit';
    public $timestamps = false;

    protected $guarded = ['id_favorit'];

    protected $casts = [
        'tanggal_ditambahkan' => 'datetime',
    ];

    public function kelas()
    {
        return $this->belongsTo(Kelas::class, 'id_kelas', 'id_kelas');
    }

    public function pengguna()
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }
}
