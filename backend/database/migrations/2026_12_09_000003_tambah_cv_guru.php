<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Untuk database yang sudah dimigrasi sebelum kolom file_cv masuk ke 01_skema.sql.
// Aman dijalankan di database baru (IF NOT EXISTS).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE profil_pengajar ADD COLUMN IF NOT EXISTS file_cv varchar(255)');
    }

    public function down(): void
    {
        // Sengaja kosong: kolom ini bagian dari 01_skema.sql dan ikut dibongkar oleh 00_bongkar.sql.
    }
};
