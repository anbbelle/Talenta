<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {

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
