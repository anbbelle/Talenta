<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Pengguna extends Authenticatable
{
    use HasApiTokens, SoftDeletes;

    const DELETED_AT = 'dihapus_pada';

    protected $table = 'pengguna';
    protected $primaryKey = 'id_pengguna';
    public $timestamps = false;

    // Kolom identity, generated, dan yang diisi trigger tidak boleh diisi dari aplikasi.
    protected $guarded = ['id_pengguna'];

    protected $casts = [
        'email_terverifikasi_pada' => 'datetime',
        'terakhir_login' => 'datetime',
        'tanggal_dibuat' => 'datetime',
        'dihapus_pada' => 'datetime',
        'kata_sandi' => 'hashed',
    ];

    protected $hidden = ['kata_sandi', 'remember_token'];

    // Kolom hash kata sandi bukan 'password'.
    public function getAuthPasswordName()
    {
        return 'kata_sandi';
    }

    public function getAuthPassword()
    {
        return $this->kata_sandi;
    }

    public function adalahAdmin(): bool
    {
        return $this->peran === 'admin';
    }

    // --- Relasi (dibuat dari foreign key) ---

    public function favoritKelas()
    {
        return $this->hasMany(FavoritKelas::class, 'id_pengguna', 'id_pengguna');
    }

    public function keahlianPengajar()
    {
        return $this->hasMany(KeahlianPengajar::class, 'id_admin_peninjau', 'id_pengguna');
    }

    public function notifikasi()
    {
        return $this->hasMany(Notifikasi::class, 'id_pengguna', 'id_pengguna');
    }

    public function pembatalanPemesananViaAdminPeninjau()
    {
        return $this->hasMany(PembatalanPemesanan::class, 'id_admin_peninjau', 'id_pengguna');
    }

    public function pembatalanPemesananViaPengaju()
    {
        return $this->hasMany(PembatalanPemesanan::class, 'id_pengaju', 'id_pengguna');
    }

    public function pembayaran()
    {
        return $this->hasMany(Pembayaran::class, 'id_admin_verifikator', 'id_pengguna');
    }

    public function pembayaranHonorPengajar()
    {
        return $this->hasMany(PembayaranHonorPengajar::class, 'id_admin_pemroses', 'id_pengguna');
    }

    public function pemesanan()
    {
        return $this->hasMany(Pemesanan::class, 'id_pengguna', 'id_pengguna');
    }

    public function pengajuanPerubahanProfil()
    {
        return $this->hasMany(PengajuanPerubahanProfil::class, 'id_admin_peninjau', 'id_pengguna');
    }

    public function pengajuanRescheduleViaAdminPeninjau()
    {
        return $this->hasMany(PengajuanReschedule::class, 'id_admin_peninjau', 'id_pengguna');
    }

    public function pengajuanRescheduleViaPengaju()
    {
        return $this->hasMany(PengajuanReschedule::class, 'id_pengaju', 'id_pengguna');
    }

    public function pengembalianDana()
    {
        return $this->hasMany(PengembalianDana::class, 'id_admin_pemroses', 'id_pengguna');
    }

    public function profilPengajarViaAdminPeninjau()
    {
        return $this->hasMany(ProfilPengajar::class, 'id_admin_peninjau', 'id_pengguna');
    }

    public function profilPengajarViaPengguna()
    {
        return $this->hasOne(ProfilPengajar::class, 'id_pengguna', 'id_pengguna');
    }

    public function riwayatAktivitasAdmin()
    {
        return $this->hasMany(RiwayatAktivitasAdmin::class, 'id_admin', 'id_pengguna');
    }
}
