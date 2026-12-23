<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PunyaProfilGuru;
use App\Http\Controllers\Controller;
use App\Support\Berkas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GuruMengajarController extends Controller
{
    use PunyaProfilGuru;

    public function jadwal(Request $request): JsonResponse
    {
        $p = $this->profilGuru($request);
        $dari = $request->query('dari');
        $sampai = $request->query('sampai');

        $baris = DB::table('jadwal_kelas as j')
            ->join('batch_kelas as b', 'b.id_batch', '=', 'j.id_batch')
            ->join('opsi_kelas as o', 'o.id_opsi', '=', 'b.id_opsi')
            ->join('kelas as k', 'k.id_kelas', '=', 'o.id_kelas')
            ->join('rincian_materi as m', 'm.id_materi', '=', 'j.id_materi')
            ->where('j.id_pengajar_efektif', $p->id_pengajar)
            ->when($dari, fn ($q) => $q->where('j.tanggal_kelas', '>=', $dari))
            ->when($sampai, fn ($q) => $q->where('j.tanggal_kelas', '<=', $sampai))
            ->selectRaw("j.id_jadwal, j.tanggal_kelas, j.waktu_mulai, j.waktu_selesai, j.status_jadwal, j.catatan, j.id_batch,
                k.nama_kelas, b.nama_batch, m.urutan_pertemuan, m.topik,
                (select count(*) from peserta_kelas pk join pemesanan pm on pm.id_pemesanan = pk.id_pemesanan
                  where pm.id_batch = j.id_batch and pm.status_pemesanan in ('aktif','selesai')) as jumlah_peserta")
            ->orderBy('j.tanggal_kelas')->orderBy('j.waktu_mulai')->get();

        $peserta = $this->pesertaPerBatch($baris->pluck('id_batch')->all());
        $baris->each(fn ($r) => $r->peserta = $peserta->get($r->id_batch, collect())->values());

        return response()->json(['data' => $baris]);
    }

    public function catatan(Request $request): JsonResponse
    {
        $p = $this->profilGuru($request, false);
        return response()->json(['data' => DB::table('catatan_jadwal')->where('id_pengajar', $p->id_pengajar)->get(['tanggal', 'isi'])]);
    }

    public function simpanCatatan(Request $request): JsonResponse
    {
        $p = $this->profilGuru($request, false);
        $d = $request->validate(['tanggal' => ['required', 'date_format:Y-m-d'], 'isi' => ['nullable', 'string', 'max:2000']]);
        $kunci = ['id_pengajar' => $p->id_pengajar, 'tanggal' => $d['tanggal']];
        if (empty($d['isi'])) {
            DB::table('catatan_jadwal')->where($kunci)->delete();
        } else {
            DB::table('catatan_jadwal')->updateOrInsert($kunci, ['isi' => $d['isi']]);
        }
        return response()->json(['message' => 'Catatan disimpan.']);
    }

    public function rekap(Request $request): JsonResponse
    {
        $p = $this->profilGuru($request, false);
        $sesi = DB::table('jadwal_kelas as j')
            ->join('batch_kelas as b', 'b.id_batch', '=', 'j.id_batch')
            ->join('opsi_kelas as o', 'o.id_opsi', '=', 'b.id_opsi')
            ->join('kelas as k', 'k.id_kelas', '=', 'o.id_kelas')
            ->join('rincian_materi as m', 'm.id_materi', '=', 'j.id_materi')
            ->leftJoin('pembayaran_honor_pengajar as h', 'h.id_jadwal', '=', 'j.id_jadwal')
            ->where('j.id_pengajar_efektif', $p->id_pengajar)->where('j.status_jadwal', 'selesai')
            ->orderByDesc('j.tanggal_kelas')->orderByDesc('j.waktu_mulai')
            ->get(['j.id_jadwal', 'j.id_batch', 'j.tanggal_kelas', 'k.nama_kelas', 'm.topik', 'h.jumlah_honor', 'h.status_pembayaran']);
        $peserta = $this->pesertaPerBatch($sesi->pluck('id_batch')->all());
        $sesi->each(fn ($r) => $r->peserta = $peserta->get($r->id_batch, collect())->values());

        return response()->json(['data' => $sesi]);
    }

    private function pesertaPerBatch(array $idBatch)
    {
        return DB::table('peserta_kelas as pk')
            ->join('pemesanan as pm', 'pm.id_pemesanan', '=', 'pk.id_pemesanan')
            ->whereIn('pm.id_batch', array_unique($idBatch))->whereIn('pm.status_pemesanan', ['aktif', 'selesai'])
            ->orderBy('pk.nama_peserta')
            ->get(['pm.id_batch', 'pk.id_peserta', 'pk.nama_peserta', 'pk.catatan_alergi'])
            ->groupBy('id_batch');
    }

    public function sesi(Request $request, int $id): JsonResponse
    {
        $j = $this->sesiMilik($request, $id);
        $peserta = DB::table('peserta_kelas as pk')
            ->join('pemesanan as pm', 'pm.id_pemesanan', '=', 'pk.id_pemesanan')
            ->leftJoin('kehadiran as kh', fn ($q) => $q->on('kh.id_peserta', '=', 'pk.id_peserta')->where('kh.id_jadwal', $id))
            ->leftJoin('perkembangan_peserta as pp', fn ($q) => $q->on('pp.id_peserta', '=', 'pk.id_peserta')->where('pp.id_jadwal', $id))
            ->where('pm.id_batch', $j->id_batch)->whereIn('pm.status_pemesanan', ['aktif', 'selesai'])
            ->orderBy('pk.nama_peserta')
            ->get(['pk.id_peserta', 'pk.nama_peserta', 'pk.catatan_alergi', 'kh.status_kehadiran', 'kh.keterangan',
                   'pp.deskripsi_perkembangan', 'pp.evaluasi', 'pp.nilai', 'pp.foto_hasil'])
            ->map(fn ($r) => tap($r, fn ($x) => $x->foto_hasil = Berkas::url($x->foto_hasil)));

        $materi = DB::table('rincian_materi')->where('id_materi', $j->id_materi)->first(['urutan_pertemuan', 'topik', 'produk_praktik', 'alat_bahan']);
        return response()->json(['data' => ['sesi' => $j, 'materi' => $materi, 'peserta' => $peserta]]);
    }

    public function kehadiran(Request $request, int $id): JsonResponse
    {
        $j = $this->sesiMilik($request, $id);
        $this->pastikanBisaDicatat($j);
        $d = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_peserta' => ['required', 'integer'],
            'items.*.status_kehadiran' => ['required', Rule::in(['hadir', 'izin', 'sakit', 'alpa', 'susulan'])],
            'items.*.keterangan' => ['nullable', 'string'],
        ]);
        DB::transaction(function () use ($d, $id) {
            foreach ($d['items'] as $i) {
                DB::table('kehadiran')->updateOrInsert(
                    ['id_jadwal' => $id, 'id_peserta' => $i['id_peserta']],
                    ['status_kehadiran' => $i['status_kehadiran'], 'keterangan' => $i['keterangan'] ?? null, 'waktu_pencatatan' => now()]
                );
            }
        });
        return response()->json(['message' => 'Kehadiran tersimpan.']);
    }

    public function progress(Request $request, int $id, int $idPeserta): JsonResponse
    {
        $j = $this->sesiMilik($request, $id);
        $this->pastikanBisaDicatat($j);
        $d = $request->validate([
            'deskripsi_perkembangan' => ['nullable', 'string'],
            'evaluasi' => ['nullable', 'string'],
            'nilai'    => ['nullable', 'integer', 'between:0,100'],
            'foto_hasil' => array_merge(['sometimes'], Berkas::GAMBAR),
        ]);
        $nilai = array_intersect_key($d, array_flip(['deskripsi_perkembangan', 'evaluasi', 'nilai']));
        if ($request->hasFile('foto_hasil')) {
            $nilai['foto_hasil'] = Berkas::simpan($request->file('foto_hasil'), 'hasil-praktik');
        }
        DB::table('perkembangan_peserta')->updateOrInsert(['id_jadwal' => $id, 'id_peserta' => $idPeserta], $nilai);
        return response()->json(['message' => 'Progress tersimpan.']);
    }

    public function selesai(Request $request, int $id): JsonResponse
    {
        $j = $this->sesiMilik($request, $id);
        if ($j->status_jadwal !== 'terjadwal') {
            return response()->json(['message' => 'Sesi ini tidak berstatus terjadwal.', 'kode' => 'STATUS_SALAH'], 409);
        }
        if ($j->tanggal_kelas > now()->toDateString()) {
            return response()->json(['message' => 'Sesi belum berlangsung.', 'kode' => 'BELUM_WAKTUNYA'], 422);
        }
        $belum = DB::table('peserta_kelas as pk')->join('pemesanan as pm', 'pm.id_pemesanan', '=', 'pk.id_pemesanan')
            ->where('pm.id_batch', $j->id_batch)->where('pm.status_pemesanan', 'aktif')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('kehadiran as kh')
                ->whereColumn('kh.id_peserta', 'pk.id_peserta')->where('kh.id_jadwal', $id))
            ->count();
        if ($belum > 0) {
            return response()->json(['message' => "Kehadiran $belum peserta belum dicatat.", 'kode' => 'KEHADIRAN_BELUM_LENGKAP'], 422);
        }
        DB::table('jadwal_kelas')->where('id_jadwal', $id)->update(['status_jadwal' => 'selesai']);
        return response()->json(['message' => 'Sesi ditandai selesai. Honor sesi ini masuk antrean admin.']);
    }

    public function berhalangan(Request $request, int $id): JsonResponse
    {
        $j = $this->sesiMilik($request, $id);
        if ($j->status_jadwal !== 'terjadwal') {
            return response()->json(['message' => 'Hanya sesi terjadwal yang bisa dilaporkan.', 'kode' => 'STATUS_SALAH'], 409);
        }
        $d = $request->validate([
            'alasan' => ['required', 'string', 'max:1000'],
            'bukti'  => array_merge(['nullable'], Berkas::DOKUMEN),
        ]);
        if (DB::table('pengajuan_reschedule')->where('id_jadwal', $id)->where('jenis_pengaju', 'guru')->where('status_pengajuan', 'menunggu')->exists()) {
            return response()->json(['message' => 'Laporan untuk sesi ini sudah menunggu admin.', 'kode' => 'SUDAH_ADA'], 409);
        }
        $idPengajuan = DB::table('pengajuan_reschedule')->insertGetId([
            'id_jadwal' => $id, 'id_pengaju' => $request->user()->id_pengguna, 'jenis_pengaju' => 'guru',
            'alasan' => $d['alasan'], 'bukti_pendukung' => Berkas::simpan($request->file('bukti'), 'bukti-berhalangan'),
        ], 'id_pengajuan');
        return response()->json(['message' => 'Laporan terkirim ke admin.', 'id_pengajuan' => $idPengajuan], 201);
    }

    public function honor(Request $request): JsonResponse
    {
        $p = $this->profilGuru($request, false);
        $baris = DB::table('pembayaran_honor_pengajar as h')
            ->join('jadwal_kelas as j', 'j.id_jadwal', '=', 'h.id_jadwal')
            ->join('batch_kelas as b', 'b.id_batch', '=', 'j.id_batch')
            ->join('opsi_kelas as o', 'o.id_opsi', '=', 'b.id_opsi')
            ->join('kelas as k', 'k.id_kelas', '=', 'o.id_kelas')
            ->join('rincian_materi as m', 'm.id_materi', '=', 'j.id_materi')
            ->where('h.id_pengajar', $p->id_pengajar)
            ->orderByDesc('j.tanggal_kelas')
            ->get(['h.id_pembayaran_honor', 'h.jumlah_honor', 'h.status_pembayaran', 'h.nomor_referensi', 'h.tanggal_pembayaran',
                   'j.tanggal_kelas', 'k.nama_kelas', 'b.nama_batch', 'm.topik']);

        $ringkas = [];
        foreach (['menunggu', 'diproses', 'dibayar'] as $s) {
            $ringkas[$s] = (float) $baris->where('status_pembayaran', $s)->sum('jumlah_honor');
        }
        return response()->json(['data' => $baris, 'ringkasan' => $ringkas]);
    }

    private function sesiMilik(Request $request, int $id): object
    {
        $p = $this->profilGuru($request);
        $j = DB::table('jadwal_kelas')->where('id_jadwal', $id)->where('id_pengajar_efektif', $p->id_pengajar)->first();
        abort_if(! $j, 404, 'Sesi tidak ditemukan.');
        return $j;
    }

    private function pastikanBisaDicatat(object $j): void
    {
        abort_if(! in_array($j->status_jadwal, ['terjadwal', 'selesai'], true), 409, 'Sesi ini tidak bisa dicatat.');
    }
}
