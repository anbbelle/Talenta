<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengguna;
use App\Models\ProfilPengajar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /** Pendaftaran akun murid. Guru mendaftar lewat alur terpisah (tahap 2). */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama_lengkap'  => ['required', 'string', 'max:150'],
            'email'         => ['required', 'email', 'max:190'],
            'kata_sandi'    => ['required', 'string', 'min:8', 'max:100'],
            'nomor_telepon' => ['required', 'string', 'max:30'],
        ]);

        // Email duplikat ditolak database (ux_pengguna_email) dan diterjemahkan jadi 409.
        $pengguna = Pengguna::create([
            'nama_lengkap'  => $data['nama_lengkap'],
            'email'         => mb_strtolower($data['email']),
            'kata_sandi'    => $data['kata_sandi'],   // di-hash otomatis oleh cast 'hashed'
            'nomor_telepon' => $data['nomor_telepon'] ?? null,
            'peran'         => 'murid',
        ]);

        return response()->json([
            'pengguna' => $this->ringkas($pengguna),
            'token'    => $pengguna->createToken('web')->plainTextToken,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email'      => ['required', 'email'],
            'kata_sandi' => ['required', 'string'],
        ]);

        $pengguna = Pengguna::whereRaw('lower(email) = ?', [mb_strtolower($data['email'])])->first();

        if (! $pengguna || ! Hash::check($data['kata_sandi'], $pengguna->kata_sandi)) {
            return response()->json(['message' => 'Email atau kata sandi salah.', 'kode' => 'LOGIN_GAGAL'], 401);
        }
        if ($pengguna->status_akun !== 'aktif') {
            return response()->json(['message' => 'Akun Anda tidak aktif.', 'kode' => 'AKUN_TIDAK_AKTIF'], 403);
        }

        $pengguna->terakhir_login = now();
        $pengguna->save();

        return response()->json([
            'pengguna' => $this->ringkas($pengguna),
            'token'    => $pengguna->createToken('web')->plainTextToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Anda sudah keluar.']);
    }

    public function saya(Request $request): JsonResponse
    {
        $pengguna = $request->user();
        $isi = $this->ringkas($pengguna);

        if ($pengguna->peran === 'pengajar') {
            $profil = ProfilPengajar::where('id_pengguna', $pengguna->id_pengguna)
                ->first(['id_pengajar', 'status_pengajar', 'kota', 'pengalaman_tahun', 'foto_profil']);
            $isi['profil_guru'] = $profil;
        }
        return response()->json(['pengguna' => $isi]);
    }

    /** Ubah nama dan nomor telepon akun sendiri. Email dan peran tidak bisa diubah dari sini. */
    public function ubahSaya(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama_lengkap'  => ['required', 'string', 'max:150'],
            'nomor_telepon' => ['required', 'string', 'regex:/^\+?[0-9][0-9\s\-]{7,18}[0-9]$/'],
        ], [
            'nomor_telepon.required' => 'Nomor telepon wajib diisi.',
            'nomor_telepon.regex'    => 'Nomor telepon tidak valid. Contoh: 081234567890.',
        ]);

        $pengguna = $request->user();
        $pengguna->nama_lengkap  = trim($data['nama_lengkap']);
        $pengguna->nomor_telepon = trim($data['nomor_telepon']);
        $pengguna->save();

        return response()->json(['message' => 'Profil diperbarui.', 'pengguna' => $this->ringkas($pengguna)]);
    }

    private function ringkas(Pengguna $p): array
    {
        return [
            'id_pengguna'   => $p->id_pengguna,
            'nama_lengkap'  => $p->nama_lengkap,
            'email'         => $p->email,
            'nomor_telepon' => $p->nomor_telepon,
            'peran'         => $p->peran,
        ];
    }
}
