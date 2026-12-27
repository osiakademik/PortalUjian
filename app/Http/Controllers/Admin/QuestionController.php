<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Question;
use App\Services\AuditLogger;
use App\Services\ExamCacheService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class QuestionController extends Controller
{
    public function __construct(
        private readonly ExamCacheService $cacheService,
    ) {}

    public function index(Exam $exam): View
    {
        $questions = $exam->questions()->with('options')->get();

        return view('admin.questions.index', [
            'exam' => $exam,
            'questions' => $questions,
        ]);
    }

    public function create(Exam $exam): View
    {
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

        $validated = $this->validateQuestion($request);
        $createdQuestion = null;

        DB::transaction(function () use ($request, $exam, $validated, &$createdQuestion): void {
            $imagePath = $request->hasFile('image')
                ? $request->file('image')->store('questions', 'public')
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
            ->with('status', 'Soal berhasil ditambahkan dan cache Redis diinvalidasi.');
    }

    public function edit(Exam $exam, Question $question): View
    {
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
        abort_unless($question->exam_id === $exam->id, 404);
        $validated = $this->validateQuestion($request);
        $oldOrder = $question->order_number;

        DB::transaction(function () use ($request, $question, $validated): void {
            $imagePath = $question->image_path;

            if ($request->boolean('remove_image') && $imagePath) {
                Storage::disk('public')->delete($imagePath);
                $imagePath = null;
            }

            if ($request->hasFile('image')) {
                if ($imagePath) {
                    Storage::disk('public')->delete($imagePath);
                }
                $imagePath = $request->file('image')->store('questions', 'public');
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
            ->with('status', 'Soal berhasil diperbarui dan cache Redis diinvalidasi.');
    }

    public function destroy(Exam $exam, Question $question): RedirectResponse
    {
        Gate::authorize('manage-exams');
        abort_unless($question->exam_id === $exam->id, 404);

        if ($question->image_path) {
            Storage::disk('public')->delete($question->image_path);
        }

        foreach ($question->options as $option) {
            if ($option->image_path) {
                Storage::disk('public')->delete($option->image_path);
            }
        }

        $orderNumber = $question->order_number;
        $question->delete();
        $this->cacheService->invalidate($exam->id);

        AuditLogger::log('question_deleted', $question, [
            'exam_id' => $exam->id,
            'order_number' => $orderNumber,
        ]);

        return redirect()->route('admin.exams.questions.index', $exam)
            ->with('status', 'Soal berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateQuestion(Request $request): array
    {
        return $request->validate([
            'order_number' => ['required', 'integer', 'min:1'],
            'question_text' => ['required', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'options' => ['required', 'array', 'min:2', 'max:5'],
            'options.*.label' => ['required', 'string', 'in:A,B,C,D,E'],
            'options.*.option_text' => ['nullable', 'string'],
            'options.*.image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'correct_label' => ['required', 'string', 'in:A,B,C,D,E'],
        ], [
            'question_text.required' => 'Teks soal wajib diisi.',
            'correct_label.required' => 'Pilih satu jawaban yang benar.',
        ]);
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
                if ($optionImagePath) {
                    Storage::disk('public')->delete($optionImagePath);
                }
                $optionImagePath = $uploadedImage->store('question-options', 'public');
            }

            $question->options()->updateOrCreate(
                ['label' => $label],
                [
                    'option_text' => $text !== '' ? $text : '-',
                    'image_path' => $optionImagePath,
                    'is_correct' => $validated['correct_label'] === $label,
                ],
            );
        }

        if (! empty($keptLabels)) {
            $question->options()
                ->whereNotIn('label', $keptLabels)
                ->get()
                ->each(function ($removed): void {
                    if ($removed->image_path) {
                        Storage::disk('public')->delete($removed->image_path);
                    }
                    $removed->delete();
                });
        }
    }
}
