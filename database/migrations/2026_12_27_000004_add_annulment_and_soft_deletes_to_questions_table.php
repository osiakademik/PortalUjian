<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table): void {
            $table->string('annulment_mode', 32)->nullable()->after('image_path');
            $table->string('annulment_reason', 500)->nullable()->after('annulment_mode');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropColumn(['annulment_mode', 'annulment_reason']);
        });
    }
};
