<?php

namespace App\Console\Commands;

use App\Models\Exam;
use App\Services\ExamReadiness;
use App\Services\SystemHealth;
use Illuminate\Console\Command;

class PreflightCommand extends Command
{
    protected $signature = 'osia:preflight';

    protected $description = 'Memeriksa kesehatan sistem dan kesiapan seluruh ujian yang sudah dipublikasikan';

    public function handle(SystemHealth $systemHealth, ExamReadiness $examReadiness): int
    {
        $hasFailure = false;

        $this->info('=== KESEHATAN SISTEM ===');
        $health = $systemHealth->check();
        foreach ($health['items'] as $item) {
            $tag = strtoupper($item['status']);
            $this->line("[{$tag}] {$item['label']}: {$item['value']} — {$item['action']}");
            if ($item['status'] === 'fail') {
                $hasFailure = true;
            }
        }

        $this->newLine();
        $this->info('=== KESIAPAN UJIAN TERPUBLIKASI ===');
        $exams = Exam::query()->whereNotNull('published_at')->orderBy('start_at')->get();

        if ($exams->isEmpty()) {
            $this->line('Belum ada ujian yang dipublikasikan.');
        }

        foreach ($exams as $exam) {
            $res = $examReadiness->evaluate($exam);
            $tag = strtoupper($res['overall']);
            $this->line("[{$tag}] {$exam->title} (Lulus: {$res['counts']['pass']}, Peringatan: {$res['counts']['warn']}, Gagal: {$res['counts']['fail']})");
            foreach ($res['checks'] as $chk) {
                if ($chk['status'] !== 'pass') {
                    $cTag = strtoupper($chk['status']);
                    $this->line("   - [{$cTag}] {$chk['label']}: {$chk['message']}");
                }
            }
            if ($res['overall'] === 'fail') {
                $hasFailure = true;
            }
        }

        if ($hasFailure) {
            $this->error('Preflight GAGAL: ditemukan pemeriksaan dengan status FAIL.');

            return self::FAILURE;
        }

        $this->info('Preflight selesai tanpa kegagalan.');

        return self::SUCCESS;
    }
}
