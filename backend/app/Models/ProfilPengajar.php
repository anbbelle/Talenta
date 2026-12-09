<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProfilPengajar extends Model
{

    protected $table = 'profil_pengajar';
    protected $primaryKey = 'id_pengajar';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_pengajar', 'peran_pengajar', 'peran_admin'];

    protected $casts = [
        'biaya_yang_diajukan' => 'decimal:2',
        'tanggal_pendaftaran' => 'datetime',
        'tanggal_peninjauan' => 'datetime',
    ];

    // --- Relasi (dibuat dari foreign key) ---

    public function adminPeninjau()
    {
        return $this->belongsTo(Pengguna::class, 'id_admin_peninjau', 'id_pengguna');
    }

    public function jadwalKelasViaPengajarEfektif()
    {
        return $this->hasMany(JadwalKelas::class, 'id_pengajar_efektif', 'id_pengajar');
    }

    public function jadwalKelasViaPengajarPengganti()
    {
        return $this->hasMany(JadwalKelas::class, 'id_pengajar_pengganti', 'id_pengajar');
    }

    public function keahlianPengajar()
    {
        return $this->hasMany(KeahlianPengajar::class, 'id_pengajar', 'id_pengajar');
    }

    public function kelas()
    {
        return $this->hasMany(Kelas::class, 'id_pengajar', 'id_pengajar');
    }

    public function ketersediaanPengajar()
    {
        return $this->hasMany(KetersediaanPengajar::class, 'id_pengajar', 'id_pengajar');
    }

    public function pembayaranHonorPengajar()
    {
        return $this->hasMany(PembayaranHonorPengajar::class, 'id_pengajar', 'id_pengajar');
    }

    public function pengajuanPerubahanProfil()
    {
        return $this->hasMany(PengajuanPerubahanProfil::class, 'id_pengajar', 'id_pengajar');
    }

    public function pengguna()
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }
}
