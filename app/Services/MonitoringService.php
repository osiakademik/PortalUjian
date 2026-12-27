<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class MonitoringService
{
    public function onlineThreshold(): int
    {
        return max(1, (int) config('osia.monitoring.online_threshold_seconds', 30));
    }

    public function unstableThreshold(): int
    {
        return max($this->onlineThreshold() + 1, (int) config('osia.monitoring.unstable_threshold_seconds', 90));
    }

    public function paginate(Request $request): LengthAwarePaginator
    {
        $perPage = in_array($request->integer('per_page'), [25, 50, 100], true)
            ? $request->integer('per_page')
            : 50;

        $query = $this->baseQuery($request)
            ->select([
                'p.id as participant_id',
                'p.name',
                'p.username',
                'p.registration_code',
                'p.jenjang',
                'p.bidang_lomba',
                'p.asal_sekolah',
                'p.kabupaten_kota',
                'p.event_slug',
                'p.active_session_id',
                'p.last_login_at',
                'es.id as session_id',
                'es.exam_id',
                'es.status as session_status',
                'es.started_at',
                'es.ends_at',
                'es.submitted_at',
                'es.last_seen_at',
                'es.extra_seconds',
                'e.title as exam_title',
            ])
            ->selectRaw('(SELECT COUNT(*) FROM exam_answers ea WHERE ea.exam_session_id = es.id) as answers_count')
            ->selectRaw('(SELECT COUNT(*) FROM questions q WHERE q.exam_id = es.exam_id AND q.deleted_at IS NULL) as questions_count');

        $this->applySorting($query, $request);

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @return array{total: int, not_started: int, in_progress: int, finished: int, online: int, offline: int, locked: int}
     */
    public function getSummary(Request $request): array
    {
        $filterHash = md5(json_encode($request->only([
            'q', 'exam_id', 'event_slug', 'jenjang', 'bidang_lomba',
            'asal_sekolah', 'kabupaten_kota', 'status', 'connection_status',
        ])));

        return Cache::remember("monitoring:summary:{$filterHash}", 5, function () use ($request): array {
            $now = now();
            $onlineCutoff = $now->copy()->subSeconds($this->onlineThreshold())->toDateTimeString();
            $unstableCutoff = $now->copy()->subSeconds($this->unstableThreshold())->toDateTimeString();

            $row = $this->baseQuery($request)
                ->selectRaw('COUNT(*) as total')
                ->selectRaw('SUM(CASE WHEN es.id IS NULL THEN 1 ELSE 0 END) as not_started')
                ->selectRaw("SUM(CASE WHEN es.status = 'in_progress' THEN 1 ELSE 0 END) as in_progress")
                ->selectRaw("SUM(CASE WHEN es.status IN ('submitted', 'auto_submitted', 'force_finished') THEN 1 ELSE 0 END) as finished")
                ->selectRaw("SUM(CASE WHEN es.status = 'in_progress' AND es.last_seen_at >= ? THEN 1 ELSE 0 END) as online_count", [$onlineCutoff])
                ->selectRaw("SUM(CASE WHEN es.status = 'in_progress' AND (es.last_seen_at IS NULL OR es.last_seen_at < ?) THEN 1 ELSE 0 END) as offline_count", [$unstableCutoff])
                ->selectRaw("SUM(CASE WHEN p.active_session_id IS NOT NULL AND p.active_session_id != '' THEN 1 ELSE 0 END) as locked_count")
                ->first();

            return [
                'total' => (int) ($row->total ?? 0),
                'not_started' => (int) ($row->not_started ?? 0),
                'in_progress' => (int) ($row->in_progress ?? 0),
                'finished' => (int) ($row->finished ?? 0),
                'online' => (int) ($row->online_count ?? 0),
                'offline' => (int) ($row->offline_count ?? 0),
                'locked' => (int) ($row->locked_count ?? 0),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function formatRow(object $row): array
    {
        $now = now();
        $hasLock = ! empty($row->active_session_id);
        $lastSeen = $row->last_seen_at ? Carbon::parse($row->last_seen_at) : null;
        $startedAt = $row->started_at ? Carbon::parse($row->started_at) : null;
        $endsAt = $row->ends_at ? Carbon::parse($row->ends_at) : null;
        $extraSeconds = (int) ($row->extra_seconds ?? 0);
        $effectiveEndsAt = $endsAt ? $endsAt->copy()->addSeconds($extraSeconds) : null;

        $remainingSeconds = null;
        if ($row->session_status === 'in_progress' && $effectiveEndsAt) {
            $remainingSeconds = max(0, $effectiveEndsAt->timestamp - $now->timestamp);
        }

        $connectionStatus = $this->resolveConnectionStatus($row->session_status, $lastSeen, $hasLock, $now);

        $lastSeenHuman = '-';
        if ($lastSeen) {
            $diff = max(0, $now->timestamp - $lastSeen->timestamp);
            if ($diff < 60) {
                $lastSeenHuman = "{$diff} detik lalu";
            } elseif ($diff < 3600) {
                $mins = intdiv($diff, 60);
                $lastSeenHuman = "{$mins} menit lalu";
            } else {
                $lastSeenHuman = $lastSeen->copy()->timezone('Asia/Jakarta')->format('d/m H:i').' WIB';
            }
        }

        $statusLabel = match ($row->session_status) {
            'in_progress' => 'Sedang Mengerjakan',
            'submitted' => 'Submitted',
            'auto_submitted' => 'Auto-Submitted',
            'force_finished' => 'Force Finished',
            default => 'Belum Mulai',
        };

        return [
            'participant_id' => (int) $row->participant_id,
            'session_id' => $row->session_id ? (int) $row->session_id : null,
            'name' => (string) $row->name,
            'username' => (string) $row->username,
            'registration_code' => (string) $row->registration_code,
            'jenjang' => (string) $row->jenjang,
            'bidang_lomba' => (string) $row->bidang_lomba,
            'asal_sekolah' => (string) $row->asal_sekolah,
            'kabupaten_kota' => (string) $row->kabupaten_kota,
            'event_slug' => (string) $row->event_slug,
            'has_lock' => $hasLock,
            'exam_id' => $row->exam_id ? (int) $row->exam_id : null,
            'exam_title' => $row->exam_title ? (string) $row->exam_title : null,
            'session_status' => $row->session_status ?: 'not_started',
            'status_label' => $statusLabel,
            'connection_status' => $connectionStatus,
            'answers_count' => (int) ($row->answers_count ?? 0),
            'questions_count' => (int) ($row->questions_count ?? 0),
            'remaining_seconds' => $remainingSeconds,
            'remaining_human' => $remainingSeconds !== null ? $this->formatSeconds($remainingSeconds) : '-',
            'extra_minutes' => intdiv($extraSeconds, 60),
            'last_seen_human' => $lastSeenHuman,
            'started_at_wib' => $startedAt ? $startedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB' : '-',
            'effective_ends_at_wib' => $effectiveEndsAt ? $effectiveEndsAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB' : '-',
        ];
    }

    public function baseQuery(Request $request): Builder
    {
        $examId = $request->filled('exam_id') ? $request->integer('exam_id') : null;

        $query = DB::table('participants as p')
            ->leftJoin('exam_sessions as es', function ($join) use ($examId): void {
                $join->on('es.participant_id', '=', 'p.id');
                if ($examId !== null) {
                    $join->where('es.exam_id', '=', $examId);
                } else {
                    $join->whereRaw('es.id = (SELECT MAX(es2.id) FROM exam_sessions es2 WHERE es2.participant_id = p.id)');
                }
            })
            ->leftJoin('exams as e', 'e.id', '=', 'es.exam_id');

        if ($request->filled('event_slug')) {
            $query->where('p.event_slug', $request->string('event_slug')->toString());
        }
        if ($request->filled('jenjang')) {
            $query->where('p.jenjang', $request->string('jenjang')->toString());
        }
        if ($request->filled('bidang_lomba')) {
            $query->where('p.bidang_lomba', $request->string('bidang_lomba')->toString());
        }
        if ($request->filled('asal_sekolah')) {
            $query->where('p.asal_sekolah', $request->string('asal_sekolah')->toString());
        }
        if ($request->filled('kabupaten_kota')) {
            $query->where('p.kabupaten_kota', $request->string('kabupaten_kota')->toString());
        }

        if ($request->filled('status')) {
            $status = $request->string('status')->toString();
            if ($status === 'not_started') {
                $query->whereNull('es.id');
            } else {
                $query->where('es.status', $status);
            }
        }

        if ($request->filled('connection_status')) {
            $conn = $request->string('connection_status')->toString();
            $onlineCutoff = now()->subSeconds($this->onlineThreshold())->toDateTimeString();
            $unstableCutoff = now()->subSeconds($this->unstableThreshold())->toDateTimeString();

            if ($conn === 'online') {
                $query->where('es.status', 'in_progress')
                    ->where('es.last_seen_at', '>=', $onlineCutoff);
            } elseif ($conn === 'unstable') {
                $query->where('es.status', 'in_progress')
                    ->where('es.last_seen_at', '<', $onlineCutoff)
                    ->where('es.last_seen_at', '>=', $unstableCutoff);
            } elseif ($conn === 'offline') {
                $query->where(function (Builder $q) use ($unstableCutoff): void {
                    $q->whereNull('es.id')
                        ->orWhere('es.status', '!=', 'in_progress')
                        ->orWhereNull('es.last_seen_at')
                        ->orWhere('es.last_seen_at', '<', $unstableCutoff);
                })->where(function (Builder $q): void {
                    $q->whereNull('p.active_session_id')->orWhere('p.active_session_id', '');
                });
            } elseif ($conn === 'locked') {
                $query->whereNotNull('p.active_session_id')->where('p.active_session_id', '!=', '');
            }
        }

        if ($request->filled('q')) {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $request->string('q')->toString());
            $term = "%{$escaped}%";
            $query->where(function (Builder $q) use ($term): void {
                $q->where('p.name', 'like', $term)
                    ->orWhere('p.username', 'like', $term)
                    ->orWhere('p.registration_code', 'like', $term)
                    ->orWhere('p.asal_sekolah', 'like', $term);
            });
        }

        return $query;
    }

    private function applySorting(Builder $query, Request $request): void
    {
        $sort = $request->string('sort', 'name')->toString();
        $dir = strtolower($request->string('dir', 'asc')->toString()) === 'desc' ? 'desc' : 'asc';

        match ($sort) {
            'progress' => $query->orderBy('answers_count', $dir)->orderBy('p.name'),
            'remaining_seconds' => $query->orderBy('es.ends_at', $dir)->orderBy('es.extra_seconds', $dir)->orderBy('p.name'),
            'last_seen_at' => $query->orderBy('es.last_seen_at', $dir)->orderBy('p.name'),
            default => $query->orderBy('p.name', $dir),
        };
    }

    private function resolveConnectionStatus(?string $sessionStatus, ?Carbon $lastSeen, bool $hasLock, Carbon $now): string
    {
        if ($sessionStatus === 'in_progress') {
            if ($lastSeen) {
                $diff = max(0, $now->timestamp - $lastSeen->timestamp);
                if ($diff <= $this->onlineThreshold()) {
                    return 'online';
                }
                if ($diff <= $this->unstableThreshold()) {
                    return 'unstable';
                }
            }

            return $hasLock ? 'locked' : 'offline';
        }

        return $hasLock ? 'locked' : 'offline';
    }

    private function formatSeconds(int $seconds): string
    {
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return sprintf('%02d:%02d:%02d', $h, $m, $s);
    }
}
