<?php

namespace App\Services;

use App\Models\Participant;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SystemHealth
{
    /**
     * @return array{overall: string, items: array<int, array{key: string, label: string, status: string, value: string, action: string}>}
     */
    public function check(): array
    {
        return Cache::remember('system:health_checks', 10, function (): array {
            $items = [];
            $now = now();

            // 1. Queue worker heartbeat
            $queueHb = Cache::get('system:queue_heartbeat_at');
            $queueHbCarbon = $queueHb ? Carbon::parse($queueHb) : null;
            $queueOk = $queueHbCarbon && $queueHbCarbon->diffInMinutes($now) <= 3 && $queueHbCarbon->lte($now->copy()->addMinute());
            $items[] = [
                'key' => 'queue_worker',
                'label' => 'Queue Worker',
                'status' => $queueOk ? 'pass' : 'warn',
                'value' => $queueHbCarbon ? $queueHbCarbon->timezone('Asia/Jakarta')->format('H:i:s').' WIB' : 'Belum terdeteksi',
                'action' => $queueOk ? 'Worker aktif.' : 'Pastikan `php artisan queue:work` berjalan di server.',
            ];

            // 2. Scheduler heartbeat
            $schedHb = Cache::get('system:scheduler_heartbeat_at');
            $schedHbCarbon = $schedHb ? Carbon::parse($schedHb) : null;
            $schedOk = $schedHbCarbon && $schedHbCarbon->diffInMinutes($now) <= 3 && $schedHbCarbon->lte($now->copy()->addMinute());
            $items[] = [
                'key' => 'scheduler',
                'label' => 'Scheduler (Cron)',
                'status' => $schedOk ? 'pass' : 'warn',
                'value' => $schedHbCarbon ? $schedHbCarbon->timezone('Asia/Jakarta')->format('H:i:s').' WIB' : 'Belum terdeteksi',
                'action' => $schedOk ? 'Scheduler aktif tiap menit.' : 'Pastikan cron `php artisan schedule:run` aktif tiap menit.',
            ];

            // 3. Failed jobs
            $failedJobs = (int) DB::table('failed_jobs')->count();
            $items[] = [
                'key' => 'failed_jobs',
                'label' => 'Failed Jobs',
                'status' => $failedJobs === 0 ? 'pass' : 'warn',
                'value' => (string) $failedJobs,
                'action' => $failedJobs === 0 ? 'Tidak ada job gagal.' : 'Jalankan `php artisan queue:failed` untuk memeriksa kegagalan.',
            ];

            // 4. Pending jobs
            $pendingJobs = (int) DB::table('jobs')->count();
            $maxPending = (int) config('osia.health.max_pending_jobs', 100);
            $items[] = [
                'key' => 'pending_jobs',
                'label' => 'Antrean Job Menunggu',
                'status' => $pendingJobs <= $maxPending ? 'pass' : 'warn',
                'value' => (string) $pendingJobs,
                'action' => $pendingJobs <= $maxPending ? 'Antrean normal.' : 'Antrean tinggi; tambah worker queue jika perlu.',
            ];

            // 5. Cache / Session / Queue drivers
            $isProd = app()->environment('production');
            $cacheDriver = (string) config('cache.default');
            $sessionDriver = (string) config('session.driver');
            $queueDriver = (string) config('queue.default');
            $weakDrivers = array_filter([
                in_array($cacheDriver, ['file', 'database'], true) ? "cache={$cacheDriver}" : null,
                in_array($sessionDriver, ['file', 'database'], true) ? "session={$sessionDriver}" : null,
                in_array($queueDriver, ['database', 'sync'], true) ? "queue={$queueDriver}" : null,
            ]);

            $items[] = [
                'key' => 'drivers',
                'label' => 'Driver Cache / Session / Queue',
                'status' => ($isProd && $weakDrivers !== []) ? 'warn' : 'pass',
                'value' => "{$cacheDriver} / {$sessionDriver} / {$queueDriver}",
                'action' => ($isProd && $weakDrivers !== [])
                    ? 'Disarankan menggunakan Redis di production ('.implode(', ', $weakDrivers).').'
                    : 'Konfigurasi driver sesuai environment.',
            ];

            // 6. APP_DEBUG
            $debugOn = (bool) config('app.debug');
            $items[] = [
                'key' => 'app_debug',
                'label' => 'APP_DEBUG',
                'status' => ($isProd && $debugOn) ? 'fail' : 'pass',
                'value' => $debugOn ? 'true' : 'false',
                'action' => ($isProd && $debugOn)
                    ? 'BAHAYA: Matikan APP_DEBUG=false di production!'
                    : 'Aman untuk environment '.config('app.env').'.',
            ];

            // 7. APP_ENV & Timezone
            $tz = (string) config('app.timezone');
            $tzOk = $tz === 'Asia/Jakarta';
            $items[] = [
                'key' => 'env_timezone',
                'label' => 'Environment & Zona Waktu',
                'status' => $tzOk ? 'pass' : 'fail',
                'value' => config('app.env')." / {$tz}",
                'action' => $tzOk ? 'Zona waktu sesuai (Asia/Jakarta).' : 'Ubah timezone aplikasi ke Asia/Jakarta.',
            ];

            // 8. Storage writable
            $writable = is_writable(storage_path()) && is_writable(storage_path('logs'));
            $items[] = [
                'key' => 'storage',
                'label' => 'Izin Tulis Storage',
                'status' => $writable ? 'pass' : 'fail',
                'value' => $writable ? 'Writable' : 'Read-only',
                'action' => $writable ? 'Direktori storage dapat ditulis.' : 'Perbaiki permission direktori storage/ dan storage/logs/.',
            ];

            // 9. Last participant sync
            $lastSync = Participant::query()->max('updated_at');
            $lastSyncCarbon = $lastSync ? Carbon::parse($lastSync) : null;
            $items[] = [
                'key' => 'last_sync',
                'label' => 'Sinkronisasi Peserta Terakhir',
                'status' => 'pass',
                'value' => $lastSyncCarbon ? $lastSyncCarbon->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB' : 'Belum ada data',
                'action' => 'Waktu pembaruan peserta terakhir.',
            ];

            $overall = 'pass';
            foreach ($items as $item) {
                if ($item['status'] === 'fail') {
                    $overall = 'fail';
                    break;
                }
                if ($item['status'] === 'warn') {
                    $overall = 'warn';
                }
            }

            return [
                'overall' => $overall,
                'items' => $items,
            ];
        });
    }
}
