<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KetersediaanPengajar extends Model
{

    protected $table = 'ketersediaan_pengajar';
    protected $primaryKey = 'id_ketersediaan';
    public $timestamps = false;

    protected $guarded = ['id_ketersediaan'];

    public function pengajar()
    {
        return $this->belongsTo(ProfilPengajar::class, 'id_pengajar', 'id_pengajar');
    }
}
