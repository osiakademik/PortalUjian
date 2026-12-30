<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table): void {
            $table->timestamp('results_finalized_at')->nullable()->after('cache_questions_count');
            $table->foreignId('results_finalized_by')->nullable()->after('results_finalized_at')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('exam_sessions', function (Blueprint $table): void {
            $table->unsignedInteger('final_rank')->nullable()->after('score');
            $table->index(['exam_id', 'status', 'score', 'submitted_at'], 'exam_sessions_ranking_idx');
        });
    }

    public function down(): void
    {
        Schema::table('exam_sessions', function (Blueprint $table): void {
            $table->dropIndex('exam_sessions_ranking_idx');
            $table->dropColumn('final_rank');
        });

        Schema::table('exams', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('results_finalized_by');
            $table->dropColumn('results_finalized_at');
        });
    }
};
