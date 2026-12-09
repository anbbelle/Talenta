<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Unggah berkas ke disk 'public' (jalankan: php artisan storage:link). */
class Berkas
{
    public const GAMBAR = ['image', 'max:4096'];
    public const DOKUMEN = ['file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'];
    public const CV = ['file', 'mimes:pdf,doc,docx', 'max:4096'];

    public static function simpan(?UploadedFile $berkas, string $folder): ?string
    {
        return $berkas ? $berkas->store($folder, 'public') : null;
    }

    /** Berkas privat (CV): disk 'local', tidak bisa diakses lewat URL publik. */
    public static function simpanPrivat(?UploadedFile $berkas, string $folder): ?string
    {
        return $berkas ? $berkas->store($folder, 'local') : null;
    }

    public static function url(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }
}
