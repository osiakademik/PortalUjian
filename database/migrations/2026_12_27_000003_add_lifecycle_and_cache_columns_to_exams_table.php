<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table): void {
            $table->timestamp('published_at')->nullable()->after('is_active');
            $table->timestamp('cache_warmed_at')->nullable()->after('published_at');
            $table->unsignedInteger('cache_questions_count')->nullable()->after('cache_warmed_at');
        });

        // Backfill existing exams as already published so legacy data/tests remain accessible.
        DB::table('exams')
            ->whereNull('published_at')
            ->update(['published_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table): void {
            $table->dropColumn(['published_at', 'cache_warmed_at', 'cache_questions_count']);
        });
    }
};
