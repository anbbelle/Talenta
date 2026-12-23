<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PerkembanganPeserta extends Model
{

    protected $table = 'perkembangan_peserta';
    protected $primaryKey = 'id_perkembangan';
    public $timestamps = false;

    protected $guarded = ['id_perkembangan'];

    protected $casts = [
        'tanggal_dibuat' => 'datetime',
    ];

    public function jadwal()
    {
        return $this->belongsTo(JadwalKelas::class, 'id_jadwal', 'id_jadwal');
    }

    public function peserta()
    {
        return $this->belongsTo(PesertaKelas::class, 'id_peserta', 'id_peserta');
    }
}
