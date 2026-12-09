<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PunyaProfilGuru;
use App\Http\Controllers\Controller;
use App\Models\Pengguna;
use App\Models\ProfilPengajar;
use App\Support\Berkas;
use App\Support\Notif;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Pendaftaran guru, profil, keahlian per kategori, dan ketersediaan mengajar. */
class GuruProfilController extends Controller
{
    use PunyaProfilGuru;

    private const KOLOM_PROFIL = ['biografi', 'pendidikan', 'pengalaman_tahun', 'alamat', 'kota',
        'biaya_yang_diajukan', 'nama_bank', 'nomor_rekening', 'nama_pemilik_rekening'];

    /** Publik. Membuat akun guru + profil berstatus 'menunggu' (ditinjau admin). */
    public function daftar(Request $request): JsonResponse
    {
        $d = $request->validate([
            'nama_lengkap'          => ['required', 'string', 'max:150'],
            'email'                 => ['required', 'email', 'max:190'],
            'kata_sandi'            => ['required', 'string', 'min:8', 'max:100'],
            'nomor_telepon'         => ['required', 'string', 'max:30'],
            'kota'                  => ['required', 'string', 'max:100'],
            'biografi'              => ['nullable', 'string'],
            'pendidikan'            => ['nullable', 'string', 'max:150'],
            'pengalaman_tahun'      => ['nullable', 'integer', 'min:0', 'max:60'],
            'alamat'                => ['nullable', 'string'],
            'biaya_yang_diajukan'   => ['nullable', 'numeric', 'min:0'],
            'nama_bank'             => ['nullable', 'string', 'max:100'],
            'nomor_rekening'        => ['nullable', 'string', 'max:50'],
            'nama_pemilik_rekening' => ['nullable', 'string', 'max:150'],
            'cv'                    => array_merge(['required'], Berkas::CV),
            'keahlian'                       => ['required', 'array', 'min:1', 'max:6'],
            'keahlian.*.id_kategori'         => ['required', 'integer', 'distinct', 'exists:kategori_kelas,id_kategori'],
            'keahlian.*.nama_sertifikat'     => ['required', 'string', 'max:200'],
            'keahlian.*.lembaga_penerbit'    => ['required', 'string', 'max:200'],
            'keahlian.*.berlaku_seumur_hidup' => ['sometimes', 'boolean'],
            'keahlian.*.masa_berlaku'        => ['required_without:keahlian.*.berlaku_seumur_hidup', 'nullable', 'date', 'after:today'],
            'keahlian.*.file_sertifikat'     => array_merge(['required'], Berkas::DOKUMEN),
        ]);

        $cv = Berkas::simpanPrivat($request->file('cv'), 'cv-guru');
        $sertifikat = [];
        foreach ($d['keahlian'] as $i => $k) {
            $sertifikat[] = [
                'id_kategori' => $k['id_kategori'], 'nama_sertifikat' => $k['nama_sertifikat'],
                'lembaga_penerbit' => $k['lembaga_penerbit'], 'masa_berlaku' => !empty($k['berlaku_seumur_hidup']) ? null : ($k['masa_berlaku'] ?? null),
                'file_sertifikat' => Berkas::simpan($request->file("keahlian.$i.file_sertifikat"), 'sertifikat'),
                'status_verifikasi' => 'menunggu',
            ];
        }

        try {
            $pengguna = DB::transaction(function () use ($d, $cv, $sertifikat) {
                $p = Pengguna::create([
                    'nama_lengkap' => $d['nama_lengkap'], 'email' => mb_strtolower($d['email']),
                    'kata_sandi' => $d['kata_sandi'], 'nomor_telepon' => $d['nomor_telepon'] ?? null, 'peran' => 'pengajar',
                ]);
                $profil = ProfilPengajar::create(['id_pengguna' => $p->id_pengguna, 'file_cv' => $cv] + Arr::only($d, self::KOLOM_PROFIL));
                foreach ($sertifikat as $s) {
                    DB::table('keahlian_pengajar')->insert(['id_pengajar' => $profil->id_pengajar] + $s);
                }
                return $p;
            });
        } catch (\Throwable $e) {
            // Gagal (misalnya email sudah dipakai): jangan tinggalkan berkas yatim.
            Storage::disk('local')->delete($cv);
            foreach ($sertifikat as $s) {
                Storage::disk('public')->delete($s['file_sertifikat']);
            }
            throw $e;
        }

        Notif::keAdmin('Pendaftaran tutor baru', $d['nama_lengkap'] . ' mendaftar sebagai tutor (CV dan ' . count($sertifikat) . ' sertifikat menunggu peninjauan).', 'umum', '/admin/guru');

        return response()->json([
            'pengguna' => ['id_pengguna' => $pengguna->id_pengguna, 'nama_lengkap' => $pengguna->nama_lengkap,
                           'email' => $pengguna->email, 'nomor_telepon' => $pengguna->nomor_telepon, 'peran' => 'pengajar'],
            'token' => $pengguna->createToken('web')->plainTextToken,
        ], 201);
    }

    public function profil(Request $request): JsonResponse
    {
        $p = $this->profilGuru($request, false);
        $keahlian = DB::table('keahlian_pengajar as k')->join('kategori_kelas as c', 'c.id_kategori', '=', 'k.id_kategori')
            ->where('k.id_pengajar', $p->id_pengajar)->orderBy('c.nama_kategori')
            ->get(['k.id_keahlian', 'k.id_kategori', 'c.nama_kategori', 'k.nama_sertifikat', 'k.lembaga_penerbit',
                   'k.file_sertifikat', 'k.tanggal_terbit', 'k.masa_berlaku', 'k.portofolio', 'k.status_verifikasi', 'k.catatan_admin'])
            ->map(fn ($r) => tap($r, fn ($x) => $x->file_sertifikat = Berkas::url($x->file_sertifikat)));

        return response()->json(['data' => [
            'profil' => collect($p->toArray())->except('file_cv')->all() + ['foto_url' => Berkas::url($p->foto_profil), 'cv_tersedia' => (bool) $p->file_cv],
            'keahlian' => $keahlian,
            'ketersediaan' => DB::table('ketersediaan_pengajar')->where('id_pengajar', $p->id_pengajar)->orderBy('hari')->orderBy('jam_mulai')->get(),
            'perubahan_menunggu' => DB::table('pengajuan_perubahan_profil')
                ->where('id_pengajar', $p->id_pengajar)->where('status_pengajuan', 'menunggu')->exists(),
        ]]);
    }

    /**
     * POST (multipart, agar bisa unggah foto). Profil 'menunggu'/'revisi' langsung diubah;
     * profil 'aktif' mengajukan perubahan yang harus di-QC admin.
     */
    public function ubahProfil(Request $request): JsonResponse
    {
        $p = $this->profilGuru($request, false);
        $request->validate([
            'kota' => ['sometimes', 'string', 'max:100'], 'biografi' => ['sometimes', 'nullable', 'string'],
            'pendidikan' => ['sometimes', 'nullable', 'string', 'max:150'],
            'pengalaman_tahun' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:60'],
            'alamat' => ['sometimes', 'nullable', 'string'], 'biaya_yang_diajukan' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'nama_bank' => ['sometimes', 'nullable', 'string', 'max:100'], 'nomor_rekening' => ['sometimes', 'nullable', 'string', 'max:50'],
            'nama_pemilik_rekening' => ['sometimes', 'nullable', 'string', 'max:150'],
            'foto' => array_merge(['sometimes'], Berkas::GAMBAR),
            'cv' => array_merge(['sometimes'], Berkas::CV),
        ]);

        $data = Arr::only($request->all(), self::KOLOM_PROFIL);
        if ($request->hasFile('foto')) {
            $data['foto_profil'] = Berkas::simpan($request->file('foto'), 'foto-guru');
        }
        if ($request->hasFile('cv')) {
            $data['file_cv'] = Berkas::simpanPrivat($request->file('cv'), 'cv-guru');
        }
        if (! $data) {
            return response()->json(['message' => 'Tidak ada data yang diubah.', 'kode' => 'KOSONG'], 422);
        }

        if (in_array($p->status_pengajar, ['menunggu', 'revisi'], true)) {
            $p->update($data + ($p->status_pengajar === 'revisi' ? ['status_pengajar' => 'menunggu'] : []));
            return response()->json(['message' => 'Profil diperbarui.']);
        }
        if ($p->status_pengajar !== 'aktif') {
            abort(403, 'Profil Anda tidak bisa diubah.');
        }
        if (DB::table('pengajuan_perubahan_profil')->where('id_pengajar', $p->id_pengajar)->where('status_pengajuan', 'menunggu')->exists()) {
            return response()->json(['message' => 'Masih ada pengajuan perubahan yang menunggu admin.', 'kode' => 'SUDAH_ADA'], 409);
        }
        DB::table('pengajuan_perubahan_profil')->insert([
            'id_pengajar' => $p->id_pengajar, 'data_perubahan' => json_encode($data),
        ]);
        Notif::keAdmin('Perubahan profil tutor', $request->user()->nama_lengkap . ' mengajukan perubahan profil.', 'umum', '/admin/perubahan-profil');
        return response()->json(['message' => 'Perubahan diajukan dan menunggu persetujuan admin.'], 202);
    }

    // ---- Keahlian -------------------------------------------------------

    /** Mengajukan keahlian di satu kategori. Pengajuan yang ditolak atau kedaluwarsa bisa diajukan ulang. */
    public function simpanKeahlian(Request $request): JsonResponse
    {
        $p = $this->profilGuru($request, false);
        $d = $request->validate([
            'id_kategori'      => ['required', 'integer', 'exists:kategori_kelas,id_kategori'],
            'nama_sertifikat'  => ['required', 'string', 'max:200'],
            'lembaga_penerbit' => ['nullable', 'string', 'max:200'],
            'tanggal_terbit'   => ['nullable', 'date'],
            'masa_berlaku'     => ['nullable', 'date', 'after:tanggal_terbit'],
            'portofolio'       => ['nullable', 'string', 'max:255'],
            'file_sertifikat'  => array_merge(['required'], Berkas::DOKUMEN),
        ]);

        $ada = DB::table('keahlian_pengajar')->where('id_pengajar', $p->id_pengajar)->where('id_kategori', $d['id_kategori'])->first();
        if ($ada && $ada->status_verifikasi === 'terverifikasi' && (! $ada->masa_berlaku || $ada->masa_berlaku >= now()->toDateString())) {
            return response()->json(['message' => 'Keahlian di kategori ini sudah terverifikasi.', 'kode' => 'SUDAH_ADA'], 409);
        }

        $isi = Arr::except($d, ['file_sertifikat']) + [
            'file_sertifikat' => Berkas::simpan($request->file('file_sertifikat'), 'sertifikat'),
            'status_verifikasi' => 'menunggu', 'catatan_admin' => null, 'id_admin_peninjau' => null, 'tanggal_peninjauan' => null,
        ];
        if ($ada) {
            DB::table('keahlian_pengajar')->where('id_keahlian', $ada->id_keahlian)->update($isi);
        } else {
            DB::table('keahlian_pengajar')->insert(['id_pengajar' => $p->id_pengajar] + $isi);
        }
        Notif::keAdmin('Keahlian tutor menunggu verifikasi', $request->user()->nama_lengkap . ' mengajukan keahlian baru.', 'umum', '/admin/guru');
        return response()->json(['message' => 'Keahlian diajukan dan menunggu verifikasi admin.'], 201);
    }

    public function hapusKeahlian(Request $request, int $id): JsonResponse
    {
        $p = $this->profilGuru($request, false);
        $n = DB::table('keahlian_pengajar')->where('id_keahlian', $id)->where('id_pengajar', $p->id_pengajar)
            ->whereIn('status_verifikasi', ['menunggu', 'ditolak'])->delete();
        abort_if($n === 0, 404, 'Keahlian tidak ditemukan atau sudah terverifikasi.');
        return response()->json(['message' => 'Keahlian dihapus.']);
    }

    // ---- Ketersediaan ---------------------------------------------------

    public function tambahKetersediaan(Request $request): JsonResponse
    {
        $p = $this->profilGuru($request, false);
        $d = $request->validate([
            'hari' => ['required', 'integer', 'between:1,7'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'catatan' => ['nullable', 'string'],
        ]);
        $id = DB::table('ketersediaan_pengajar')->insertGetId(['id_pengajar' => $p->id_pengajar] + $d, 'id_ketersediaan');
        return response()->json(['data' => DB::table('ketersediaan_pengajar')->where('id_ketersediaan', $id)->first()], 201);
    }

    public function hapusKetersediaan(Request $request, int $id): JsonResponse
    {
        $p = $this->profilGuru($request, false);
        $n = DB::table('ketersediaan_pengajar')->where('id_ketersediaan', $id)->where('id_pengajar', $p->id_pengajar)->delete();
        abort_if($n === 0, 404, 'Data tidak ditemukan.');
        return response()->json(['message' => 'Ketersediaan dihapus.']);
    }
}
