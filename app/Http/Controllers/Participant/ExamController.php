<?php

namespace App\Http\Controllers\Participant;

use App\Exceptions\ExamExpiredException;
use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Services\ExamCacheService;
use App\Services\ExamScoringService;
use App\Services\ExamShuffleService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ExamController extends Controller
{
    public function __construct(
        private readonly ExamCacheService $cacheService,
        private readonly ExamShuffleService $shuffleService,
        private readonly ExamScoringService $scoringService,
    ) {}

    public function start(Exam $exam): RedirectResponse
    {
        /** @var Participant $participant */
        $participant = Auth::guard('participant')->user();

        if (! $exam->is_active || ! $exam->isPublished() || ! $exam->matchesParticipant($participant)) {
            abort(403, 'Ujian ini tidak tersedia untuk akun Anda.');
        }

        $existing = ExamSession::query()
            ->where('exam_id', $exam->id)
            ->where('participant_id', $participant->id)
            ->first();

        if ($existing) {
            if ($existing->isInProgress() && ! $existing->isExpired()) {
                return redirect()->route('participant.exams.show', $existing);
            }

            return redirect()->route('participant.exams.result', $existing);
        }

        $now = now();
        if ($now->lt($exam->start_at)) {
            return redirect()->route('participant.dashboard')
                ->withErrors(['exam' => 'Ujian belum dimulai. Silakan tunggu sesuai jadwal.']);
        }

        if ($now->gt($exam->end_at)) {
            return redirect()->route('participant.dashboard')
                ->withErrors(['exam' => 'Jadwal ujian telah berakhir.']);
        }

        $calculatedEnd = $now->copy()->addMinutes($exam->duration_minutes);
        $endsAt = $calculatedEnd->gt($exam->end_at) ? $exam->end_at->copy() : $calculatedEnd;

        try {
            $session = ExamSession::query()->create([
                'exam_id' => $exam->id,
                'participant_id' => $participant->id,
                'started_at' => $now,
                'ends_at' => $endsAt,
                'last_seen_at' => $now,
                'extra_seconds' => 0,
                'status' => 'in_progress',
                'seed' => random_int(1, 2147483647),
            ]);
        } catch (QueryException) {
            $session = ExamSession::query()
                ->where('exam_id', $exam->id)
                ->where('participant_id', $participant->id)
                ->firstOrFail();
        }

        return redirect()->route('participant.exams.show', $session);
    }

    public function show(ExamSession $session): View|RedirectResponse
    {
        /** @var Participant $participant */
        $participant = Auth::guard('participant')->user();

        if ($session->participant_id !== $participant->id) {
            abort(403, 'Akses ditolak.');
        }

        if (! $session->isInProgress()) {
            return redirect()->route('participant.exams.result', $session);
        }

        if ($session->isExpired()) {
            $this->scoringService->finalizeSession($session, 'auto_submitted', enforceDeadline: false);

            return redirect()->route('participant.exams.result', $session);
        }

        $exam = $session->exam;
        $publicQuestions = $this->cacheService->getPublicQuestions($exam);
        $questions = $this->shuffleService->prepareForSession(
            $publicQuestions,
            $session->seed,
            $exam->shuffle_questions,
            $exam->shuffle_options,
        );

        $existingAnswers = ExamAnswer::query()
            ->where('exam_session_id', $session->id)
            ->get(['question_id', 'question_option_id', 'is_doubtful'])
            ->mapWithKeys(fn (ExamAnswer $answer) => [
                (string) $answer->question_id => [
                    'question_option_id' => $answer->question_option_id ? (int) $answer->question_option_id : null,
                    'is_doubtful' => (bool) $answer->is_doubtful,
                ],
            ])
            ->all();

        $bootstrap = [
            'sessionId' => (int) $session->id,
            'participantId' => (int) $participant->id,
            'serverNowMs' => now()->getTimestampMs(),
            'endsAtMs' => $session->effectiveEndsAt()->getTimestampMs(),
            'questions' => $questions,
            'answers' => $existingAnswers,
            'autosaveUrl' => route('participant.exams.answers', $session),
            'pingUrl' => route('participant.exams.ping', $session),
            'pingIntervalMs' => max(5, (int) config('osia.exam.ping_interval_seconds', 25)) * 1000,
            'submitUrl' => route('participant.exams.submit', $session),
            'resultUrl' => route('participant.exams.result', $session),
        ];

        return view('participant.exam-room', [
            'participant' => $participant,
            'exam' => $exam,
            'session' => $session,
            'bootstrap' => $bootstrap,
        ]);
    }

    public function saveAnswers(Request $request, ExamSession $session): JsonResponse
    {
        /** @var Participant $participant */
        $participant = Auth::guard('participant')->user();

        if ($session->participant_id !== $participant->id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        if (! $session->isInProgress() || $session->isExpired()) {
            return response()->json(['message' => 'Waktu ujian telah habis atau sesi sudah selesai.'], 422);
        }

        $exam = $session->exam;
        $validMap = $this->cacheService->getValidOptionMap($exam);

        $items = $request->has('answers') && is_array($request->input('answers'))
            ? $request->input('answers')
            : [[
                'question_id' => $request->input('question_id'),
                'question_option_id' => $request->input('question_option_id'),
                'is_doubtful' => $request->input('is_doubtful', false),
            ]];

        if (empty($items) || count($items) > 200) {
            return response()->json(['message' => 'Payload jawaban tidak valid.'], 422);
        }

        $now = now();
        $rowsByQuestion = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['question_id']) || ! is_numeric($item['question_id'])) {
                return response()->json(['message' => 'ID soal tidak valid.'], 422);
            }

            $questionId = (int) $item['question_id'];
            if (! isset($validMap[$questionId])) {
                return response()->json(['message' => 'Soal tidak ditemukan pada ujian ini.'], 422);
            }

            $rawOptionId = $item['question_option_id'] ?? null;
            $optionId = null;
            if ($rawOptionId !== null && $rawOptionId !== '') {
                if (! is_numeric($rawOptionId)) {
                    return response()->json(['message' => 'ID opsi tidak valid.'], 422);
                }

                $optionId = (int) $rawOptionId;
                if (! isset($validMap[$questionId][$optionId])) {
                    return response()->json(['message' => 'Opsi jawaban tidak cocok dengan soal.'], 422);
                }
            }

            $rowsByQuestion[$questionId] = [
                'exam_session_id' => $session->id,
                'question_id' => $questionId,
                'question_option_id' => $optionId,
                'is_doubtful' => filter_var($item['is_doubtful'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'updated_at' => $now,
            ];
        }

        $rows = array_values($rowsByQuestion);

        // Single lightweight upsert query without loading heavy Eloquent relations.
        DB::table('exam_answers')->upsert(
            $rows,
            ['exam_session_id', 'question_id'],
            ['question_option_id', 'is_doubtful', 'updated_at'],
        );

        Cache::put("participant_online:{$participant->id}", time(), 120);
        $session->touchLastSeenThrottled();

        return response()->json([
            'status' => 'ok',
            'saved' => count($rows),
            'server_now_ms' => $now->getTimestampMs(),
            'ends_at_ms' => $session->effectiveEndsAt()->getTimestampMs(),
        ]);
    }

    public function ping(ExamSession $session): JsonResponse
    {
        /** @var Participant $participant */
        $participant = Auth::guard('participant')->user();

        if ($session->participant_id !== $participant->id) {
            abort(404);
        }

        $session->touchLastSeenThrottled();

        return response()->json([
            'status' => $session->status,
            'ends_at_ms' => $session->effectiveEndsAt()->getTimestampMs(),
            'server_time_ms' => now()->getTimestampMs(),
            'is_finished' => $session->status !== 'in_progress',
            'result_url' => route('participant.exams.result', $session),
        ]);
    }

    public function submit(Request $request, ExamSession $session): JsonResponse|RedirectResponse|Response
    {
        /** @var Participant $participant */
        $participant = Auth::guard('participant')->user();

        if ($session->participant_id !== $participant->id) {
            abort(403, 'Akses ditolak.');
        }

        if (! $session->isInProgress()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Sesi ujian sudah selesai.',
                    'redirect' => route('participant.exams.result', $session),
                ], 422);
            }

            return redirect()->route('participant.exams.result', $session);
        }

        try {
            $this->scoringService->finalizeSession($session, 'submitted', enforceDeadline: true);
        } catch (ExamExpiredException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'redirect' => route('participant.exams.result', $session),
                ], 422);
            }

            return response($e->getMessage(), 422);
        }

        $redirectUrl = route('participant.exams.result', $session);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'submitted',
                'redirect' => $redirectUrl,
            ]);
        }

        return redirect($redirectUrl);
    }

    public function result(ExamSession $session): View|RedirectResponse
    {
        /** @var Participant $participant */
        $participant = Auth::guard('participant')->user();

        if ($session->participant_id !== $participant->id) {
            abort(403, 'Akses ditolak.');
        }

        if ($session->isInProgress()) {
            if ($session->isExpired()) {
                $session = $this->scoringService->finalizeSession($session, 'auto_submitted', enforceDeadline: false);
            } else {
                return redirect()->route('participant.exams.show', $session);
            }
        }

        $session->loadMissing('exam');
        $exam = $session->exam;
        $totalQuestions = $session->correct_count + $session->wrong_count + $session->empty_count;
        $answeredCount = $session->correct_count + $session->wrong_count;

        return view('participant.exam-result', [
            'participant' => $participant,
            'exam' => $exam,
            'session' => $session,
            'totalQuestions' => $totalQuestions,
            'answeredCount' => $answeredCount,
        ]);
    }
}
