<?php

namespace App\Console\Commands;

use App\Models\ExportJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanExpiredExportsCommand extends Command
{
    protected $signature = 'exports:clean';

    protected $description = 'Menghapus file dan catatan ekspor PDF yang berumur lebih dari 24 jam';

    public function handle(): int
    {
        $cutoff = now()->subHours(24);
        $expired = ExportJob::query()->where('created_at', '<', $cutoff)->get();
        $deleted = 0;

        foreach ($expired as $job) {
            if ($job->path && Storage::disk('local')->exists($job->path)) {
                Storage::disk('local')->delete($job->path);
            }
            $job->delete();
            $deleted++;
        }

        $this->info("Berhasil membersihkan {$deleted} file ekspor kedaluwarsa.");

        return self::SUCCESS;
    }
}
