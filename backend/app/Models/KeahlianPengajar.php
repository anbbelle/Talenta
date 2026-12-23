<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KeahlianPengajar extends Model
{

    protected $table = 'keahlian_pengajar';
    protected $primaryKey = 'id_keahlian';
    public $timestamps = false;

    protected $guarded = ['id_keahlian'];

    protected $casts = [
        'tanggal_terbit' => 'date:Y-m-d',
        'masa_berlaku' => 'date:Y-m-d',
        'tanggal_peninjauan' => 'datetime',
    ];

    public function adminPeninjau()
    {
        return $this->belongsTo(Pengguna::class, 'id_admin_peninjau', 'id_pengguna');
    }

    public function pengajar()
    {
        return $this->belongsTo(ProfilPengajar::class, 'id_pengajar', 'id_pengajar');
    }
}
