<?php

namespace App\Console\Commands;

use App\Models\Exam;
use App\Models\Participant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class LoadTestCleanupCommand extends Command
{
    protected $signature = 'osia:loadtest:cleanup';

    protected $description = 'Menghapus semua data peserta, sesi, jawaban, dan ujian uji beban dengan aman dan idempoten';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Perintah osia:loadtest:cleanup DILARANG dijalankan di environment production.');

            return self::FAILURE;
        }

        $deletedParticipants = Participant::query()
            ->where('username', 'like', 'LT%')
            ->delete();

        $deletedExams = Exam::query()
            ->where('event_slug', 'osia-loadtest-2027')
            ->delete();

        if (Storage::disk('local')->exists('loadtest/credentials.csv')) {
            Storage::disk('local')->delete('loadtest/credentials.csv');
        }

        $this->info("Cleanup selesai: {$deletedParticipants} peserta LT dan {$deletedExams} ujian uji beban dihapus.");

        return self::SUCCESS;
    }
}
