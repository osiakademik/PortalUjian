<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ends_at');
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedInteger('correct_count')->default(0);
            $table->unsignedInteger('wrong_count')->default(0);
            $table->unsignedInteger('empty_count')->default(0);
            $table->decimal('score', 10, 2)->nullable();
            $table->string('status', 30)->default('in_progress');
            $table->unsignedBigInteger('seed');
            $table->timestamps();

            $table->unique(['exam_id', 'participant_id'], 'exam_sessions_exam_participant_unique');
            $table->index(['exam_id', 'status'], 'exam_sessions_exam_status_idx');
            $table->index(['exam_id', 'score'], 'exam_sessions_exam_score_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_sessions');
    }
};
