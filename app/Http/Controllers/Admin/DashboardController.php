<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Participant;
use App\Services\ExamReadiness;
use App\Services\RankingService;
use App\Services\SystemHealth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly ExamReadiness $examReadiness,
        private readonly SystemHealth $systemHealth,
    ) {}

    public function index(): View|RedirectResponse
    {
        if (Auth::guard('web')->user()?->isPanitia()) {
            return redirect()->route('admin.monitoring');
        }

        Gate::authorize('manage-exams');

        $payload = $this->buildDashboardData();

        return view('admin.dashboard', $payload);
    }

    public function data(): JsonResponse
    {
        Gate::authorize('manage-exams');

        $payload = $this->buildDashboardData();

        return response()->json([
            'stats' => $payload['stats'],
            'health' => $payload['health'],
            'unmatched_count' => $payload['unmatchedCount'],
            'ongoing_exams' => $payload['ongoingExamsData'],
            'updated_at_wib' => $payload['updatedAtWib'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDashboardData(): array
    {
        $now = now('Asia/Jakarta');
        $onlineCutoff = $now->copy()->subSeconds((int) config('osia.monitoring.online_threshold_seconds', 30))->toDateTimeString();
        $unstableCutoff = $now->copy()->subSeconds((int) config('osia.monitoring.unstable_threshold_seconds', 90))->toDateTimeString();

        $allExams = Exam::query()
            ->withCount(['questions', 'sessions'])
            ->orderByDesc('created_at')
            ->get();

        $recentExams = $allExams->take(8);
        $ongoingExams = $allExams->filter(fn (Exam $e) => $e->isPublished() && $now->between($e->start_at, $e->end_at))->values();
        $upcomingExams = $allExams->filter(fn (Exam $e) => $e->isPublished() && $e->start_at->gt($now) && $e->start_at->lte($now->copy()->addDays(7)))->sortBy('start_at')->values();
        $recentlyFinishedExams = $allExams->filter(fn (Exam $e) => $e->isPublished() && $e->end_at->lt($now))->sortByDesc('end_at')->take(5)->values();

        $stats = Cache::remember('admin:dashboard:stats', 10, function () use ($allExams, $ongoingExams, $onlineCutoff, $unstableCutoff): array {
            $totalParticipants = Participant::query()->count();
            $activeExams = $allExams->where('is_active', true)->count();

            $sessAgg = DB::table('exam_sessions')
                ->selectRaw("SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_count")
                ->selectRaw("SUM(CASE WHEN status IN ('submitted', 'auto_submitted', 'force_finished') THEN 1 ELSE 0 END) as submitted_count")
                ->selectRaw("SUM(CASE WHEN status = 'in_progress' AND last_seen_at >= ? THEN 1 ELSE 0 END) as online_count", [$onlineCutoff])
                ->selectRaw("SUM(CASE WHEN status = 'in_progress' AND (last_seen_at IS NULL OR last_seen_at < ?) THEN 1 ELSE 0 END) as offline_count", [$unstableCutoff])
                ->first();

            $lockedSessions = Participant::query()
                ->whereNotNull('active_session_id')
                ->where('active_session_id', '!=', '')
                ->count();

            $ongoingNotStarted = 0;
            if ($ongoingExams->isNotEmpty()) {
                $ongoingIds = $ongoingExams->pluck('id')->all();
                $ongoingNotStarted = DB::table('participants as p')
                    ->whereExists(function ($q) use ($ongoingIds): void {
                        $q->selectRaw('1')
                            ->from('exams as e')
                            ->whereIn('e.id', $ongoingIds)
                            ->whereColumn('e.event_slug', 'p.event_slug')
                            ->whereRaw('LOWER(TRIM(e.jenjang)) = LOWER(TRIM(p.jenjang))')
                            ->whereRaw('LOWER(TRIM(e.bidang_lomba)) = LOWER(TRIM(p.bidang_lomba))');
                    })
                    ->whereNotExists(function ($q) use ($ongoingIds): void {
                        $q->selectRaw('1')
                            ->from('exam_sessions as es')
                            ->whereColumn('es.participant_id', 'p.id')
                            ->whereIn('es.exam_id', $ongoingIds);
                    })
                    ->count();
            }

            return [
                'total_participants' => $totalParticipants,
                'active_exams' => $activeExams,
                'in_progress_sessions' => (int) ($sessAgg->in_progress_count ?? 0),
                'submitted_sessions' => (int) ($sessAgg->submitted_count ?? 0),
                'online_now' => (int) ($sessAgg->online_count ?? 0),
                'offline_now' => (int) ($sessAgg->offline_count ?? 0),
                'locked_sessions' => $lockedSessions,
                'ongoing_not_started' => $ongoingNotStarted,
            ];
        });

        $ongoingExamStats = [];
        if ($ongoingExams->isNotEmpty()) {
            $perExamRows = DB::table('exam_sessions')
                ->whereIn('exam_id', $ongoingExams->pluck('id')->all())
                ->groupBy('exam_id')
                ->selectRaw('exam_id')
                ->selectRaw("SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_count")
                ->selectRaw("SUM(CASE WHEN status IN ('submitted', 'auto_submitted', 'force_finished') THEN 1 ELSE 0 END) as finished_count")
                ->selectRaw("SUM(CASE WHEN status = 'in_progress' AND last_seen_at >= ? THEN 1 ELSE 0 END) as online_count", [$onlineCutoff])
                ->selectRaw("SUM(CASE WHEN status = 'in_progress' AND (last_seen_at IS NULL OR last_seen_at < ?) THEN 1 ELSE 0 END) as offline_count", [$unstableCutoff])
                ->get()
                ->keyBy('exam_id');

            foreach ($ongoingExams as $oe) {
                $r = $perExamRows->get($oe->id);
                $ongoingExamStats[$oe->id] = [
                    'in_progress' => (int) ($r->in_progress_count ?? 0),
                    'finished' => (int) ($r->finished_count ?? 0),
                    'online' => (int) ($r->online_count ?? 0),
                    'offline' => (int) ($r->offline_count ?? 0),
                    'remaining_human' => RankingService::formatDuration(max(0, $oe->end_at->timestamp - $now->timestamp)),
                ];
            }
        }

        $readinessMap = [];
        foreach ($ongoingExams->merge($upcomingExams) as $ex) {
            $readinessMap[$ex->id] = $this->examReadiness->evaluate($ex);
        }

        $unmatchedCount = DB::table('participants as p')
            ->whereNotExists(function ($q): void {
                $q->selectRaw('1')
                    ->from('exams as e')
                    ->whereNotNull('e.published_at')
                    ->whereColumn('e.event_slug', 'p.event_slug')
                    ->whereRaw('LOWER(TRIM(e.jenjang)) = LOWER(TRIM(p.jenjang))')
                    ->whereRaw('LOWER(TRIM(e.bidang_lomba)) = LOWER(TRIM(p.bidang_lomba))');
            })
            ->count();

        $ongoingExamsData = $ongoingExams->map(fn (Exam $e) => [
            'id' => $e->id,
            'title' => $e->title,
            'stats' => $ongoingExamStats[$e->id] ?? ['in_progress' => 0, 'finished' => 0, 'online' => 0, 'offline' => 0, 'remaining_human' => '00:00:00'],
        ])->values()->all();

        return [
            'stats' => $stats,
            'recentExams' => $recentExams,
            'ongoingExams' => $ongoingExams,
            'upcomingExams' => $upcomingExams,
            'recentlyFinishedExams' => $recentlyFinishedExams,
            'ongoingExamStats' => $ongoingExamStats,
            'ongoingExamsData' => $ongoingExamsData,
            'readinessMap' => $readinessMap,
            'unmatchedCount' => $unmatchedCount,
            'health' => $this->systemHealth->check(),
            'updatedAtWib' => $now->format('H:i:s'),
        ];
    }
}
