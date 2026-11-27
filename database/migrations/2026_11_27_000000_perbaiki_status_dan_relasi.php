<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** [tabel, kolom, tabel rujukan] : data yang masih dipakai tidak boleh ikut terhapus. */
    private array $relasi = [
        ['peminjamans', 'matkul_id', 'mata_kuliahs'],
        ['peminjamans', 'dokumenspo_id', 'dokumen_spos'],
        ['peminjamans', 'ruangan_id', 'ruangans'],
        ['mahasiswas', 'kelas_id', 'kelas'],
        ['peminjaman_details', 'barang_id', 'barangs'],
        ['pengembalian_details', 'barang_id', 'barangs'],
    ];

    public function up(): void
    {
        DB::statement("ALTER TABLE peminjamans MODIFY persetujuan ENUM('Belum Diserahkan', 'Diserahkan', 'Selesai', 'Dikembalikan') NOT NULL DEFAULT 'Belum Diserahkan'");
        DB::statement('ALTER TABLE keranjangs MODIFY tindakan_spo VARCHAR(255) NULL');
        $this->aturHapus('restrict');
    }

    public function down(): void
    {
        $this->aturHapus('cascade');
        DB::statement("UPDATE keranjangs SET tindakan_spo = '' WHERE tindakan_spo IS NULL");
        DB::statement('ALTER TABLE keranjangs MODIFY tindakan_spo VARCHAR(255) NOT NULL');
        DB::statement("UPDATE peminjamans SET persetujuan = 'Selesai' WHERE persetujuan = 'Dikembalikan'");
        DB::statement("ALTER TABLE peminjamans MODIFY persetujuan ENUM('Belum Diserahkan', 'Diserahkan', 'Selesai') NOT NULL DEFAULT 'Belum Diserahkan'");
    }

    private function aturHapus(string $aksi): void
    {
        foreach ($this->relasi as [$tabel, $kolom, $rujukan]) {
            Schema::table($tabel, function (Blueprint $table) use ($kolom) {
                $table->dropForeign([$kolom]);
            });
            Schema::table($tabel, function (Blueprint $table) use ($kolom, $rujukan, $aksi) {
                $table->foreign($kolom)->references('id')->on($rujukan)->onDelete($aksi);
            });
        }
    }
};
