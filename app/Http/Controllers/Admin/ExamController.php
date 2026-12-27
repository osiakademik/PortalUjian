<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Services\AuditLogger;
use App\Services\ExamCacheService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ExamController extends Controller
{
    public function __construct(
        private readonly ExamCacheService $cacheService,
    ) {}

    public function index(Request $request): View
    {
        $query = Exam::query()->withCount(['questions', 'sessions']);

        if ($request->filled('event_slug')) {
            $query->where('event_slug', $request->string('event_slug')->toString());
        }

        if ($request->filled('jenjang')) {
            $query->where('jenjang', $request->string('jenjang')->toString());
        }

        if ($request->filled('bidang_lomba')) {
            $query->where('bidang_lomba', $request->string('bidang_lomba')->toString());
        }

        $exams = $query->orderByDesc('start_at')->paginate(15)->withQueryString();

        return view('admin.exams.index', [
            'exams' => $exams,
        ]);
    }

    public function create(): View
    {
        return view('admin.exams.form', [
            'exam' => new Exam([
                'duration_minutes' => 90,
                'score_correct' => 4.00,
                'score_wrong' => -1.00,
                'score_empty' => 0.00,
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'show_score' => false,
                'is_active' => true,
                'start_at' => now()->addHour()->startOfMinute(),
                'end_at' => now()->addHours(3)->startOfMinute(),
            ]),
            'isEdit' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-exams');

        $data = $this->validateExam($request);
        $exam = Exam::query()->create($data);
        $this->cacheService->invalidate($exam->id);

        AuditLogger::log('exam_created', $exam, [
            'title' => $exam->title,
            'event_slug' => $exam->event_slug,
            'jenjang' => $exam->jenjang,
            'bidang_lomba' => $exam->bidang_lomba,
        ]);

        return redirect()->route('admin.exams.questions.index', $exam)
            ->with('status', 'Ujian berhasil dibuat. Silakan tambahkan soal ke bank soal.');
    }

    public function edit(Exam $exam): View
    {
        return view('admin.exams.form', [
            'exam' => $exam,
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');

        $data = $this->validateExam($request);
        $original = $exam->getOriginal();
        $exam->update($data);
        $this->cacheService->invalidate($exam->id);

        $changes = [];
        foreach (array_keys($data) as $key) {
            if (($original[$key] ?? null) != $exam->{$key}) {
                $changes[$key] = [
                    'old' => $original[$key] ?? null,
                    'new' => $exam->{$key},
                ];
            }
        }

        AuditLogger::log('exam_updated', $exam, [
            'title' => $exam->title,
            'changes' => $changes,
        ]);

        return redirect()->route('admin.exams.index')
            ->with('status', 'Pengaturan ujian berhasil diperbarui.');
    }

    public function destroy(Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');

        $examId = $exam->id;
        $title = $exam->title;
        $eventSlug = $exam->event_slug;
        $exam->delete();
        $this->cacheService->invalidate($examId);

        AuditLogger::log('exam_deleted', $exam, [
            'title' => $title,
            'event_slug' => $eventSlug,
        ]);

        return redirect()->route('admin.exams.index')
            ->with('status', 'Ujian berhasil dihapus.');
    }

    public function toggleScore(Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');

        $old = (bool) $exam->show_score;
        $exam->update(['show_score' => ! $old]);

        AuditLogger::log('exam_score_toggled', $exam, [
            'title' => $exam->title,
            'changes' => [
                'show_score' => ['old' => $old, 'new' => (bool) $exam->show_score],
            ],
        ]);

        $message = $exam->show_score
            ? 'Tampilan nilai untuk peserta telah DIAKTIFKAN.'
            : 'Tampilan nilai untuk peserta telah DISEMBUNYIKAN.';

        return back()->with('status', $message);
    }

    public function warmCache(Exam $exam): RedirectResponse
    {
        $this->cacheService->warm($exam);

        return back()->with('status', "Cache soal ujian \"{$exam->title}\" berhasil diperbarui di Redis.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateExam(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'instructions' => ['nullable', 'string'],
            'event_slug' => ['required', 'string', 'max:150'],
            'jenjang' => ['required', 'string', 'max:50'],
            'bidang_lomba' => ['required', 'string', 'max:100'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:600'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'score_correct' => ['required', 'numeric', 'between:-100,100'],
            'score_wrong' => ['required', 'numeric', 'between:-100,100'],
            'score_empty' => ['required', 'numeric', 'between:-100,100'],
        ], [
            'end_at.after' => 'Waktu selesai harus setelah waktu mulai.',
        ]);

        $validated['shuffle_questions'] = $request->boolean('shuffle_questions');
        $validated['shuffle_options'] = $request->boolean('shuffle_options');
        $validated['show_score'] = $request->boolean('show_score');
        $validated['is_active'] = $request->boolean('is_active');

        return $validated;
    }
}
