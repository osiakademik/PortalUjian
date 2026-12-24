<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->text('instructions')->nullable();
            $table->string('event_slug', 150);
            $table->string('jenjang', 50);
            $table->string('bidang_lomba', 100);
            $table->unsignedSmallInteger('duration_minutes');
            $table->timestamp('start_at');
            $table->timestamp('end_at');
            $table->decimal('score_correct', 8, 2)->default(4.00);
            $table->decimal('score_wrong', 8, 2)->default(-1.00);
            $table->decimal('score_empty', 8, 2)->default(0.00);
            $table->boolean('shuffle_questions')->default(true);
            $table->boolean('shuffle_options')->default(true);
            $table->boolean('show_score')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['event_slug', 'jenjang', 'bidang_lomba', 'is_active'], 'exams_match_idx');
            $table->index(['start_at', 'end_at'], 'exams_schedule_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exams');
    }
};
