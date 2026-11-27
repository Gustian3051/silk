<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE peminjamans MODIFY persetujuan ENUM('Belum Diserahkan', 'Diserahkan', 'Selesai', 'Dikembalikan', 'Ditolak') NOT NULL DEFAULT 'Belum Diserahkan'");
    }

    public function down(): void
    {
        DB::statement("UPDATE peminjamans SET persetujuan = 'Selesai' WHERE persetujuan = 'Ditolak'");
        DB::statement("ALTER TABLE peminjamans MODIFY persetujuan ENUM('Belum Diserahkan', 'Diserahkan', 'Selesai', 'Dikembalikan') NOT NULL DEFAULT 'Belum Diserahkan'");
    }
};
