<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PengajuanPerubahanProfil extends Model
{

    protected $table = 'pengajuan_perubahan_profil';
    protected $primaryKey = 'id_pengajuan';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_pengajuan'];

    protected $casts = [
        'data_perubahan' => 'array',
        'tanggal_pengajuan' => 'datetime',
        'tanggal_peninjauan' => 'datetime',
    ];

    // --- Relasi (dibuat dari foreign key) ---

    public function adminPeninjau()
    {
        return $this->belongsTo(Pengguna::class, 'id_admin_peninjau', 'id_pengguna');
    }

    public function pengajar()
    {
        return $this->belongsTo(ProfilPengajar::class, 'id_pengajar', 'id_pengajar');
    }
}
