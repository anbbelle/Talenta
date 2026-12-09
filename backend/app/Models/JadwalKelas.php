<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JadwalKelas extends Model
{

    protected $table = 'jadwal_kelas';
    protected $primaryKey = 'id_jadwal';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_jadwal', 'rentang', 'waktu_selesai', 'id_pengajar_efektif'];

    protected $casts = [
        'tanggal_kelas' => 'date:Y-m-d',
    ];

    // --- Relasi (dibuat dari foreign key) ---

    public function batch()
    {
        return $this->belongsTo(BatchKelas::class, 'id_batch', 'id_batch');
    }

    public function kehadiran()
    {
        return $this->hasMany(Kehadiran::class, 'id_jadwal', 'id_jadwal');
    }

    public function materi()
    {
        return $this->belongsTo(RincianMateri::class, 'id_materi', 'id_materi');
    }

    public function pembayaranHonorPengajar()
    {
        return $this->hasOne(PembayaranHonorPengajar::class, 'id_jadwal', 'id_jadwal');
    }

    public function pengajarEfektif()
    {
        return $this->belongsTo(ProfilPengajar::class, 'id_pengajar_efektif', 'id_pengajar');
    }

    public function pengajarPengganti()
    {
        return $this->belongsTo(ProfilPengajar::class, 'id_pengajar_pengganti', 'id_pengajar');
    }

    public function pengajuanRescheduleViaJadwal()
    {
        return $this->hasMany(PengajuanReschedule::class, 'id_jadwal', 'id_jadwal');
    }

    public function pengajuanRescheduleViaJadwalBaru()
    {
        return $this->hasMany(PengajuanReschedule::class, 'id_jadwal_baru', 'id_jadwal');
    }

    public function perkembanganPeserta()
    {
        return $this->hasMany(PerkembanganPeserta::class, 'id_jadwal', 'id_jadwal');
    }
}
