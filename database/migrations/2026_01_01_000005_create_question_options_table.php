<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('label', 5);
            $table->text('option_text');
            $table->string('image_path', 500)->nullable();
            $table->boolean('is_correct')->default(false);
            $table->timestamps();

            $table->index(['question_id', 'label'], 'question_options_q_label_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_options');
    }
};
