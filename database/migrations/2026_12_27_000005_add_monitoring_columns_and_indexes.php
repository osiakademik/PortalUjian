<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_sessions', function (Blueprint $table): void {
            $table->unsignedInteger('extra_seconds')->default(0)->after('ends_at');
            $table->timestamp('last_seen_at')->nullable()->after('extra_seconds');

            $table->index('participant_id', 'exam_sessions_participant_id_idx');
            $table->index('status', 'exam_sessions_status_idx');
            $table->index('last_seen_at', 'exam_sessions_last_seen_at_idx');
        });

        Schema::table('participants', function (Blueprint $table): void {
            $table->index('jenjang', 'participants_jenjang_idx');
            $table->index('bidang_lomba', 'participants_bidang_idx');
            $table->index('asal_sekolah', 'participants_sekolah_idx');
            $table->index('kabupaten_kota', 'participants_kabupaten_idx');
        });
    }

    public function down(): void
    {
        Schema::table('exam_sessions', function (Blueprint $table): void {
            $table->dropIndex('exam_sessions_participant_id_idx');
            $table->dropIndex('exam_sessions_status_idx');
            $table->dropIndex('exam_sessions_last_seen_at_idx');
            $table->dropColumn(['extra_seconds', 'last_seen_at']);
        });

        Schema::table('participants', function (Blueprint $table): void {
            $table->dropIndex('participants_jenjang_idx');
            $table->dropIndex('participants_bidang_idx');
            $table->dropIndex('participants_sekolah_idx');
            $table->dropIndex('participants_kabupaten_idx');
        });
    }
};
