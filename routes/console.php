<?php

use App\Jobs\QueueHeartbeatJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('exams:finalize-expired')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('exports:clean')->hourly()->withoutOverlapping()->onOneServer();
Schedule::call(function (): void {
    Cache::put('system:scheduler_heartbeat_at', now()->toIso8601String(), 600);
    QueueHeartbeatJob::dispatch();
})->name('system-heartbeat')->everyMinute()->withoutOverlapping();
