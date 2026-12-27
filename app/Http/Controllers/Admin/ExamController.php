<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Services\AuditLogger;
use App\Services\ExamCacheService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
        Gate::authorize('manage-exams');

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
                'start_at' => now('Asia/Jakarta')->addHour()->startOfMinute(),
                'end_at' => now('Asia/Jakarta')->addHours(3)->startOfMinute(),
            ]),
            'isEdit' => false,
            'isLocked' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-exams');

        $data = $this->validateExam($request);
        $data['published_at'] = null;
        $exam = Exam::query()->create($data);
        $this->cacheService->invalidate($exam->id);

        AuditLogger::log('exam_created', $exam, [
            'title' => $exam->title,
            'event_slug' => $exam->event_slug,
            'jenjang' => $exam->jenjang,
            'bidang_lomba' => $exam->bidang_lomba,
        ]);

        $redirect = redirect()->route('admin.exams.questions.index', $exam)
            ->with('status', 'Ujian draft berhasil dibuat. Silakan tambahkan soal lalu publikasikan.');

        if ($warning = $this->findOverlapWarning($data)) {
            $redirect->with('warning', $warning);
        }

        return $redirect;
    }

    public function edit(Exam $exam): View
    {
        Gate::authorize('manage-exams');

        return view('admin.exams.form', [
            'exam' => $exam,
            'isEdit' => true,
            'isLocked' => $exam->isLocked(),
        ]);
    }

    public function update(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');

        if ($exam->isLocked()) {
            return $this->updateLockedExam($request, $exam);
        }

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

        $redirect = redirect()->route('admin.exams.index')
            ->with('status', 'Pengaturan ujian berhasil diperbarui.');

        if ($warning = $this->findOverlapWarning($data, $exam->id)) {
            $redirect->with('warning', $warning);
        }

        return $redirect;
    }

    public function destroy(Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');

        if ($exam->isLocked()) {
            abort(403, 'Ujian yang sudah terkunci tidak dapat dihapus.');
        }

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

    public function publish(Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');

        $errors = $exam->publishValidationErrors();
        if ($errors !== []) {
            return back()->withErrors(['publish' => $errors]);
        }

        $exam->update(['published_at' => now()]);
        $this->cacheService->warm($exam);

        AuditLogger::log('exam_published', $exam, [
            'title' => $exam->title,
            'published_at' => $exam->published_at?->toIso8601String(),
        ]);

        return back()->with('status', "Ujian \"{$exam->title}\" berhasil dipublikasikan.");
    }

    public function duplicate(Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');

        $copy = DB::transaction(function () use ($exam): Exam {
            $disk = Storage::disk('public');

            $newExam = $exam->replicate(['published_at', 'cache_warmed_at', 'cache_questions_count']);
            $newExam->title = $exam->title.' (Salinan)';
            $newExam->published_at = null;
            $newExam->cache_warmed_at = null;
            $newExam->cache_questions_count = null;
            $newExam->start_at = now('Asia/Jakarta')->addDay()->startOfHour();
            $newExam->end_at = now('Asia/Jakarta')->addDay()->addHours(2)->startOfHour();
            $newExam->save();

            $questions = $exam->questions()->with('options')->get();
            foreach ($questions as $question) {
                $copiedImage = null;
                if ($question->image_path && $disk->exists($question->image_path)) {
                    $ext = pathinfo($question->image_path, PATHINFO_EXTENSION) ?: 'png';
                    $copiedImage = 'questions/'.Str::uuid()->toString().'.'.$ext;
                    $disk->copy($question->image_path, $copiedImage);
                }

                $newQuestion = $newExam->questions()->create([
                    'order_number' => $question->order_number,
                    'question_text' => $question->question_text,
                    'image_path' => $copiedImage,
                ]);

                foreach ($question->options as $option) {
                    $copiedOptImg = null;
                    if ($option->image_path && $disk->exists($option->image_path)) {
                        $ext = pathinfo($option->image_path, PATHINFO_EXTENSION) ?: 'png';
                        $copiedOptImg = 'questions/'.Str::uuid()->toString().'.'.$ext;
                        $disk->copy($option->image_path, $copiedOptImg);
                    }

                    $newQuestion->options()->create([
                        'label' => $option->label,
                        'option_text' => $option->option_text,
                        'image_path' => $copiedOptImg,
                        'is_correct' => $option->is_correct,
                    ]);
                }
            }

            return $newExam;
        });

        AuditLogger::log('exam_duplicated', $copy, [
            'source_exam_id' => $exam->id,
            'title' => $copy->title,
        ]);

        return redirect()->route('admin.exams.edit', $copy)
            ->with('status', 'Ujian berhasil diduplikasi sebagai draft baru. Silakan atur jadwal ujian.');
    }

    public function toggleScore(Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');

        $old = (bool) $exam->show_score;
        if (! $old && ! $exam->isResultsFinalized()) {
            return back()->withErrors([
                'show_score' => 'Nilai hanya dapat ditampilkan ke peserta setelah hasil ujian difinalisasi.',
            ]);
        }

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
        Gate::authorize('manage-exams');

        $this->cacheService->warm($exam);

        AuditLogger::log('exam_cache_warmed', $exam, [
            'title' => $exam->title,
            'questions_count' => $exam->fresh()->cache_questions_count,
        ]);

        return back()->with('status', "Cache soal ujian \"{$exam->title}\" berhasil dipanaskan ({$exam->fresh()->cache_questions_count} soal).");
    }

    public function analysis(Exam $exam, Request $request): View
    {
        Gate::authorize('manage-exams');

        $sort = $request->string('sort', 'order')->toString();
        $cacheKey = "exam:{$exam->id}:analysis:{$sort}";

        $rows = Cache::remember($cacheKey, 60, function () use ($exam, $sort) {
            $submittedStatuses = ['submitted', 'auto_submitted', 'force_finished'];
            $totalSubmitted = DB::table('exam_sessions')
                ->where('exam_id', $exam->id)
                ->whereIn('status', $submittedStatuses)
                ->count();

            $stats = DB::table('questions as q')
                ->leftJoin('question_options as qo', function ($join): void {
                    $join->on('qo.question_id', '=', 'q.id')
                        ->where('qo.is_correct', '=', true);
                })
                ->leftJoin('exam_answers as ea', function ($join) use ($exam, $submittedStatuses): void {
                    $join->on('ea.question_id', '=', 'q.id')
                        ->whereExists(function ($sub) use ($exam, $submittedStatuses): void {
                            $sub->selectRaw('1')
                                ->from('exam_sessions as es')
                                ->whereColumn('es.id', 'ea.exam_session_id')
                                ->where('es.exam_id', $exam->id)
                                ->whereIn('es.status', $submittedStatuses);
                        });
                })
                ->where('q.exam_id', $exam->id)
                ->whereNull('q.deleted_at')
                ->groupBy('q.id', 'q.order_number', 'q.question_text', 'q.annulment_mode', 'qo.id')
                ->selectRaw('q.id, q.order_number, q.question_text, q.annulment_mode')
                ->selectRaw('SUM(CASE WHEN ea.question_option_id IS NOT NULL AND ea.question_option_id = qo.id THEN 1 ELSE 0 END) as correct_count')
                ->selectRaw('SUM(CASE WHEN ea.question_option_id IS NOT NULL AND (qo.id IS NULL OR ea.question_option_id != qo.id) THEN 1 ELSE 0 END) as wrong_count')
                ->orderBy('q.order_number')
                ->orderBy('q.id')
                ->get()
                ->map(function ($row) use ($totalSubmitted) {
                    $correct = (int) $row->correct_count;
                    $wrong = (int) $row->wrong_count;
                    $empty = max(0, $totalSubmitted - $correct - $wrong);
                    $percent = $totalSubmitted > 0 ? round(($correct / $totalSubmitted) * 100, 1) : 0.0;

                    $flag = null;
                    if ($totalSubmitted > 0) {
                        if ($percent < 20.0) {
                            $flag = 'too_hard';
                        } elseif ($percent > 90.0) {
                            $flag = 'too_easy';
                        }
                    }

                    return [
                        'id' => (int) $row->id,
                        'order_number' => (int) $row->order_number,
                        'question_text' => strip_tags((string) $row->question_text),
                        'annulment_mode' => $row->annulment_mode,
                        'correct_count' => $correct,
                        'wrong_count' => $wrong,
                        'empty_count' => $empty,
                        'correct_percent' => $percent,
                        'flag' => $flag,
                    ];
                });

            $sorted = match ($sort) {
                'percent_asc' => $stats->sortBy('correct_percent')->values(),
                'percent_desc' => $stats->sortByDesc('correct_percent')->values(),
                default => $stats->values(),
            };

            return [
                'total_submitted' => $totalSubmitted,
                'items' => $sorted->all(),
            ];
        });

        return view('admin.exams.analysis', [
            'exam' => $exam,
            'totalSubmitted' => $rows['total_submitted'],
            'items' => $rows['items'],
            'sort' => $sort,
        ]);
    }

    private function updateLockedExam(Request $request, Exam $exam): RedirectResponse
    {
        // Reject any attempt to mutate locked fields on server side.
        $lockedChecks = [
            'event_slug' => fn ($v) => (string) $v !== (string) $exam->event_slug,
            'jenjang' => fn ($v) => (string) $v !== (string) $exam->jenjang,
            'bidang_lomba' => fn ($v) => (string) $v !== (string) $exam->bidang_lomba,
            'duration_minutes' => fn ($v) => (int) $v !== (int) $exam->duration_minutes,
            'score_correct' => fn ($v) => abs((float) $v - (float) $exam->score_correct) > 0.001,
            'score_wrong' => fn ($v) => abs((float) $v - (float) $exam->score_wrong) > 0.001,
            'score_empty' => fn ($v) => abs((float) $v - (float) $exam->score_empty) > 0.001,
        ];

        foreach ($lockedChecks as $field => $isDifferent) {
            if ($request->has($field) && $isDifferent($request->input($field))) {
                abort(403, "Ujian terkunci: kolom {$field} tidak boleh diubah.");
            }
        }

        if ($request->has('start_at')) {
            $newStart = Carbon::parse((string) $request->input('start_at'), 'Asia/Jakarta');
            if ($newStart->ne($exam->start_at->copy()->timezone('Asia/Jakarta'))) {
                abort(403, 'Ujian terkunci: waktu mulai tidak boleh diubah.');
            }
        }

        if ($request->has('shuffle_questions_present') && $request->boolean('shuffle_questions') !== (bool) $exam->shuffle_questions) {
            abort(403, 'Ujian terkunci: pengaturan acak soal tidak boleh diubah.');
        }

        if ($request->has('shuffle_options_present') && $request->boolean('shuffle_options') !== (bool) $exam->shuffle_options) {
            abort(403, 'Ujian terkunci: pengaturan acak opsi tidak boleh diubah.');
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'instructions' => ['nullable', 'string'],
            'end_at' => ['nullable', 'date'],
            'extend_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $newEndAt = $exam->end_at->copy();
        $extended = false;
        if (! empty($validated['end_at'])) {
            $parsedEnd = Carbon::parse((string) $validated['end_at'], 'Asia/Jakarta');
            if ($parsedEnd->lt($exam->end_at->copy()->timezone('Asia/Jakarta'))) {
                return back()->withErrors(['end_at' => 'Waktu selesai ujian terkunci hanya boleh diperpanjang, tidak boleh dimajukan.']);
            }
            if ($parsedEnd->gt($exam->end_at->copy()->timezone('Asia/Jakarta'))) {
                if (trim((string) ($validated['extend_reason'] ?? '')) === '') {
                    return back()->withInput()->withErrors(['extend_reason' => 'Alasan perpanjangan waktu selesai wajib diisi.']);
                }
                $newEndAt = $parsedEnd;
                $extended = true;
            }
        }

        $oldValues = [
            'title' => $exam->title,
            'show_score' => (bool) $exam->show_score,
            'end_at' => $exam->end_at->toIso8601String(),
        ];

        $exam->update([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'instructions' => $validated['instructions'] ?? null,
            'show_score' => $request->has('show_score') ? $request->boolean('show_score') : $exam->show_score,
            'end_at' => $newEndAt,
        ]);

        AuditLogger::log($extended ? 'exam_time_extended' : 'exam_updated_locked', $exam, [
            'old' => $oldValues,
            'new' => [
                'title' => $exam->title,
                'show_score' => (bool) $exam->show_score,
                'end_at' => $exam->end_at->toIso8601String(),
            ],
            'reason' => $extended ? $validated['extend_reason'] : null,
        ]);

        return redirect()->route('admin.exams.index')
            ->with('status', $extended ? 'Waktu selesai ujian berhasil diperpanjang.' : 'Informasi ujian terkunci berhasil diperbarui.');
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
            'event_slug' => ['required', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'jenjang' => ['required', 'string', Rule::in(config('osia.exam.valid_jenjang', ['SD', 'SMP', 'SMA']))],
            'bidang_lomba' => ['required', 'string', Rule::in(config('osia.exam.valid_bidang', ['Matematika', 'Fisika']))],
            'duration_minutes' => [
                'required',
                'integer',
                'min:1',
                'max:600',
                function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    if (! $request->filled('start_at') || ! $request->filled('end_at')) {
                        return;
                    }
                    try {
                        $start = Carbon::parse((string) $request->input('start_at'), 'Asia/Jakarta');
                        $end = Carbon::parse((string) $request->input('end_at'), 'Asia/Jakarta');
                        if ($end->gt($start) && $start->diffInMinutes($end) < (int) $value) {
                            $fail('Durasi pengerjaan tidak boleh melebihi rentang waktu mulai sampai selesai.');
                        }
                    } catch (\Throwable) {
                        // Date format errors are handled by date rules.
                    }
                },
            ],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'score_correct' => ['required', 'numeric', 'gt:0', 'max:100'],
            'score_wrong' => ['required', 'numeric', 'between:-100,100'],
            'score_empty' => ['required', 'numeric', 'between:-100,100'],
        ], [
            'event_slug.regex' => 'Event slug hanya boleh huruf kecil, angka, dan tanda hubung (-).',
            'jenjang.in' => 'Jenjang tidak valid.',
            'bidang_lomba.in' => 'Bidang lomba tidak valid.',
            'duration_minutes.min' => 'Durasi pengerjaan harus lebih dari 0 menit.',
            'end_at.after' => 'Waktu selesai harus setelah waktu mulai.',
            'score_correct.gt' => 'Bobot skor benar harus lebih besar dari 0.',
        ]);

        $startAt = Carbon::parse((string) $validated['start_at'], 'Asia/Jakarta');
        $endAt = Carbon::parse((string) $validated['end_at'], 'Asia/Jakarta');

        if ($startAt->diffInMinutes($endAt) < (int) $validated['duration_minutes']) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'duration_minutes' => 'Durasi pengerjaan tidak boleh melebihi rentang waktu mulai sampai selesai.',
            ]);
        }

        $validated['start_at'] = $startAt;
        $validated['end_at'] = $endAt;
        $validated['shuffle_questions'] = $request->boolean('shuffle_questions');
        $validated['shuffle_options'] = $request->boolean('shuffle_options');
        $validated['show_score'] = $request->boolean('show_score');
        $validated['is_active'] = $request->boolean('is_active');

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function findOverlapWarning(array $data, ?int $ignoreExamId = null): ?string
    {
        $overlap = Exam::query()
            ->where('event_slug', $data['event_slug'])
            ->where('jenjang', $data['jenjang'])
            ->where('bidang_lomba', $data['bidang_lomba'])
            ->when($ignoreExamId !== null, fn ($q) => $q->where('id', '!=', $ignoreExamId))
            ->where('start_at', '<', $data['end_at'])
            ->where('end_at', '>', $data['start_at'])
            ->first(['id', 'title']);

        if (! $overlap) {
            return null;
        }

        return "Peringatan: Jadwal ujian ini tumpang tindih dengan ujian lain (\"{$overlap->title}\") pada event, jenjang, dan bidang yang sama.";
    }
}
