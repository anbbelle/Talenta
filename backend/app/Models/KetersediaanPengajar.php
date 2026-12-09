<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KetersediaanPengajar extends Model
{

    protected $table = 'ketersediaan_pengajar';
    protected $primaryKey = 'id_ketersediaan';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_ketersediaan'];


    // --- Relasi (dibuat dari foreign key) ---

    public function pengajar()
    {
        return $this->belongsTo(ProfilPengajar::class, 'id_pengajar', 'id_pengajar');
    }
}
