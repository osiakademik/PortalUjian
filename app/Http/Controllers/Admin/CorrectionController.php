<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RecalculateExamScores;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Question;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CorrectionController extends Controller
{
    public function index(Exam $exam, Request $request): View
    {
        Gate::authorize('manage-exams');

        $questions = $exam->questions()->with('options')->get();
        $selectedQuestion = null;
        $impact = null;

        if ($request->filled('question_id')) {
            $selectedQuestion = $questions->firstWhere('id', $request->integer('question_id'));

            if ($selectedQuestion) {
                $submittedIds = ExamSession::query()
                    ->where('exam_id', $exam->id)
                    ->whereIn('status', ['submitted', 'auto_submitted', 'force_finished'])
                    ->pluck('id');

                $oldCorrect = $selectedQuestion->options->firstWhere('is_correct', true);
                $answers = DB::table('exam_answers')
                    ->whereIn('exam_session_id', $submittedIds)
                    ->where('question_id', $selectedQuestion->id)
                    ->pluck('question_option_id', 'exam_session_id');

                $newOptionId = $request->filled('new_option_id') ? $request->integer('new_option_id') : null;
                $annulMode = $request->string('annulment_mode')->toString() ?: null;

                $gainCorrect = 0;
                $loseCorrect = 0;
                foreach ($submittedIds as $sid) {
                    $picked = $answers->get($sid);
                    $wasCorrect = $oldCorrect && $picked !== null && (int) $picked === (int) $oldCorrect->id;

                    $willBeCorrect = match ($annulMode) {
                        Question::ANNUL_ALL_CORRECT => true,
                        Question::ANNUL_EXCLUDE => false,
                        default => $newOptionId !== null && $picked !== null && (int) $picked === $newOptionId,
                    };

                    if (! $wasCorrect && $willBeCorrect) {
                        $gainCorrect++;
                    } elseif ($wasCorrect && ! $willBeCorrect) {
                        $loseCorrect++;
                    }
                }

                $impact = [
                    'total_submitted' => $submittedIds->count(),
                    'affected_count' => $gainCorrect + $loseCorrect,
                    'gain_correct' => $gainCorrect,
                    'lose_correct' => $loseCorrect,
                ];
            }
        }

        $recalcStatus = Cache::get("exam:{$exam->id}:recalculation_status");

        return view('admin.exams.corrections', [
            'exam' => $exam,
            'questions' => $questions,
            'selectedQuestion' => $selectedQuestion,
            'impact' => $impact,
            'recalcStatus' => $recalcStatus,
        ]);
    }

    public function updateKey(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isResultsFinalized(), 403, 'Hasil ujian sudah difinalisasi. Buka finalisasi terlebih dahulu sebelum koreksi kunci.');

        $validated = $request->validate([
            'question_id' => ['required', 'integer', Rule::exists('questions', 'id')->where('exam_id', $exam->id)],
            'correct_option_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'reason.required' => 'Alasan koreksi kunci wajib diisi.',
        ]);

        /** @var Question $question */
        $question = $exam->questions()->with('options')->findOrFail($validated['question_id']);
        $newOption = $question->options->firstWhere('id', (int) $validated['correct_option_id']);
        abort_unless($newOption !== null, 422, 'Opsi jawaban tidak valid untuk soal ini.');

        $oldOption = $question->options->firstWhere('is_correct', true);

        DB::transaction(function () use ($question, $newOption): void {
            $question->update([
                'annulment_mode' => null,
                'annulment_reason' => null,
            ]);
            $question->options()->update(['is_correct' => false]);
            $newOption->update(['is_correct' => true]);
        });

        $affectedSessions = ExamSession::query()
            ->where('exam_id', $exam->id)
            ->whereIn('status', ['submitted', 'auto_submitted', 'force_finished'])
            ->count();

        AuditLogger::log('exam_key_corrected', $question, [
            'exam_id' => $exam->id,
            'question_id' => $question->id,
            'old_correct_option_id' => $oldOption?->id,
            'new_correct_option_id' => $newOption->id,
            'reason' => $validated['reason'],
            'affected_sessions' => $affectedSessions,
        ]);

        RecalculateExamScores::dispatch($exam->id);

        return redirect()->route('admin.exams.corrections.index', ['exam' => $exam, 'question_id' => $question->id])
            ->with('status', "Kunci jawaban soal #{$question->order_number} diperbarui dan proses hitung ulang nilai ({$affectedSessions} peserta) telah dijalankan.");
    }

    public function annul(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isResultsFinalized(), 403, 'Hasil ujian sudah difinalisasi. Buka finalisasi terlebih dahulu sebelum anulir soal.');

        $validated = $request->validate([
            'question_id' => ['required', 'integer', Rule::exists('questions', 'id')->where('exam_id', $exam->id)],
            'annulment_mode' => ['required', 'string', Rule::in([Question::ANNUL_ALL_CORRECT, Question::ANNUL_EXCLUDE])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'reason.required' => 'Alasan anulir soal wajib diisi.',
        ]);

        /** @var Question $question */
        $question = $exam->questions()->findOrFail($validated['question_id']);
        $oldMode = $question->annulment_mode;

        $question->update([
            'annulment_mode' => $validated['annulment_mode'],
            'annulment_reason' => $validated['reason'],
        ]);

        $affectedSessions = ExamSession::query()
            ->where('exam_id', $exam->id)
            ->whereIn('status', ['submitted', 'auto_submitted', 'force_finished'])
            ->count();

        AuditLogger::log('question_annulled', $question, [
            'exam_id' => $exam->id,
            'question_id' => $question->id,
            'old_annulment_mode' => $oldMode,
            'new_annulment_mode' => $validated['annulment_mode'],
            'reason' => $validated['reason'],
            'affected_sessions' => $affectedSessions,
        ]);

        RecalculateExamScores::dispatch($exam->id);

        return redirect()->route('admin.exams.corrections.index', ['exam' => $exam, 'question_id' => $question->id])
            ->with('status', "Soal #{$question->order_number} berhasil dianulir ({$validated['annulment_mode']}) dan nilai peserta sedang dihitung ulang.");
    }
}
