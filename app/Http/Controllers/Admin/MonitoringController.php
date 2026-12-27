<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Services\AuditLogger;
use App\Services\ExamScoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MonitoringController extends Controller
{
    public function __construct(
        private readonly ExamScoringService $scoringService,
    ) {}

    public function index(Request $request): View
    {
        $query = Participant::query()
            ->with(['examSessions' => function ($sessionQuery) use ($request) {
                $sessionQuery->with('exam:id,title,event_slug,jenjang,bidang_lomba,duration_minutes')
                    ->withCount('answers');
                if ($request->filled('exam_id')) {
                    $sessionQuery->where('exam_id', $request->integer('exam_id'));
                }
            }]);

        if ($request->filled('event_slug')) {
            $query->where('event_slug', $request->string('event_slug')->toString());
        }
        if ($request->filled('jenjang')) {
            $query->where('jenjang', $request->string('jenjang')->toString());
        }
        if ($request->filled('bidang_lomba')) {
            $query->where('bidang_lomba', $request->string('bidang_lomba')->toString());
        }
        if ($request->filled('status')) {
            $status = $request->string('status')->toString();
            if ($status === 'not_started') {
                $query->whereDoesntHave('examSessions', function ($q) use ($request) {
                    if ($request->filled('exam_id')) {
                        $q->where('exam_id', $request->integer('exam_id'));
                    }
                });
            } else {
                $query->whereHas('examSessions', function ($q) use ($status, $request) {
                    $q->where('status', $status);
                    if ($request->filled('exam_id')) {
                        $q->where('exam_id', $request->integer('exam_id'));
                    }
                });
            }
        }
        if ($request->filled('q')) {
            $term = '%'.$request->string('q')->toString().'%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('username', 'like', $term)
                    ->orWhere('registration_code', 'like', $term)
                    ->orWhere('asal_sekolah', 'like', $term);
            });
        }

        $participants = $query->orderBy('name')->paginate(25)->withQueryString();

        $onlineMap = [];
        foreach ($participants as $participant) {
            $onlineMap[$participant->id] = Cache::has("participant_online:{$participant->id}");
        }

        $exams = Exam::query()->orderBy('title')->get(['id', 'title', 'event_slug', 'jenjang', 'bidang_lomba']);
        $events = Participant::query()->distinct()->orderBy('event_slug')->pluck('event_slug');
        $jenjangs = Participant::query()->distinct()->orderBy('jenjang')->pluck('jenjang');
        $bidangs = Participant::query()->distinct()->orderBy('bidang_lomba')->pluck('bidang_lomba');

        return view('admin.monitoring', [
            'participants' => $participants,
            'onlineMap' => $onlineMap,
            'exams' => $exams,
            'events' => $events,
            'jenjangs' => $jenjangs,
            'bidangs' => $bidangs,
        ]);
    }

    public function resetSession(Participant $participant): RedirectResponse
    {
        Gate::authorize('reset-participant-session');

        $participant->update([
            'active_session_id' => null,
            'session_expires_at' => null,
        ]);
        Cache::forget("participant_session_lock:{$participant->id}");
        Cache::forget("participant_online:{$participant->id}");

        AuditLogger::log('participant_session_reset', $participant, [
            'username' => $participant->username,
            'name' => $participant->name,
        ]);

        return back()->with('status', "Sesi login peserta {$participant->name} ({$participant->username}) berhasil direset.");
    }

    public function forceFinish(ExamSession $session): RedirectResponse
    {
        Gate::authorize('force-finish-session');

        $oldStatus = $session->status;
        $this->scoringService->finalizeSession($session, 'force_finished', enforceDeadline: false);

        AuditLogger::log('session_force_finished', $session, [
            'exam_id' => $session->exam_id,
            'participant_id' => $session->participant_id,
            'changes' => [
                'status' => ['old' => $oldStatus, 'new' => 'force_finished'],
            ],
        ]);

        return back()->with('status', 'Sesi ujian peserta berhasil di-force finish dan dinilai.');
    }
}
