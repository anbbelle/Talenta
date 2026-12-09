<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Skema Baking Class dijalankan dari file SQL apa adanya, karena EXCLUDE constraint,
 * kolom generated, trigger, dan view tidak bisa ditulis di Schema Builder.
 * Ubah skema dengan mengedit file di database/sql/, bukan dengan migration baru
 * yang menduplikasi isinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Bersihkan sisa objek lama: migrate:fresh tidak menghapus fungsi PostgreSQL.
        DB::unprepared(file_get_contents(database_path('sql/00_bongkar.sql')));

        foreach (['01_skema.sql', '02_fungsi_view_trigger.sql'] as $berkas) {
            DB::unprepared(file_get_contents(database_path('sql/' . $berkas)));
        }
    }

    public function down(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/00_bongkar.sql')));
    }
};
