<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('order_number')->default(1);
            $table->longText('question_text');
            $table->string('image_path', 500)->nullable();
            $table->timestamps();

            $table->index(['exam_id', 'order_number'], 'questions_exam_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
