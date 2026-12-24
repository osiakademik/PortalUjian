<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('external_id')->unique();
            $table->string('registration_code', 100)->index();
            $table->string('username', 100)->unique();
            $table->string('password_hash', 255);
            $table->string('name', 255);
            $table->string('jenjang', 50);
            $table->string('bidang_lomba', 100);
            $table->string('asal_sekolah', 255);
            $table->string('kabupaten_kota', 255);
            $table->string('event_slug', 150);
            $table->date('event_exam_date')->nullable();
            $table->string('active_session_id', 128)->nullable()->index();
            $table->timestamp('session_expires_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();

            $table->index(['event_slug', 'jenjang', 'bidang_lomba'], 'participants_event_category_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participants');
    }
};
