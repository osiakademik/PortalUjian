<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Services\AuditLogger;
use App\Services\ExamCacheService;
use App\Services\HtmlSanitizer;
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
    private const DOCX_MAX_KB = 5120; // 5 MB

    private const PDF_MAX_KB = 10240; // 10 MB

    public function __construct(
        private readonly DocxQuestionParser $docxParser,
        private readonly PdfQuestionParser $pdfParser,
        private readonly SampleDocxBuilder $sampleDocxBuilder,
        private readonly ExamCacheService $cacheService,
    ) {}

    public function showForm(Exam $exam): View
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isLocked(), 403, 'Ujian sudah terkunci. Import soal tidak diperbolehkan.');

        return view('admin.questions.import', [
            'exam' => $exam,
        ]);
    }

    public function downloadSampleDocx(Exam $exam): Response
    {
        Gate::authorize('manage-exams');
        $binary = $this->sampleDocxBuilder->build();

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="contoh-soal-osia-dengan-grafik.docx"',
            'Content-Length' => (string) strlen($binary),
        ]);
    }

    public function preview(Request $request, Exam $exam): View|RedirectResponse
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isLocked(), 403, 'Ujian sudah terkunci. Import soal tidak diperbolehkan.');

        $request->validate([
            'file' => ['required', 'file', 'max:'.self::PDF_MAX_KB],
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

        if ($ext === 'docx' && ($file->getSize() ?: 0) > (self::DOCX_MAX_KB * 1024)) {
            return back()->withErrors([
                'file' => 'Ukuran file .docx maksimal 5 MB.',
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

        $questions = $parsed['questions'] ?? [];
        if (empty($questions)) {
            Storage::disk('public')->deleteDirectory("import-temp/{$token}");

            return back()->withErrors([
                'file' => 'Tidak ada soal yang berhasil dideteksi. Pastikan format nomor soal (1., 2.), opsi (A.–E.), dan baris kunci (Kunci: B) sesuai contoh.',
            ]);
        }

        $maxQuestions = max(1, (int) config('osia.exam.import_max_questions', 200));
        if (count($questions) > $maxQuestions) {
            Storage::disk('public')->deleteDirectory("import-temp/{$token}");

            return back()->withErrors([
                'file' => "Jumlah soal dalam file (".count($questions).") melebihi batas maksimal {$maxQuestions} soal per import.",
            ]);
        }

        $existingHashes = $exam->questions()
            ->pluck('question_text')
            ->mapWithKeys(fn (string $text) => [$this->normalizeHash($text) => true])
            ->all();

        $fileHashes = [];
        $hasAnyError = false;

        foreach ($questions as $idx => &$q) {
            $errors = [];
            $text = HtmlSanitizer::sanitize((string) ($q['question_text'] ?? ''));
            $q['question_text'] = $text;

            if (trim(strip_tags($text)) === '') {
                $errors[] = 'Teks soal kosong.';
            } else {
                $hash = $this->normalizeHash($text);
                if (isset($fileHashes[$hash])) {
                    $errors[] = "Duplikat dengan soal nomor {$fileHashes[$hash]} di file ini.";
                } elseif (isset($existingHashes[$hash])) {
                    $errors[] = 'Duplikat dengan soal yang sudah ada di ujian ini.';
                } else {
                    $fileHashes[$hash] = $idx + 1;
                }
            }

            $filledOpts = 0;
            $optTexts = [];
            $correctLabel = $q['correct_label'] ?? null;
            $correctFound = false;

            foreach (($q['options'] ?? []) as $optIdx => &$opt) {
                $optLabel = (string) ($opt['label'] ?? $optIdx);
                $opt['text'] = HtmlSanitizer::sanitize((string) ($opt['text'] ?? ''));
                $hasOptImg = ! empty($opt['temp_image_path']);
                if ($opt['text'] !== '' || $hasOptImg) {
                    $filledOpts++;
                    if ($optLabel === $correctLabel) {
                        $correctFound = true;
                    }
                    if ($opt['text'] !== '') {
                        $normOpt = mb_strtolower($opt['text']);
                        if (isset($optTexts[$normOpt])) {
                            $errors[] = 'Terdapat teks opsi duplikat.';
                        }
                        $optTexts[$normOpt] = true;
                    }
                }
            }
            unset($opt);

            if ($filledOpts < 2) {
                $errors[] = 'Minimal harus ada 2 opsi yang terisi.';
            }
            if (! $correctFound) {
                $errors[] = 'Kunci jawaban tidak valid atau opsi kunci kosong.';
            }

            $q['errors'] = array_values(array_unique($errors));
            if ($q['errors'] !== []) {
                $hasAnyError = true;
            }
        }
        unset($q);

        return view('admin.questions.import-preview', [
            'exam' => $exam,
            'token' => $token,
            'sourceName' => $file->getClientOriginalName(),
            'sourceType' => strtoupper($ext),
            'questions' => $questions,
            'hasAnyError' => $hasAnyError,
            'labels' => ['A', 'B', 'C', 'D', 'E'],
        ]);
    }

    public function cancel(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');
        $token = $request->string('token')->toString();
        if (preg_match('/^[A-Za-z0-9]{16,40}$/', $token)) {
            Storage::disk('public')->deleteDirectory("import-temp/{$token}");
        }

        return redirect()->route('admin.exams.questions.index', $exam)
            ->with('status', 'Import soal dibatalkan dan file sementara telah dibersihkan.');
    }

    public function commit(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');
        abort_if($exam->isLocked(), 403, 'Ujian sudah terkunci. Import soal tidak diperbolehkan.');

        $validated = $request->validate([
            'token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{16,40}$/'],
            'import_mode' => ['nullable', 'string', 'in:valid_only,abort_on_error'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.include' => ['nullable'],
            'items.*.question_text' => ['nullable', 'string'],
            'items.*.temp_image_path' => ['nullable', 'string'],
            'items.*.image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'items.*.correct_label' => ['required', 'string', 'in:A,B,C,D,E'],
            'items.*.options' => ['required', 'array'],
            'items.*.options.*.label' => ['required', 'string', 'in:A,B,C,D,E'],
            'items.*.options.*.text' => ['nullable', 'string'],
            'items.*.options.*.temp_image_path' => ['nullable', 'string'],
        ]);

        $token = $validated['token'];
        $tempPrefix = "import-temp/{$token}/";
        $disk = Storage::disk('public');
        $mode = $validated['import_mode'] ?? 'valid_only';

        $maxQuestions = max(1, (int) config('osia.exam.import_max_questions', 200));
        if (count($validated['items']) > $maxQuestions) {
            $disk->deleteDirectory("import-temp/{$token}");

            return redirect()->route('admin.exams.questions.import', $exam)
                ->withErrors(['items' => "Jumlah soal melebihi batas maksimal {$maxQuestions} soal per import."]);
        }

        $existingHashes = $exam->questions()
            ->pluck('question_text')
            ->mapWithKeys(fn (string $text) => [$this->normalizeHash($text) => true])
            ->all();

        $seenHashes = [];
        $validItems = [];
        $rowErrors = [];

        foreach ($validated['items'] as $idx => $item) {
            if (! isset($item['include'])) {
                continue;
            }

            $qNum = $idx + 1;
            $questionText = HtmlSanitizer::sanitize((string) ($item['question_text'] ?? ''));
            $err = [];

            if (trim(strip_tags($questionText)) === '') {
                $err[] = "Soal #{$qNum}: Teks soal kosong.";
            } else {
                $hash = $this->normalizeHash($questionText);
                if (isset($seenHashes[$hash]) || isset($existingHashes[$hash])) {
                    $err[] = "Soal #{$qNum}: Duplikat dengan soal lain.";
                }
            }

            $cleanOptions = [];
            $optTexts = [];
            $correctExists = false;
            foreach ($item['options'] as $opt) {
                $optText = HtmlSanitizer::sanitize((string) ($opt['text'] ?? ''));
                $hasImg = ! empty($opt['temp_image_path']);
                if ($optText === '' && ! $hasImg) {
                    continue;
                }
                if ($optText !== '') {
                    $norm = mb_strtolower($optText);
                    if (isset($optTexts[$norm])) {
                        $err[] = "Soal #{$qNum}: Opsi duplikat.";
                        break;
                    }
                    $optTexts[$norm] = true;
                }
                if ($opt['label'] === $item['correct_label']) {
                    $correctExists = true;
                }
                $cleanOptions[] = [
                    'label' => $opt['label'],
                    'text' => $optText,
                    'temp_image_path' => $opt['temp_image_path'] ?? null,
                ];
            }

            if (count($cleanOptions) < 2) {
                $err[] = "Soal #{$qNum}: Minimal 2 opsi harus terisi.";
            }
            if (! $correctExists) {
                $err[] = "Soal #{$qNum}: Kunci jawaban tidak valid.";
            }

            if ($err !== []) {
                $rowErrors = array_merge($rowErrors, $err);
                continue;
            }

            $seenHashes[$this->normalizeHash($questionText)] = true;
            $item['question_text'] = $questionText;
            $item['clean_options'] = $cleanOptions;
            $validItems[$idx] = $item;
        }

        if ($mode === 'abort_on_error' && $rowErrors !== []) {
            $disk->deleteDirectory("import-temp/{$token}");

            return redirect()->route('admin.exams.questions.import', $exam)
                ->withErrors(['import' => array_merge(['Import dibatalkan karena ditemukan soal bermasalah:'], $rowErrors)]);
        }

        $importedCount = 0;

        DB::transaction(function () use ($request, $exam, $validItems, $tempPrefix, $disk, &$importedCount): void {
            $nextOrder = ((int) $exam->questions()->max('order_number')) + 1;

            foreach ($validItems as $idx => $item) {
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
                    'question_text' => $item['question_text'],
                    'image_path' => $finalImagePath,
                ]);

                $correctLabel = $item['correct_label'];
                foreach ($item['clean_options'] as $opt) {
                    $optImagePath = null;
                    if (! empty($opt['temp_image_path'])) {
                        $tempPath = ltrim(str_replace('\\', '/', (string) $opt['temp_image_path']), '/');
                        if (str_starts_with($tempPath, $tempPrefix) && ! str_contains($tempPath, '..') && $disk->exists($tempPath)) {
                            $ext = strtolower(pathinfo($tempPath, PATHINFO_EXTENSION)) ?: 'png';
                            $target = 'questions/options/'.Str::uuid()->toString().'.'.$ext;
                            $disk->copy($tempPath, $target);
                            $optImagePath = $target;
                        }
                    }

                    $question->options()->create([
                        'label' => $opt['label'],
                        'option_text' => $opt['text'] !== '' ? $opt['text'] : '-',
                        'image_path' => $optImagePath,
                        'is_correct' => $opt['label'] === $correctLabel,
                    ]);
                }

                $importedCount++;
            }
        });

        $disk->deleteDirectory("import-temp/{$token}");
        $this->cacheService->invalidate($exam->id);

        AuditLogger::log('questions_imported', $exam, [
            'exam_id' => $exam->id,
            'imported_count' => $importedCount,
            'skipped_errors_count' => count($rowErrors),
            'mode' => $mode,
        ]);

        return redirect()->route('admin.exams.questions.index', $exam)
            ->with('status', "{$importedCount} soal berhasil diimpor ke bank soal.");
    }

    private function normalizeHash(string $text): string
    {
        $plain = mb_strtolower(trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? ''));

        return sha1($plain);
    }
}
