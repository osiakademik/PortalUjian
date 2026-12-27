<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Services\AuditLogger;
use App\Services\ExamScoringService;
use App\Services\MonitoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonitoringController extends Controller
{
    public function __construct(
        private readonly ExamScoringService $scoringService,
        private readonly MonitoringService $monitoringService,
    ) {}

    public function index(Request $request): View
    {
        $paginator = $this->monitoringService->paginate($request);
        $rows = collect($paginator->items())
            ->map(fn (object $row) => $this->monitoringService->formatRow($row))
            ->values()
            ->all();

        $summary = $this->monitoringService->getSummary($request);

        $exams = Exam::query()->orderBy('title')->get(['id', 'title', 'event_slug', 'jenjang', 'bidang_lomba']);
        $events = Participant::query()->distinct()->orderBy('event_slug')->pluck('event_slug');
        $jenjangs = Participant::query()->distinct()->orderBy('jenjang')->pluck('jenjang');
        $bidangs = Participant::query()->distinct()->orderBy('bidang_lomba')->pluck('bidang_lomba');
        $schools = Participant::query()->distinct()->orderBy('asal_sekolah')->pluck('asal_sekolah');
        $cities = Participant::query()->distinct()->orderBy('kabupaten_kota')->pluck('kabupaten_kota');

        return view('admin.monitoring', [
            'paginator' => $paginator,
            'rows' => $rows,
            'summary' => $summary,
            'exams' => $exams,
            'events' => $events,
            'jenjangs' => $jenjangs,
            'bidangs' => $bidangs,
            'schools' => $schools,
            'cities' => $cities,
            'updatedAtWib' => now('Asia/Jakarta')->format('H:i:s'),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $paginator = $this->monitoringService->paginate($request);
        $rows = collect($paginator->items())
            ->map(fn (object $row) => $this->monitoringService->formatRow($row))
            ->values()
            ->all();

        return response()->json([
            'rows' => $rows,
            'summary' => $this->monitoringService->getSummary($request),
            'updated_at_wib' => now('Asia/Jakarta')->format('H:i:s'),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
            ],
        ]);
    }

    public function detail(Participant $participant, Request $request): JsonResponse
    {
        $sessionQuery = $participant->examSessions()
            ->with('exam:id,title,event_slug,jenjang,bidang_lomba')
            ->withCount('answers')
            ->orderByDesc('id');

        if ($request->filled('exam_id')) {
            $sessionQuery->where('exam_id', $request->integer('exam_id'));
        }

        $session = $sessionQuery->first();

        $auditActions = [
            'participant_session_reset',
            'session_force_finished',
            'session_time_added',
            'bulk_time_added',
        ];

        $logs = AuditLog::query()
            ->whereIn('action', $auditActions)
            ->where(function ($q) use ($participant, $session): void {
                $q->where(function ($sub) use ($participant): void {
                    $sub->where('auditable_type', Participant::class)
                        ->where('auditable_id', $participant->id);
                });
                if ($session) {
                    $q->orWhere(function ($sub) use ($session): void {
                        $sub->where('auditable_type', ExamSession::class)
                            ->where('auditable_id', $session->id);
                    });
                }
            })
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['id', 'user_name', 'action', 'details', 'created_at'])
            ->map(fn (AuditLog $log) => [
                'action' => $log->action,
                'user_name' => $log->user_name ?? 'Admin',
                'reason' => $log->details['reason'] ?? null,
                'minutes' => $log->details['minutes'] ?? null,
                'created_at_wib' => $log->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB',
            ]);

        $isAdmin = Auth::guard('web')->user()?->isAdmin() ?? false;
        $participantData = [
            'id' => $participant->id,
            'name' => $participant->name,
            'username' => $participant->username,
            'registration_code' => $participant->registration_code,
            'jenjang' => $participant->jenjang,
            'bidang_lomba' => $participant->bidang_lomba,
            'asal_sekolah' => $participant->asal_sekolah,
            'kabupaten_kota' => $participant->kabupaten_kota,
            'has_lock' => ! empty($participant->active_session_id),
        ];

        if ($isAdmin) {
            $participantData['last_login_ip'] = $participant->last_login_ip;
            $participantData['last_login_at_wib'] = $participant->last_login_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB';
            $participantData['last_login_user_agent'] = $participant->last_login_user_agent;
        }

        return response()->json([
            'participant' => $participantData,
            'session' => $session ? [
                'id' => $session->id,
                'exam_title' => $session->exam?->title,
                'status' => $session->status,
                'answers_count' => (int) $session->answers_count,
                'started_at_wib' => $session->started_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB',
                'effective_ends_at_wib' => $session->effectiveEndsAt()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB',
                'extra_minutes' => intdiv((int) $session->extra_seconds, 60),
                'last_seen_wib' => $session->last_seen_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB',
            ] : null,
            'audit_logs' => $logs,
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

        if (empty($participant->active_session_id)) {
            return back()->with('status', "Sesi login peserta {$participant->name} ({$participant->username}) sudah terbuka (tidak terkunci).");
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

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'confirm_username' => ['required', 'string'],
        ], [
            'reason.required' => 'Alasan force finish wajib diisi.',
            'reason.min' => 'Alasan force finish minimal 5 karakter.',
            'confirm_username.required' => 'Ketik username peserta untuk konfirmasi.',
        ]);

        $session->loadMissing('participant');
        if ($validated['confirm_username'] !== $session->participant?->username) {
            return back()->withErrors([
                'confirm_username' => 'Username konfirmasi tidak sesuai dengan username peserta.',
            ]);
        }

        $alreadyFinished = false;
        DB::transaction(function () use ($session, $validated, &$alreadyFinished): void {
            /** @var ExamSession $locked */
            $locked = ExamSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'in_progress') {
                $alreadyFinished = true;

                return;
            }

            $this->scoringService->finalizeSession($locked, 'force_finished', enforceDeadline: false);

            AuditLogger::log('session_force_finished', $locked, [
                'exam_id' => $locked->exam_id,
                'participant_id' => $locked->participant_id,
                'reason' => $validated['reason'],
                'changes' => [
                    'status' => ['old' => 'in_progress', 'new' => 'force_finished'],
                ],
            ]);
        });

        if ($alreadyFinished) {
            return back()->withErrors(['session' => 'Sesi ujian sudah selesai dan tidak dapat di-force finish ulang.']);
        }

        return back()->with('status', 'Sesi ujian peserta berhasil di-force finish dan dinilai.');
    }

    public function addTime(Request $request, ExamSession $session): RedirectResponse
    {
        Gate::authorize('force-finish-session');

        $maxMinutes = max(1, (int) config('osia.monitoring.max_extra_minutes', 60));
        $validated = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', "max:{$maxMinutes}"],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'minutes.max' => "Tambah waktu maksimal {$maxMinutes} menit.",
            'reason.required' => 'Alasan tambah waktu wajib diisi.',
            'reason.min' => 'Alasan tambah waktu minimal 5 karakter.',
        ]);

        $notInProgress = false;
        DB::transaction(function () use ($session, $validated, &$notInProgress): void {
            $locked = ExamSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'in_progress') {
                $notInProgress = true;

                return;
            }

            $addedSeconds = ((int) $validated['minutes']) * 60;
            $locked->update([
                'extra_seconds' => ((int) $locked->extra_seconds) + $addedSeconds,
            ]);

            AuditLogger::log('session_time_added', $locked, [
                'exam_id' => $locked->exam_id,
                'participant_id' => $locked->participant_id,
                'minutes' => (int) $validated['minutes'],
                'extra_seconds_total' => (int) $locked->extra_seconds,
                'reason' => $validated['reason'],
            ]);
        });

        if ($notInProgress) {
            return back()->withErrors(['session' => 'Tambah waktu hanya dapat dilakukan untuk sesi yang sedang mengerjakan.']);
        }

        return back()->with('status', "Waktu peserta berhasil ditambah {$validated['minutes']} menit.");
    }

    public function bulkAddTime(Request $request): RedirectResponse
    {
        Gate::authorize('force-finish-session');

        $maxMinutes = max(1, (int) config('osia.monitoring.max_extra_minutes', 60));
        $validated = $request->validate([
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'minutes' => ['required', 'integer', 'min:1', "max:{$maxMinutes}"],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'asal_sekolah' => ['nullable', 'string', 'max:255'],
            'kabupaten_kota' => ['nullable', 'string', 'max:255'],
        ], [
            'minutes.max' => "Tambah waktu maksimal {$maxMinutes} menit.",
            'reason.required' => 'Alasan tambah waktu massal wajib diisi.',
            'reason.min' => 'Alasan tambah waktu massal minimal 5 karakter.',
        ]);

        $addedSeconds = ((int) $validated['minutes']) * 60;
        $affectedCount = 0;

        ExamSession::query()
            ->where('exam_id', (int) $validated['exam_id'])
            ->where('status', 'in_progress')
            ->whereHas('participant', function ($q) use ($validated): void {
                if (! empty($validated['asal_sekolah'])) {
                    $q->where('asal_sekolah', $validated['asal_sekolah']);
                }
                if (! empty($validated['kabupaten_kota'])) {
                    $q->where('kabupaten_kota', $validated['kabupaten_kota']);
                }
            })
            ->chunkById(100, function ($sessions) use ($addedSeconds, &$affectedCount): void {
                $ids = $sessions->pluck('id')->all();
                if ($ids !== []) {
                    ExamSession::query()
                        ->whereIn('id', $ids)
                        ->where('status', 'in_progress')
                        ->increment('extra_seconds', $addedSeconds);
                    $affectedCount += count($ids);
                }
            });

        AuditLogger::log('bulk_time_added', null, [
            'exam_id' => (int) $validated['exam_id'],
            'filters' => array_filter([
                'asal_sekolah' => $validated['asal_sekolah'] ?? null,
                'kabupaten_kota' => $validated['kabupaten_kota'] ?? null,
            ]),
            'affected_count' => $affectedCount,
            'minutes' => (int) $validated['minutes'],
            'reason' => $validated['reason'],
        ]);

        return back()->with('status', "Waktu berhasil ditambah {$validated['minutes']} menit untuk {$affectedCount} peserta yang sedang mengerjakan.");
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        Gate::authorize('export-results');

        $filters = $request->only([
            'q', 'exam_id', 'event_slug', 'jenjang', 'bidang_lomba',
            'asal_sekolah', 'kabupaten_kota', 'status', 'connection_status',
        ]);

        AuditLogger::log('monitoring_exported', null, [
            'format' => 'csv',
            'filters' => $filters,
        ]);

        $filename = 'monitoring-peserta-osia-'.now('Asia/Jakarta')->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($request): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Nama',
                'Username',
                'Sekolah',
                'Kabupaten/Kota',
                'Ujian',
                'Status',
                'Progres',
                'Sisa Waktu',
                'Terakhir Terlihat',
            ]);

            $query = $this->monitoringService->baseQuery($request)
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
                ->selectRaw('(SELECT COUNT(*) FROM questions q WHERE q.exam_id = es.exam_id AND q.deleted_at IS NULL) as questions_count')
                ->orderBy('p.id');

            $query->chunk(200, function ($rows) use ($handle): void {
                foreach ($rows as $row) {
                    $f = $this->monitoringService->formatRow($row);
                    fputcsv($handle, [
                        $this->escapeCsvCell($f['name']),
                        $this->escapeCsvCell($f['username']),
                        $this->escapeCsvCell($f['asal_sekolah']),
                        $this->escapeCsvCell($f['kabupaten_kota']),
                        $this->escapeCsvCell($f['exam_title'] ?? '-'),
                        $this->escapeCsvCell($f['status_label']),
                        $this->escapeCsvCell("{$f['answers_count']}/{$f['questions_count']}"),
                        $this->escapeCsvCell($f['remaining_human']),
                        $this->escapeCsvCell($f['last_seen_human']),
                    ]);
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function escapeCsvCell(?string $value): string
    {
        $val = (string) ($value ?? '');
        if ($val !== '' && in_array($val[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$val;
        }

        return $val;
    }
}
