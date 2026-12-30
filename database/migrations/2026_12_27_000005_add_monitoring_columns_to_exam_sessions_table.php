<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_sessions', function (Blueprint $table): void {
            $table->timestamp('last_seen_at')->nullable()->after('submitted_at');
            $table->unsignedInteger('extra_seconds')->default(0)->after('last_seen_at');

            $table->index('participant_id', 'exam_sessions_participant_idx');
            $table->index('status', 'exam_sessions_status_idx');
            $table->index('last_seen_at', 'exam_sessions_last_seen_idx');
        });
    }

    public function down(): void
    {
        Schema::table('exam_sessions', function (Blueprint $table): void {
            $table->dropIndex('exam_sessions_participant_idx');
            $table->dropIndex('exam_sessions_status_idx');
            $table->dropIndex('exam_sessions_last_seen_idx');
            $table->dropColumn(['last_seen_at', 'extra_seconds']);
        });
    }
};
