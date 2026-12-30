<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table): void {
            $table->index('jenjang', 'participants_jenjang_idx');
            $table->index('bidang_lomba', 'participants_bidang_idx');
            $table->index('asal_sekolah', 'participants_sekolah_idx');
            $table->index('kabupaten_kota', 'participants_kabupaten_idx');
        });
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table): void {
            $table->dropIndex('participants_jenjang_idx');
            $table->dropIndex('participants_bidang_idx');
            $table->dropIndex('participants_sekolah_idx');
            $table->dropIndex('participants_kabupaten_idx');
        });
    }
};
