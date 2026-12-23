<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE profil_pengajar ADD COLUMN IF NOT EXISTS file_cv varchar(255)');
    }

    public function down(): void
    {

    }
};
