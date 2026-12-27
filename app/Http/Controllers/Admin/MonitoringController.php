<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Services\AuditLogger;
use App\Services\ExamScoringService;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonitoringController extends Controller
{
    public function __construct(
        private readonly ExamScoringService $scoringService,
    ) {}

    public function index(Request $request): View
    {
        $perPage = $this->resolvePerPage($request);
        $sort = $request->string('sort', 'name')->toString();
        $dir = strtolower($request->string('dir', 'asc')->toString()) === 'desc' ? 'desc' : 'asc';

        $paginator = $this->buildMonitoringQuery($request, $sort, $dir)->paginate($perPage)->withQueryString();
        $rows = collect($paginator->items())->map(fn ($row) => $this->formatRow($row))->all();
        $summary = $this->computeSummary($request);

        return view('admin.monitoring', [
            'paginator' => $paginator,
            'rows' => $rows,
            'summary' => $summary,
            'exams' => Exam::query()->orderBy('title')->get(['id', 'title', 'event_slug', 'jenjang', 'bidang_lomba']),
            'events' => Participant::query()->distinct()->orderBy('event_slug')->pluck('event_slug'),
            'jenjangs' => Participant::query()->distinct()->orderBy('jenjang')->pluck('jenjang'),
            'bidangs' => Participant::query()->distinct()->orderBy('bidang_lomba')->pluck('bidang_lomba'),
            'schools' => Participant::query()->distinct()->orderBy('asal_sekolah')->pluck('asal_sekolah'),
            'cities' => Participant::query()->distinct()->orderBy('kabupaten_kota')->pluck('kabupaten_kota'),
            'perPage' => $perPage,
            'sort' => $sort,
            'dir' => $dir,
            'pollIntervalSeconds' => (int) config('osia.monitoring.poll_interval_seconds', 15),
            'maxExtraMinutes' => (int) config('osia.monitoring.max_extra_minutes', 60),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $perPage = $this->resolvePerPage($request);
        $sort = $request->string('sort', 'name')->toString();
        $dir = strtolower($request->string('dir', 'asc')->toString()) === 'desc' ? 'desc' : 'asc';

        $paginator = $this->buildMonitoringQuery($request, $sort, $dir)->paginate($perPage)->withQueryString();
        $rows = collect($paginator->items())->map(fn ($row) => $this->formatRow($row))->values()->all();

        return response()->json([
            'summary' => $this->computeSummary($request),
            'rows' => $rows,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
            ],
            'server_time_wib' => now('Asia/Jakarta')->format('H:i:s'),
        ]);
    }

    public function detail(Participant $participant): JsonResponse
    {
        $sessions = ExamSession::query()
            ->with('exam:id,title,event_slug,jenjang,bidang_lomba,duration_minutes')
            ->withCount(['answers' => fn ($q) => $q->whereNotNull('question_option_id')])
            ->where('participant_id', $participant->id)
            ->orderByDesc('id')
            ->get();

        $sessionIds = $sessions->pluck('id')->all();

        $logs = AuditLog::query()
            ->where(function ($q) use ($participant, $sessionIds): void {
                $q->where(function ($sub) use ($participant): void {
                    $sub->where('auditable_type', Participant::class)
                        ->where('auditable_id', $participant->id);
                });
                if ($sessionIds !== []) {
                    $q->orWhere(function ($sub) use ($sessionIds): void {
                        $sub->where('auditable_type', ExamSession::class)
                            ->whereIn('auditable_id', $sessionIds);
                    });
                }
            })
            ->whereIn('action', [
                'participant_session_reset',
                'session_force_finished',
                'session_time_extended',
                'monitoring_bulk_time_extended',
            ])
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['id', 'user_name', 'action', 'details', 'created_at'])
            ->map(fn (AuditLog $log) => [
                'action' => $log->action,
                'user_name' => $log->user_name,
                'reason' => $log->details['reason'] ?? null,
                'minutes' => $log->details['minutes'] ?? null,
                'created_at_wib' => $log->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB',
            ])
            ->all();

        return response()->json([
            'participant' => [
                'id' => $participant->id,
                'name' => $participant->name,
                'username' => $participant->username,
                'registration_code' => $participant->registration_code,
                'jenjang' => $participant->jenjang,
                'bidang_lomba' => $participant->bidang_lomba,
                'asal_sekolah' => $participant->asal_sekolah,
                'kabupaten_kota' => $participant->kabupaten_kota,
                'has_lock' => $participant->hasActiveSessionLock(),
                'last_login_wib' => $participant->last_login_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
            ],
            'sessions' => $sessions->map(function (ExamSession $s): array {
                $totalQ = $s->exam ? $s->exam->questions()->count() : 0;

                return [
                    'id' => $s->id,
                    'exam_title' => $s->exam?->title,
                    'status' => $s->status,
                    'connection' => $s->connectionStatus(),
                    'answers_count' => (int) $s->answers_count,
                    'total_questions' => $totalQ,
                    'extra_minutes' => (int) floor($s->extra_seconds / 60),
                    'remaining_formatted' => $this->formatSeconds($s->remainingSeconds()),
                    'started_at_wib' => $s->started_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
                    'effective_end_wib' => $s->effectiveEndsAt()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
                    'last_seen_wib' => $s->last_seen_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
                ];
            })->all(),
            'audit_logs' => $logs,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        Gate::authorize('export-results');

        $filters = $request->only([
            'q', 'exam_id', 'event_slug', 'jenjang', 'bidang_lomba',
            'asal_sekolah', 'kabupaten_kota', 'status', 'connection',
        ]);
        $sort = $request->string('sort', 'name')->toString();
        $dir = strtolower($request->string('dir', 'asc')->toString()) === 'desc' ? 'desc' : 'asc';

        AuditLogger::log('monitoring_exported', null, [
            'format' => 'csv',
            'filters' => $filters,
        ]);

        $filename = 'monitoring-peserta-osia-'.now('Asia/Jakarta')->format('Ymd-His').'.csv';
        $query = $this->buildMonitoringQuery($request, $sort, $dir);

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Nama Peserta',
                'Username',
                'Sekolah',
                'Kabupaten/Kota',
                'Ujian',
                'Status',
                'Koneksi',
                'Progres',
                'Sisa Waktu',
                'Terakhir Terlihat',
            ]);

            $query->chunk(200, function ($chunk) use ($handle): void {
                foreach ($chunk as $raw) {
                    $row = $this->formatRow($raw);
                    fputcsv($handle, [
                        $this->csvSafe($row['name']),
                        $this->csvSafe($row['username']),
                        $this->csvSafe($row['asal_sekolah']),
                        $this->csvSafe($row['kabupaten_kota']),
                        $this->csvSafe($row['exam_title'] ?? '-'),
                        $this->csvSafe($row['status_label']),
                        $this->csvSafe($row['connection_label']),
                        $this->csvSafe($row['progress_label']),
                        $this->csvSafe($row['remaining_formatted']),
                        $this->csvSafe($row['last_seen_human']),
                    ]);
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function resetSession(Request $request, Participant $participant): RedirectResponse
    {
        Gate::authorize('reset-participant-session');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'Alasan reset sesi wajib diisi.',
            'reason.min' => 'Alasan reset sesi minimal 5 karakter.',
        ]);

        $hasActiveLock = $participant->hasActiveSessionLock();
        $hasInProgress = $participant->examSessions()->where('status', 'in_progress')->exists();

        if (! $hasActiveLock && ! $hasInProgress) {
            return back()->withErrors(['reset' => 'Tidak ada sesi aktif atau terkunci untuk peserta ini.']);
        }

        $participant->update([
            'active_session_id' => null,
            'session_expires_at' => null,
        ]);
        Cache::forget("participant_session_lock:{$participant->id}");
        Cache::forget("participant_online:{$participant->id}");

        AuditLogger::log('participant_session_reset', $participant, [
            'username' => $participant->username,
            'name' => $participant->name,
            'reason' => $validated['reason'],
        ]);

        return back()->with('status', "Sesi login peserta {$participant->name} ({$participant->username}) berhasil direset.");
    }

    public function forceFinish(Request $request, ExamSession $session): RedirectResponse
    {
        Gate::authorize('force-finish-session');

        $session->loadMissing('participant');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'confirm_username' => ['required', 'string'],
        ], [
            'reason.required' => 'Alasan force finish wajib diisi.',
            'reason.min' => 'Alasan force finish minimal 5 karakter.',
            'confirm_username.required' => 'Ketik username peserta untuk konfirmasi.',
        ]);

        if (trim($validated['confirm_username']) !== (string) $session->participant?->username) {
            return back()->withErrors(['confirm_username' => 'Username konfirmasi tidak cocok dengan peserta.']);
        }

        $finalized = DB::transaction(function () use ($session): ?ExamSession {
            $locked = ExamSession::query()->whereKey($session->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'in_progress') {
                return null;
            }

            return $this->scoringService->finalizeSession($locked, 'force_finished', enforceDeadline: false);
        });

        if (! $finalized) {
            return back()->withErrors(['force_finish' => 'Sesi ujian sudah selesai dan tidak dapat di-force finish lagi.']);
        }

        AuditLogger::log('session_force_finished', $finalized, [
            'exam_id' => $finalized->exam_id,
            'participant_id' => $finalized->participant_id,
            'username' => $session->participant?->username,
            'reason' => $validated['reason'],
            'changes' => [
                'status' => ['old' => 'in_progress', 'new' => 'force_finished'],
            ],
        ]);

        return back()->with('status', 'Sesi ujian peserta berhasil di-force finish dan dinilai.');
    }

    public function extendTime(Request $request, ExamSession $session): RedirectResponse
    {
        Gate::authorize('extend-session-time');

        $maxMinutes = max(1, (int) config('osia.monitoring.max_extra_minutes', 60));

        $validated = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', "max:{$maxMinutes}"],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'minutes.max' => "Tambahan waktu maksimal {$maxMinutes} menit.",
            'reason.required' => 'Alasan penambahan waktu wajib diisi.',
            'reason.min' => 'Alasan penambahan waktu minimal 5 karakter.',
        ]);

        if ($session->status !== 'in_progress') {
            return back()->withErrors(['extend_time' => 'Tambah waktu hanya berlaku untuk sesi yang sedang mengerjakan.']);
        }

        $addSeconds = (int) $validated['minutes'] * 60;
        ExamSession::query()
            ->whereKey($session->id)
            ->where('status', 'in_progress')
            ->increment('extra_seconds', $addSeconds);

        AuditLogger::log('session_time_extended', $session, [
            'exam_id' => $session->exam_id,
            'participant_id' => $session->participant_id,
            'minutes' => (int) $validated['minutes'],
            'reason' => $validated['reason'],
        ]);

        return back()->with('status', "Waktu ujian peserta berhasil ditambah {$validated['minutes']} menit.");
    }

    public function bulkExtendTime(Request $request): RedirectResponse
    {
        Gate::authorize('extend-session-time');

        $maxMinutes = max(1, (int) config('osia.monitoring.max_extra_minutes', 60));

        $validated = $request->validate([
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')],
            'minutes' => ['required', 'integer', 'min:1', "max:{$maxMinutes}"],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'asal_sekolah' => ['nullable', 'string', 'max:255'],
            'kabupaten_kota' => ['nullable', 'string', 'max:255'],
        ], [
            'exam_id.required' => 'Pilih ujian terlebih dahulu.',
            'minutes.max' => "Tambahan waktu maksimal {$maxMinutes} menit.",
            'reason.required' => 'Alasan penambahan waktu massal wajib diisi.',
            'reason.min' => 'Alasan minimal 5 karakter.',
        ]);

        $addSeconds = (int) $validated['minutes'] * 60;

        $query = ExamSession::query()
            ->where('exam_id', (int) $validated['exam_id'])
            ->where('status', 'in_progress');

        if (! empty($validated['asal_sekolah']) || ! empty($validated['kabupaten_kota'])) {
            $query->whereHas('participant', function ($pq) use ($validated): void {
                if (! empty($validated['asal_sekolah'])) {
                    $pq->where('asal_sekolah', $validated['asal_sekolah']);
                }
                if (! empty($validated['kabupaten_kota'])) {
                    $pq->where('kabupaten_kota', $validated['kabupaten_kota']);
                }
            });
        }

        $affected = 0;
        $query->orderBy('id')->chunkById(100, function ($sessions) use ($addSeconds, &$affected): void {
            $ids = $sessions->pluck('id')->all();
            $affected += ExamSession::query()->whereIn('id', $ids)->increment('extra_seconds', $addSeconds);
        });

        AuditLogger::log('monitoring_bulk_time_extended', null, [
            'exam_id' => (int) $validated['exam_id'],
            'filters' => array_filter([
                'asal_sekolah' => $validated['asal_sekolah'] ?? null,
                'kabupaten_kota' => $validated['kabupaten_kota'] ?? null,
            ]),
            'affected_count' => $affected,
            'minutes' => (int) $validated['minutes'],
            'reason' => $validated['reason'],
        ]);

        return back()->with('status', "Berhasil menambah {$validated['minutes']} menit untuk {$affected} peserta yang sedang mengerjakan.");
    }

    private function buildMonitoringQuery(Request $request, string $sort, string $dir): Builder
    {
        $query = $this->baseJoinedQuery($request);

        $query->select([
            'participants.id as participant_id',
            'participants.name',
            'participants.username',
            'participants.registration_code',
            'participants.jenjang',
            'participants.bidang_lomba',
            'participants.asal_sekolah',
            'participants.kabupaten_kota',
            'participants.event_slug',
            'participants.active_session_id',
            'participants.session_expires_at',
            'es.id as session_id',
            'es.exam_id',
            'es.status as session_status',
            'es.started_at',
            'es.ends_at',
            'es.extra_seconds',
            'es.last_seen_at',
            'es.submitted_at',
            'ex.title as exam_title',
        ])
            ->selectRaw('(SELECT COUNT(*) FROM exam_answers ea WHERE ea.exam_session_id = es.id AND ea.question_option_id IS NOT NULL) as answers_count')
            ->selectRaw('(SELECT COUNT(*) FROM questions q WHERE q.exam_id = ex.id AND q.deleted_at IS NULL) as total_questions');

        match ($sort) {
            'progress' => $query->orderBy('answers_count', $dir)->orderBy('participants.name'),
            'remaining' => $query->orderBy('es.ends_at', $dir)->orderBy('es.extra_seconds', $dir)->orderBy('participants.name'),
            'last_seen' => $query->orderBy('es.last_seen_at', $dir)->orderBy('participants.name'),
            default => $query->orderBy('participants.name', $dir),
        };

        return $query;
    }

    /**
     * @return array<string, int>
     */
    private function computeSummary(Request $request): array
    {
        $filterKey = md5(json_encode($request->only([
            'q', 'exam_id', 'event_slug', 'jenjang', 'bidang_lomba',
            'asal_sekolah', 'kabupaten_kota', 'status', 'connection',
        ])));

        return Cache::remember("monitoring:summary:{$filterKey}", 5, function () use ($request): array {
            $now = now();
            $onlineCutoff = $now->copy()->subSeconds((int) config('osia.monitoring.online_threshold_seconds', 30));
            $unstableCutoff = $now->copy()->subSeconds((int) config('osia.monitoring.unstable_threshold_seconds', 90));

            $agg = $this->baseJoinedQuery($request)
                ->selectRaw('COUNT(*) as total')
                ->selectRaw('SUM(CASE WHEN es.id IS NULL THEN 1 ELSE 0 END) as not_started')
                ->selectRaw("SUM(CASE WHEN es.status = 'in_progress' THEN 1 ELSE 0 END) as in_progress")
                ->selectRaw("SUM(CASE WHEN es.status IN ('submitted', 'auto_submitted', 'force_finished') THEN 1 ELSE 0 END) as finished")
                ->selectRaw("SUM(CASE WHEN es.status = 'in_progress' AND es.last_seen_at > ? THEN 1 ELSE 0 END) as online_count", [$onlineCutoff])
                ->selectRaw("SUM(CASE WHEN es.status = 'in_progress' AND (es.last_seen_at IS NULL OR es.last_seen_at < ?) THEN 1 ELSE 0 END) as offline_count", [$unstableCutoff])
                ->selectRaw('SUM(CASE WHEN participants.active_session_id IS NOT NULL AND (participants.session_expires_at IS NULL OR participants.session_expires_at > ?) THEN 1 ELSE 0 END) as locked_count', [$now])
                ->first();

            return [
                'total' => (int) ($agg->total ?? 0),
                'not_started' => (int) ($agg->not_started ?? 0),
                'in_progress' => (int) ($agg->in_progress ?? 0),
                'finished' => (int) ($agg->finished ?? 0),
                'online' => (int) ($agg->online_count ?? 0),
                'offline' => (int) ($agg->offline_count ?? 0),
                'locked' => (int) ($agg->locked_count ?? 0),
            ];
        });
    }

    private function baseJoinedQuery(Request $request): Builder
    {
        $query = DB::table('participants');

        if ($request->filled('exam_id')) {
            $examId = $request->integer('exam_id');
            $query->leftJoin('exam_sessions as es', function ($join) use ($examId): void {
                $join->on('es.participant_id', '=', 'participants.id')
                    ->where('es.exam_id', '=', $examId);
            });
        } else {
            $query->leftJoin('exam_sessions as es', function ($join): void {
                $join->on('es.id', '=', DB::raw('(SELECT MAX(es2.id) FROM exam_sessions es2 WHERE es2.participant_id = participants.id)'));
            });
        }

        $query->leftJoin('exams as ex', 'ex.id', '=', 'es.exam_id');

        if ($request->filled('event_slug')) {
            $query->where('participants.event_slug', $request->string('event_slug')->toString());
        }
        if ($request->filled('jenjang')) {
            $query->where('participants.jenjang', $request->string('jenjang')->toString());
        }
        if ($request->filled('bidang_lomba')) {
            $query->where('participants.bidang_lomba', $request->string('bidang_lomba')->toString());
        }
        if ($request->filled('asal_sekolah')) {
            $query->where('participants.asal_sekolah', $request->string('asal_sekolah')->toString());
        }
        if ($request->filled('kabupaten_kota')) {
            $query->where('participants.kabupaten_kota', $request->string('kabupaten_kota')->toString());
        }
        if ($request->filled('status')) {
            $status = $request->string('status')->toString();
            if ($status === 'not_started') {
                $query->whereNull('es.id');
            } else {
                $query->where('es.status', $status);
            }
        }
        if ($request->filled('connection')) {
            $conn = $request->string('connection')->toString();
            $now = now();
            $onlineCutoff = $now->copy()->subSeconds((int) config('osia.monitoring.online_threshold_seconds', 30));
            $unstableCutoff = $now->copy()->subSeconds((int) config('osia.monitoring.unstable_threshold_seconds', 90));

            if ($conn === 'online') {
                $query->where('es.status', 'in_progress')->where('es.last_seen_at', '>', $onlineCutoff);
            } elseif ($conn === 'unstable') {
                $query->where('es.status', 'in_progress')
                    ->where('es.last_seen_at', '<=', $onlineCutoff)
                    ->where('es.last_seen_at', '>=', $unstableCutoff);
            } elseif ($conn === 'offline') {
                $query->where('es.status', 'in_progress')
                    ->where(function ($sub) use ($unstableCutoff): void {
                        $sub->whereNull('es.last_seen_at')->orWhere('es.last_seen_at', '<', $unstableCutoff);
                    });
            } elseif ($conn === 'locked') {
                $query->whereNotNull('participants.active_session_id')
                    ->where(function ($sub) use ($now): void {
                        $sub->whereNull('participants.session_expires_at')->orWhere('participants.session_expires_at', '>', $now);
                    });
            }
        }
        if ($request->filled('q')) {
            $escaped = addcslashes($request->string('q')->toString(), '%_\\');
            $term = '%'.$escaped.'%';
            $query->where(function ($q) use ($term): void {
                $q->where('participants.name', 'like', $term)
                    ->orWhere('participants.username', 'like', $term)
                    ->orWhere('participants.registration_code', 'like', $term)
                    ->orWhere('participants.asal_sekolah', 'like', $term);
            });
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRow(object $raw): array
    {
        $now = now();
        $hasLock = ! empty($raw->active_session_id)
            && ($raw->session_expires_at === null || Carbon::parse($raw->session_expires_at)->isFuture());

        $sessionStatus = $raw->session_status ?? 'not_started';
        $statusLabel = match ($sessionStatus) {
            'in_progress' => 'Sedang Mengerjakan',
            'submitted' => 'Submitted',
            'auto_submitted' => 'Auto-Submitted',
            'force_finished' => 'Force Finished',
            default => 'Belum Mulai',
        };

        $lastSeenAt = $raw->last_seen_at ? Carbon::parse($raw->last_seen_at) : null;
        $connection = 'none';
        $connectionLabel = '-';

        if ($sessionStatus === 'in_progress') {
            $onlineMax = (int) config('osia.monitoring.online_threshold_seconds', 30);
            $unstableMax = (int) config('osia.monitoring.unstable_threshold_seconds', 90);

            if (! $lastSeenAt) {
                $connection = 'offline';
                $connectionLabel = 'Offline';
            } else {
                $diffSec = max(0, (int) $lastSeenAt->diffInSeconds($now, false));
                if ($diffSec < $onlineMax) {
                    $connection = 'online';
                    $connectionLabel = 'Online';
                } elseif ($diffSec <= $unstableMax) {
                    $connection = 'unstable';
                    $connectionLabel = 'Tidak Stabil';
                } else {
                    $connection = 'offline';
                    $connectionLabel = 'Offline';
                }
            }
        } elseif ($hasLock) {
            $connection = 'locked';
            $connectionLabel = 'Sesi Terkunci';
        }

        $remainingSec = 0;
        if ($sessionStatus === 'in_progress' && $raw->ends_at) {
            $effectiveEnd = Carbon::parse($raw->ends_at)->addSeconds((int) ($raw->extra_seconds ?? 0));
            $remainingSec = max(0, (int) $now->diffInSeconds($effectiveEnd, false));
        }

        $answersCount = (int) ($raw->answers_count ?? 0);
        $totalQuestions = (int) ($raw->total_questions ?? 0);

        $lastSeenHuman = '-';
        if ($lastSeenAt) {
            $sec = max(0, (int) $lastSeenAt->diffInSeconds($now, false));
            $lastSeenHuman = $sec < 60
                ? "{$sec} detik lalu"
                : ($sec < 3600 ? floor($sec / 60).' menit lalu' : $lastSeenAt->timezone('Asia/Jakarta')->format('H:i:s').' WIB');
        }

        return [
            'participant_id' => (int) $raw->participant_id,
            'session_id' => $raw->session_id ? (int) $raw->session_id : null,
            'name' => (string) $raw->name,
            'username' => (string) $raw->username,
            'jenjang' => (string) $raw->jenjang,
            'bidang_lomba' => (string) $raw->bidang_lomba,
            'asal_sekolah' => (string) $raw->asal_sekolah,
            'kabupaten_kota' => (string) $raw->kabupaten_kota,
            'exam_title' => $raw->exam_title ? (string) $raw->exam_title : null,
            'session_status' => $sessionStatus,
            'status_label' => $statusLabel,
            'connection' => $connection,
            'connection_label' => $connectionLabel,
            'has_lock' => $hasLock,
            'answers_count' => $answersCount,
            'total_questions' => $totalQuestions,
            'progress_label' => $raw->session_id ? "{$answersCount} / {$totalQuestions}" : '-',
            'remaining_seconds' => $remainingSec,
            'remaining_formatted' => $sessionStatus === 'in_progress' ? $this->formatSeconds($remainingSec) : '-',
            'extra_minutes' => (int) floor(((int) ($raw->extra_seconds ?? 0)) / 60),
            'last_seen_human' => $lastSeenHuman,
            'started_at_wib' => $raw->started_at ? Carbon::parse($raw->started_at)->timezone('Asia/Jakarta')->format('d/m H:i') : '-',
        ];
    }

    private function formatSeconds(int $seconds): string
    {
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return $h > 0 ? sprintf('%02d:%02d:%02d', $h, $m, $s) : sprintf('%02d:%02d', $m, $s);
    }

    private function resolvePerPage(Request $request): int
    {
        $perPage = $request->integer('per_page', 50);

        return in_array($perPage, [25, 50, 100], true) ? $perPage : 50;
    }

    private function csvSafe(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
