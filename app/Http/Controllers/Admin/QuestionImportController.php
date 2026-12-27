<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Services\AuditLogger;
use App\Services\ExamCacheService;
use App\Services\Import\DocxQuestionParser;
use App\Services\Import\PdfQuestionParser;
use App\Services\Import\SampleDocxBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class QuestionImportController extends Controller
{
    public function __construct(
        private readonly DocxQuestionParser $docxParser,
        private readonly PdfQuestionParser $pdfParser,
        private readonly SampleDocxBuilder $sampleDocxBuilder,
        private readonly ExamCacheService $cacheService,
    ) {}

    public function showForm(Exam $exam): View
    {
        return view('admin.questions.import', [
            'exam' => $exam,
        ]);
    }

    public function downloadSampleDocx(Exam $exam): Response
    {
        $binary = $this->sampleDocxBuilder->build();

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="contoh-soal-osia-dengan-grafik.docx"',
            'Content-Length' => (string) strlen($binary),
        ]);
    }

    public function preview(Request $request, Exam $exam): View|RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ], [
            'file.required' => 'Pilih file .docx atau .pdf terlebih dahulu.',
            'file.max' => 'Ukuran file maksimal 10 MB.',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());

        if (! in_array($ext, ['docx', 'pdf'], true)) {
            return back()->withErrors([
                'file' => 'Format file harus .docx (Word / Google Docs) atau .pdf.',
            ]);
        }

        $token = Str::random(24);
        $realPath = $file->getRealPath();

        try {
            $parsed = $ext === 'docx'
                ? $this->docxParser->parse($realPath, $token)
                : $this->pdfParser->parse($realPath, $token);
        } catch (Throwable $e) {
            Storage::disk('public')->deleteDirectory("import-temp/{$token}");

            return back()->withErrors([
                'file' => 'Gagal membaca file: '.$e->getMessage(),
            ]);
        }

        if (empty($parsed['questions'])) {
            Storage::disk('public')->deleteDirectory("import-temp/{$token}");

            return back()->withErrors([
                'file' => 'Tidak ada soal yang berhasil dideteksi. Pastikan format nomor soal (1., 2.), opsi (A.–E.), dan baris kunci (Kunci: B) sesuai contoh.',
            ]);
        }

        return view('admin.questions.import-preview', [
            'exam' => $exam,
            'token' => $token,
            'sourceName' => $file->getClientOriginalName(),
            'sourceType' => strtoupper($ext),
            'questions' => $parsed['questions'],
            'labels' => ['A', 'B', 'C', 'D', 'E'],
        ]);
    }

    public function commit(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');

        $validated = $request->validate([
            'token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{16,40}$/'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.include' => ['nullable'],
            'items.*.question_text' => ['nullable', 'string'],
            'items.*.temp_image_path' => ['nullable', 'string'],
            'items.*.image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'items.*.correct_label' => ['required', 'string', 'in:A,B,C,D,E'],
            'items.*.options' => ['required', 'array'],
            'items.*.options.*.label' => ['required', 'string', 'in:A,B,C,D,E'],
            'items.*.options.*.text' => ['nullable', 'string'],
            'items.*.options.*.temp_image_path' => ['nullable', 'string'],
        ]);

        $token = $validated['token'];
        $tempPrefix = "import-temp/{$token}/";
        $disk = Storage::disk('public');
        $importedCount = 0;

        DB::transaction(function () use ($request, $exam, $validated, $tempPrefix, $disk, &$importedCount): void {
            $nextOrder = ((int) $exam->questions()->max('order_number')) + 1;

            foreach ($validated['items'] as $idx => $item) {
                if (! isset($item['include'])) {
                    continue;
                }

                $questionText = trim((string) ($item['question_text'] ?? ''));
                if ($questionText === '') {
                    continue;
                }

                // Determine final question image
                $finalImagePath = null;
                $uploadedFile = $request->file("items.{$idx}.image");
                if ($uploadedFile) {
                    $finalImagePath = $uploadedFile->store('questions', 'public');
                } elseif (! empty($item['temp_image_path'])) {
                    $tempPath = ltrim(str_replace('\\', '/', (string) $item['temp_image_path']), '/');
                    if (str_starts_with($tempPath, $tempPrefix) && ! str_contains($tempPath, '..') && $disk->exists($tempPath)) {
                        $ext = strtolower(pathinfo($tempPath, PATHINFO_EXTENSION)) ?: 'png';
                        $target = 'questions/'.Str::uuid()->toString().'.'.$ext;
                        $disk->copy($tempPath, $target);
                        $finalImagePath = $target;
                    }
                }

                $question = $exam->questions()->create([
                    'order_number' => $nextOrder++,
                    'question_text' => $questionText,
                    'image_path' => $finalImagePath,
                ]);

                $correctLabel = $item['correct_label'];
                $savedAnyCorrect = false;
                $firstOption = null;

                foreach ($item['options'] as $opt) {
                    $label = $opt['label'];
                    $text = trim((string) ($opt['text'] ?? ''));
                    $optImagePath = null;

                    if (! empty($opt['temp_image_path'])) {
                        $tempOptPath = ltrim(str_replace('\\', '/', (string) $opt['temp_image_path']), '/');
                        if (str_starts_with($tempOptPath, $tempPrefix) && ! str_contains($tempOptPath, '..') && $disk->exists($tempOptPath)) {
                            $ext = strtolower(pathinfo($tempOptPath, PATHINFO_EXTENSION)) ?: 'png';
                            $target = 'question-options/'.Str::uuid()->toString().'.'.$ext;
                            $disk->copy($tempOptPath, $target);
                            $optImagePath = $target;
                        }
                    }

                    if ($text === '' && $optImagePath === null) {
                        continue;
                    }

                    $isCorrect = $label === $correctLabel;
                    if ($isCorrect) {
                        $savedAnyCorrect = true;
                    }

                    $createdOption = $question->options()->create([
                        'label' => $label,
                        'option_text' => $text !== '' ? $text : '-',
                        'image_path' => $optImagePath,
                        'is_correct' => $isCorrect,
                    ]);

                    if ($firstOption === null) {
                        $firstOption = $createdOption;
                    }
                }

                if (! $savedAnyCorrect && $firstOption !== null) {
                    $firstOption->update(['is_correct' => true]);
                }

                $importedCount++;
            }
        });

        // Clean up temporary extracted files
        $disk->deleteDirectory("import-temp/{$token}");
        $this->cacheService->invalidate($exam->id);

        AuditLogger::log('questions_imported', $exam, [
            'exam_id' => $exam->id,
            'imported_count' => $importedCount,
        ]);

        return redirect()->route('admin.exams.questions.index', $exam)
            ->with('status', "Berhasil mengimpor {$importedCount} soal ke bank soal ujian. Cache Redis telah diperbarui.");
    }
}
