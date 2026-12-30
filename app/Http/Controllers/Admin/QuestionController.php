<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Question;
use App\Services\AuditLogger;
use App\Services\ExamCacheService;
use App\Services\HtmlSanitizer;
use App\Services\ImageUploadValidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class QuestionController extends Controller
{
    public function __construct(
        private readonly ExamCacheService $cacheService,
    ) {}

    public function index(Exam $exam, Request $request): View
    {
        Gate::authorize('manage-exams');

        $query = $exam->questions()->with('options');

        if ($request->filled('q')) {
            $term = '%'.$request->string('q')->toString().'%';
            $query->where('question_text', 'like', $term);
        }

        $questions = $query->paginate(20)->withQueryString();

        return view('admin.questions.index', [
            'exam' => $exam,
            'questions' => $questions,
            'isLocked' => $exam->isLocked(),
        ]);
    }

    public function create(Exam $exam): View
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isLocked(), 403, 'Ujian sudah terkunci. Penambahan soal tidak diperbolehkan.');

        $nextOrder = ((int) $exam->questions()->max('order_number')) + 1;

        return view('admin.questions.form', [
            'exam' => $exam,
            'question' => new Question(['order_number' => $nextOrder]),
            'isEdit' => false,
            'labels' => ['A', 'B', 'C', 'D', 'E'],
        ]);
    }

    public function store(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isLocked(), 403, 'Ujian sudah terkunci. Penambahan soal tidak diperbolehkan.');

        $validated = $this->validateQuestion($request);
        $createdQuestion = null;

        DB::transaction(function () use ($request, $exam, $validated, &$createdQuestion): void {
            $imagePath = $request->hasFile('image')
                ? ImageUploadValidator::validateAndStore($request->file('image'), 'image', 'questions')
                : null;

            $createdQuestion = $exam->questions()->create([
                'order_number' => $validated['order_number'],
                'question_text' => $validated['question_text'],
                'image_path' => $imagePath,
            ]);

            $this->syncOptions($request, $createdQuestion, $validated);
        });

        $this->cacheService->invalidate($exam->id);

        AuditLogger::log('question_created', $createdQuestion, [
            'exam_id' => $exam->id,
            'order_number' => $validated['order_number'],
        ]);

        return redirect()->route('admin.exams.questions.index', $exam)
            ->with('status', 'Soal berhasil ditambahkan.');
    }

    public function edit(Exam $exam, Question $question): View
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isLocked(), 403, 'Ujian sudah terkunci. Pengubahan soal tidak diperbolehkan.');
        abort_unless($question->exam_id === $exam->id, 404);

        $question->load('options');

        return view('admin.questions.form', [
            'exam' => $exam,
            'question' => $question,
            'isEdit' => true,
            'labels' => ['A', 'B', 'C', 'D', 'E'],
        ]);
    }

    public function update(Request $request, Exam $exam, Question $question): RedirectResponse
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isLocked(), 403, 'Ujian sudah terkunci. Pengubahan soal tidak diperbolehkan.');
        abort_unless($question->exam_id === $exam->id, 404);

        $validated = $this->validateQuestion($request, $question);
        $oldOrder = $question->order_number;

        DB::transaction(function () use ($request, $question, $validated): void {
            $imagePath = $question->image_path;

            if ($request->boolean('remove_image') && $imagePath) {
                Storage::disk('public')->delete($imagePath);
                $imagePath = null;
            }

            if ($request->hasFile('image')) {
                $newPath = ImageUploadValidator::validateAndStore($request->file('image'), 'image', 'questions');
                if ($imagePath) {
                    Storage::disk('public')->delete($imagePath);
                }
                $imagePath = $newPath;
            }

            $question->update([
                'order_number' => $validated['order_number'],
                'question_text' => $validated['question_text'],
                'image_path' => $imagePath,
            ]);

            $this->syncOptions($request, $question, $validated);
        });

        $this->cacheService->invalidate($exam->id);

        AuditLogger::log('question_updated', $question, [
            'exam_id' => $exam->id,
            'changes' => [
                'order_number' => ['old' => $oldOrder, 'new' => $validated['order_number']],
            ],
        ]);

        return redirect()->route('admin.exams.questions.index', $exam)
            ->with('status', 'Soal berhasil diperbarui.');
    }

    public function destroy(Exam $exam, Question $question): RedirectResponse
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isLocked(), 403, 'Ujian sudah terkunci. Penghapusan soal tidak diperbolehkan.');
        abort_unless($question->exam_id === $exam->id, 404);

        $orderNumber = $question->order_number;
        $hasAnswers = $question->hasParticipantAnswers();

        if (! $hasAnswers) {
            if ($question->image_path) {
                Storage::disk('public')->delete($question->image_path);
            }
            foreach ($question->options as $option) {
                if ($option->image_path) {
                    Storage::disk('public')->delete($option->image_path);
                }
            }
        }

        $question->delete();
        $this->cacheService->invalidate($exam->id);

        AuditLogger::log('question_deleted', $question, [
            'exam_id' => $exam->id,
            'order_number' => $orderNumber,
            'soft_deleted' => true,
        ]);

        return redirect()->route('admin.exams.questions.index', $exam)
            ->with('status', 'Soal berhasil dihapus.');
    }

    public function forceDestroy(Exam $exam, int $questionId): RedirectResponse
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isLocked(), 403, 'Ujian sudah terkunci.');

        $question = Question::withTrashed()
            ->where('exam_id', $exam->id)
            ->findOrFail($questionId);

        if ($question->hasParticipantAnswers()) {
            abort(403, 'Soal yang sudah dijawab peserta tidak boleh dihapus permanen.');
        }

        if ($question->image_path) {
            Storage::disk('public')->delete($question->image_path);
        }
        foreach ($question->options as $option) {
            if ($option->image_path) {
                Storage::disk('public')->delete($option->image_path);
            }
        }

        $question->forceDelete();
        $this->cacheService->invalidate($exam->id);

        AuditLogger::log('question_force_deleted', $question, [
            'exam_id' => $exam->id,
            'question_id' => $questionId,
        ]);

        return back()->with('status', 'Soal dihapus permanen.');
    }

    public function reorder(Request $request, Exam $exam, Question $question): RedirectResponse
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isLocked(), 403, 'Ujian sudah terkunci. Urutan soal tidak boleh diubah.');
        abort_unless($question->exam_id === $exam->id, 404);

        $direction = $request->string('direction')->toString();
        if (! in_array($direction, ['up', 'down'], true)) {
            abort(422, 'Arah urutan tidak valid.');
        }

        $adjacent = $direction === 'up'
            ? $exam->questions()->where('order_number', '<', $question->order_number)->orderByDesc('order_number')->first()
            : $exam->questions()->where('order_number', '>', $question->order_number)->orderBy('order_number')->first();

        if ($adjacent) {
            $oldOrder = $question->order_number;
            $targetOrder = $adjacent->order_number;

            DB::transaction(function () use ($question, $adjacent, $oldOrder, $targetOrder): void {
                $question->update(['order_number' => $targetOrder]);
                $adjacent->update(['order_number' => $oldOrder]);
            });

            $this->cacheService->invalidate($exam->id);

            AuditLogger::log('question_reordered', $question, [
                'exam_id' => $exam->id,
                'direction' => $direction,
                'old_order' => $oldOrder,
                'new_order' => $targetOrder,
            ]);
        }

        return back()->with('status', 'Urutan soal diperbarui.');
    }

    public function duplicate(Exam $exam, Question $question): RedirectResponse
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isLocked(), 403, 'Ujian sudah terkunci. Duplikasi soal tidak diperbolehkan.');
        abort_unless($question->exam_id === $exam->id, 404);

        $question->load('options');
        $disk = Storage::disk('public');

        $copy = DB::transaction(function () use ($exam, $question, $disk): Question {
            $nextOrder = ((int) $exam->questions()->max('order_number')) + 1;
            $copiedImg = null;
            if ($question->image_path && $disk->exists($question->image_path)) {
                $ext = pathinfo($question->image_path, PATHINFO_EXTENSION) ?: 'png';
                $copiedImg = 'questions/'.Str::uuid()->toString().'.'.$ext;
                $disk->copy($question->image_path, $copiedImg);
            }

            $newQuestion = $exam->questions()->create([
                'order_number' => $nextOrder,
                'question_text' => $question->question_text,
                'image_path' => $copiedImg,
            ]);

            foreach ($question->options as $opt) {
                $copiedOptImg = null;
                if ($opt->image_path && $disk->exists($opt->image_path)) {
                    $ext = pathinfo($opt->image_path, PATHINFO_EXTENSION) ?: 'png';
                    $copiedOptImg = 'questions/'.Str::uuid()->toString().'.'.$ext;
                    $disk->copy($opt->image_path, $copiedOptImg);
                }
                $newQuestion->options()->create([
                    'label' => $opt->label,
                    'option_text' => $opt->option_text,
                    'image_path' => $copiedOptImg,
                    'is_correct' => $opt->is_correct,
                ]);
            }

            return $newQuestion;
        });

        $this->cacheService->invalidate($exam->id);

        AuditLogger::log('question_duplicated', $copy, [
            'exam_id' => $exam->id,
            'source_question_id' => $question->id,
        ]);

        return back()->with('status', "Soal #{$question->order_number} berhasil diduplikasi.");
    }

    public function bulkDestroy(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isLocked(), 403, 'Ujian sudah terkunci. Hapus massal tidak diperbolehkan.');

        $validated = $request->validate([
            'question_ids' => ['required', 'array', 'min:1'],
            'question_ids.*' => ['integer'],
        ], [
            'question_ids.required' => 'Pilih minimal satu soal untuk dihapus.',
        ]);

        $questions = $exam->questions()->with('options')->whereIn('id', $validated['question_ids'])->get();
        $deletedIds = [];

        foreach ($questions as $q) {
            if (! $q->hasParticipantAnswers()) {
                if ($q->image_path) {
                    Storage::disk('public')->delete($q->image_path);
                }
                foreach ($q->options as $opt) {
                    if ($opt->image_path) {
                        Storage::disk('public')->delete($opt->image_path);
                    }
                }
            }
            $deletedIds[] = $q->id;
            $q->delete();
        }

        $this->cacheService->invalidate($exam->id);

        AuditLogger::log('questions_bulk_deleted', $exam, [
            'exam_id' => $exam->id,
            'deleted_count' => count($deletedIds),
            'question_ids' => $deletedIds,
        ]);

        return back()->with('status', count($deletedIds).' soal berhasil dihapus.');
    }

    public function preview(Exam $exam, Request $request): View
    {
        Gate::authorize('manage-exams');

        $query = $exam->questions()->with('options');
        if ($request->filled('question_id')) {
            $query->where('id', $request->integer('question_id'));
        }

        return view('admin.questions.preview', [
            'exam' => $exam,
            'questions' => $query->get(),
            'showKey' => $request->boolean('show_key'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateQuestion(Request $request, ?Question $existingQuestion = null): array
    {
        $validated = $request->validate([
            'order_number' => ['required', 'integer', 'min:1'],
            'question_text' => ['required', 'string'],
            'image' => ['nullable', 'file', 'max:2048'],
            'options' => ['required', 'array', 'min:2', 'max:5'],
            'options.*.label' => ['required', 'string', 'in:A,B,C,D,E'],
            'options.*.option_text' => ['nullable', 'string'],
            'options.*.image' => ['nullable', 'file', 'max:2048'],
            'correct_label' => ['required', 'string', 'in:A,B,C,D,E'],
        ], [
            'question_text.required' => 'Teks soal wajib diisi.',
            'correct_label.required' => 'Pilih satu jawaban yang benar.',
        ]);

        $sanitizedQuestion = HtmlSanitizer::sanitize($validated['question_text']);
        if (trim(strip_tags($sanitizedQuestion)) === '') {
            throw ValidationException::withMessages([
                'question_text' => 'Teks soal tidak boleh kosong.',
            ]);
        }
        $validated['question_text'] = $sanitizedQuestion;

        $existingOptions = $existingQuestion ? $existingQuestion->options()->get()->keyBy('label') : collect();
        $validLabels = [];
        $seenOptionTexts = [];

        foreach ($validated['options'] as $idx => $opt) {
            $label = $opt['label'];
            $cleanText = HtmlSanitizer::sanitize($opt['option_text'] ?? '');
            $validated['options'][$idx]['option_text'] = $cleanText;

            $hasNewImage = $request->hasFile("options.{$idx}.image");
            $hasOldImage = (bool) $existingOptions->get($label)?->image_path;

            if ($cleanText === '' && ! $hasNewImage && ! $hasOldImage) {
                continue;
            }

            if ($cleanText !== '') {
                $normalized = mb_strtolower($cleanText);
                if (isset($seenOptionTexts[$normalized])) {
                    throw ValidationException::withMessages([
                        'options' => 'Teks opsi jawaban tidak boleh duplikat.',
                    ]);
                }
                $seenOptionTexts[$normalized] = true;
            }

            $validLabels[] = $label;
        }

        if (count($validLabels) < 2 || count($validLabels) > 5) {
            throw ValidationException::withMessages([
                'options' => 'Soal harus memiliki minimal 2 dan maksimal 5 opsi yang terisi.',
            ]);
        }

        if (! in_array($validated['correct_label'], $validLabels, true)) {
            throw ValidationException::withMessages([
                'correct_label' => 'Kunci jawaban harus merujuk pada salah satu opsi yang terisi.',
            ]);
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function syncOptions(Request $request, Question $question, array $validated): void
    {
        $existingOptions = $question->options()->get()->keyBy('label');
        $keptLabels = [];

        foreach ($validated['options'] as $index => $optData) {
            $label = $optData['label'];
            $text = trim((string) ($optData['option_text'] ?? ''));
            $uploadedImage = $request->file("options.{$index}.image");
            $existing = $existingOptions->get($label);

            if ($text === '' && ! $uploadedImage && ! $existing?->image_path) {
                continue;
            }

            $keptLabels[] = $label;
            $optionImagePath = $existing?->image_path;

            if ($uploadedImage) {
                $newOptImg = ImageUploadValidator::validateAndStore($uploadedImage, "options.{$index}.image", 'questions/options');
                if ($optionImagePath) {
                    Storage::disk('public')->delete($optionImagePath);
                }
                $optionImagePath = $newOptImg;
            }

            $question->options()->updateOrCreate(
                ['label' => $label],
                [
                    'option_text' => $text !== '' ? $text : '-',
                    'image_path' => $optionImagePath,
                    'is_correct' => $label === $validated['correct_label'],
                ],
            );
        }

        foreach ($existingOptions as $label => $oldOpt) {
            if (! in_array($label, $keptLabels, true)) {
                if ($oldOpt->image_path) {
                    Storage::disk('public')->delete($oldOpt->image_path);
                }
                $oldOpt->delete();
            }
        }
    }
}
