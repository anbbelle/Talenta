<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PengajuanReschedule extends Model
{

    protected $table = 'pengajuan_reschedule';
    protected $primaryKey = 'id_pengajuan';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_pengajuan'];

    protected $casts = [
        'tanggal_pengajuan' => 'datetime',
        'tanggal_peninjauan' => 'datetime',
    ];

    // --- Relasi (dibuat dari foreign key) ---

    public function adminPeninjau()
    {
        return $this->belongsTo(Pengguna::class, 'id_admin_peninjau', 'id_pengguna');
    }

    public function jadwal()
    {
        return $this->belongsTo(JadwalKelas::class, 'id_jadwal', 'id_jadwal');
    }

    public function jadwalBaru()
    {
        return $this->belongsTo(JadwalKelas::class, 'id_jadwal_baru', 'id_jadwal');
    }

    public function pemesanan()
    {
        return $this->belongsTo(Pemesanan::class, 'id_pemesanan', 'id_pemesanan');
    }

    public function pengaju()
    {
        return $this->belongsTo(Pengguna::class, 'id_pengaju', 'id_pengguna');
    }
}
