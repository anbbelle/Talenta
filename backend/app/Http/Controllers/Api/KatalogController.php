<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Katalog publik: kelas dan guru yang aktif. */
class KatalogController extends Controller
{
    // Menampilkan daftar kelas
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'kategori' => ['nullable', 'integer'],
            'kota'     => ['nullable', 'string', 'max:100'],
            'level'    => ['nullable', 'in:dasar,menengah,lanjutan'],
            'tipe'     => ['nullable', 'in:tatap_muka,online'],
            'q'        => ['nullable', 'string', 'max:100'],
        ]);

        $query = Kelas::query()
            ->leftJoin('v_kelas_ringkas as v', 'v.id_kelas', '=', 'kelas.id_kelas')
            ->select(
                'kelas.id_kelas',
                'kelas.id_pengajar',
                'kelas.id_kategori',
                'kelas.nama_kelas',
                'kelas.slug',
                'kelas.level',
                'kelas.tipe_pelaksanaan',
                'kelas.kota',
                'kelas.gambar_kelas',
                'v.jumlah_pertemuan',
                'v.rating_rata_rata',
                'v.jumlah_ulasan'
            )
            ->withMin([
                'opsiKelas as harga_mulai' => fn ($q) =>
                    $q->where('status_opsi', 'aktif')
            ], 'harga_paket')
            ->with([
                'kategori:id_kategori,nama_kategori',
                'pengajar:id_pengajar,id_pengguna,foto_profil',
                'pengajar.pengguna:id_pengguna,nama_lengkap',
            ])
            ->where('kelas.status_kelas', 'dipublikasikan');

        if (!empty($f['kategori'])) {
            $query->where('kelas.id_kategori', $f['kategori']);
        }

        if (!empty($f['level'])) {
            $query->where('kelas.level', $f['level']);
        }

        if (!empty($f['tipe'])) {
            $query->where('kelas.tipe_pelaksanaan', $f['tipe']);
        }

        if (!empty($f['kota'])) {
            $query->where('kelas.kota', 'ilike', $this->suka($f['kota']));
        }

        if (!empty($f['q'])) {
            $query->where('kelas.nama_kelas', 'ilike', $this->suka($f['q']));
        }

        return response()->json(
            $query->orderByDesc('kelas.tanggal_dibuat')->paginate(12)
        );
    }

    // Menampilkan detail kelas
    public function show(string $slug): JsonResponse
    {
        $kelas = Kelas::with([
            'kategori:id_kategori,nama_kategori',
            'pengajar:id_pengajar,id_pengguna,biografi,pendidikan,pengalaman_tahun,kota,foto_profil',
            'pengajar.pengguna:id_pengguna,nama_lengkap',
            'rincianMateri' => fn ($q) =>
                $q->orderBy('urutan_pertemuan'),
            'opsiKelas' => fn ($q) => $q
                ->select(
                    'id_opsi',
                    'id_kelas',
                    'tipe_kelas',
                    'kuota_minimum',
                    'kuota_maksimal',
                    'harga_paket'
                )
                ->where('status_opsi', 'aktif')
                ->orderBy('harga_paket'),
        ])
            ->where('slug', $slug)
            ->where('status_kelas', 'dipublikasikan')
            ->firstOrFail();

        $ringkasan = DB::table('v_kelas_ringkas')
            ->where('id_kelas', $kelas->id_kelas)
            ->first();

        $batchDibuka = DB::table('v_batch_ringkas')
            ->where('id_kelas', $kelas->id_kelas)
            ->where('status_batch', 'dibuka')
            ->orderBy('tanggal_mulai')
            ->get();

        $ulasan = DB::table('ulasan_pengajar as u')
            ->join('pemesanan as p', 'u.id_pemesanan', '=', 'p.id_pemesanan')
            ->join('batch_kelas as b', 'p.id_batch', '=', 'b.id_batch')
            ->join('opsi_kelas as o', 'b.id_opsi', '=', 'o.id_opsi')
            ->join('kelas as k', 'o.id_kelas', '=', 'k.id_kelas')
            ->join('pengguna as pg', 'p.id_pengguna', '=', 'pg.id_pengguna')
            ->where('k.id_kelas', $kelas->id_kelas)
            ->where('u.status_ulasan', 'tampil')
            ->select(
                'u.id_ulasan',
                'u.nilai_ulasan',
                'u.komentar',
                'u.tanggal_ulasan',
                'pg.nama_lengkap'
            )
            ->orderByDesc('u.tanggal_ulasan')
            ->get();

        return response()->json([
            'data' => [
                'kelas' => $kelas,
                'ringkasan' => $ringkasan,
                'batch_dibuka' => $batchDibuka,
                'ulasan' => $ulasan,
            ],
        ]);
    }

    // Menampilkan daftar guru aktif
    public function guru(Request $request): JsonResponse
    {
        $f = $request->validate([
            'kategori' => ['nullable', 'integer'],
            'kota' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $baris = $this->guruAktif()
            ->when(!empty($f['kategori']), fn ($q) =>
                $q->whereExists(fn ($x) =>
                    $x->select(DB::raw(1))
                        ->from('keahlian_pengajar as k')
                        ->whereColumn('k.id_pengajar', 'p.id_pengajar')
                        ->where('k.status_verifikasi', 'terverifikasi')
                        ->where('k.id_kategori', $f['kategori'])
                )
            )
            ->when(!empty($f['kota']), fn ($q) =>
                $q->where('p.kota', 'ilike', $this->suka($f['kota']))
            )
            ->when(!empty($f['q']), fn ($q) =>
                $q->where('u.nama_lengkap', 'ilike', $this->suka($f['q']))
            )
            ->orderBy('u.nama_lengkap')
            ->paginate(12);

        return response()->json($baris);
    }

    // Menampilkan detail guru
    public function guruDetail(int $id): JsonResponse
    {
        $g = $this->guruAktif()
            ->where('p.id_pengajar', $id)
            ->first();

        abort_if(!$g, 404, 'Tutor tidak ditemukan.');

        $g->biografi = DB::table('profil_pengajar')
            ->where('id_pengajar', $id)
            ->value('biografi');

        $g->pendidikan = DB::table('profil_pengajar')
            ->where('id_pengajar', $id)
            ->value('pendidikan');

        return response()->json([
            'data' => [
                'guru' => $g,

                'keahlian' => DB::table('keahlian_pengajar as k')
                    ->join('kategori_kelas as c', 'c.id_kategori', '=', 'k.id_kategori')
                    ->where('k.id_pengajar', $id)
                    ->where('k.status_verifikasi', 'terverifikasi')
                    ->where(fn ($q) =>
                        $q->whereNull('k.masa_berlaku')
                            ->orWhere('k.masa_berlaku', '>=', now()->toDateString())
                    )
                    ->get([
                        'c.nama_kategori',
                        'k.nama_sertifikat',
                        'k.lembaga_penerbit'
                    ]),

                'kelas' => DB::table('kelas as k')
                    ->join('kategori_kelas as c', 'c.id_kategori', '=', 'k.id_kategori')
                    ->where('k.id_pengajar', $id)
                    ->where('k.status_kelas', 'dipublikasikan')
                    ->whereNull('k.dihapus_pada')
                    ->selectRaw("
                        k.id_kelas,
                        k.nama_kelas,
                        k.slug,
                        k.level,
                        k.kota,
                        c.nama_kategori,
                        (
                            select min(harga_paket)
                            from opsi_kelas o
                            where o.id_kelas = k.id_kelas
                            and o.status_opsi = 'aktif'
                        ) as harga_mulai
                    ")
                    ->get(),
            ],
        ]);
    }

    // Mengambil guru aktif dengan keahlian terverifikasi
    private function guruAktif()
    {
        return DB::table('profil_pengajar as p')
            ->join('pengguna as u', 'u.id_pengguna', '=', 'p.id_pengguna')
            ->where('p.status_pengajar', 'aktif')
            ->whereNull('u.dihapus_pada')
            ->whereExists(fn ($x) =>
                $x->select(DB::raw(1))
                    ->from('keahlian_pengajar as k')
                    ->whereColumn('k.id_pengajar', 'p.id_pengajar')
                    ->where('k.status_verifikasi', 'terverifikasi')
                    ->where(fn ($y) =>
                        $y->whereNull('k.masa_berlaku')
                            ->orWhere('k.masa_berlaku', '>=', now()->toDateString())
                    )
            )
            ->selectRaw("
                p.id_pengajar,
                u.nama_lengkap,
                p.kota,
                p.pengalaman_tahun,
                p.foto_profil,
                (
                    select round(avg(ul.nilai_ulasan)::numeric, 1)
                    from ulasan_pengajar ul
                    join pemesanan pm on pm.id_pemesanan = ul.id_pemesanan
                    join batch_kelas b on b.id_batch = pm.id_batch
                    join opsi_kelas o on o.id_opsi = b.id_opsi
                    join kelas kl on kl.id_kelas = o.id_kelas
                    where kl.id_pengajar = p.id_pengajar
                    and ul.status_ulasan = 'tampil'
                ) as rating_rata_rata,
                (
                    select count(*)
                    from ulasan_pengajar ul
                    join pemesanan pm on pm.id_pemesanan = ul.id_pemesanan
                    join batch_kelas b on b.id_batch = pm.id_batch
                    join opsi_kelas o on o.id_opsi = b.id_opsi
                    join kelas kl on kl.id_kelas = o.id_kelas
                    where kl.id_pengajar = p.id_pengajar
                    and ul.status_ulasan = 'tampil'
                ) as jumlah_ulasan
            ");
    }

    // Membantu pencarian menggunakan LIKE
    private function suka(string $teks): string
    {
        return '%' . addcslashes($teks, '%_\\') . '%';
    }
}