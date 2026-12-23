<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OpsiKelas extends Model
{

    protected $table = 'opsi_kelas';
    protected $primaryKey = 'id_opsi';
    public $timestamps = false;

    protected $guarded = ['id_opsi'];

    protected $casts = [
        'honor_per_pertemuan' => 'decimal:2',
        'harga_paket' => 'decimal:2',
    ];

    public function batchKelas()
    {
        return $this->hasMany(BatchKelas::class, 'id_opsi', 'id_opsi');
    }

    public function kelas()
    {
        return $this->belongsTo(Kelas::class, 'id_kelas', 'id_kelas');
    }
}
