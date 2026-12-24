<?php

namespace App\Services\Import;

use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Throwable;

class PdfQuestionParser
{
    public function __construct(
        private readonly QuestionBlockParser $blockParser,
    ) {}

    /**
     * @return array{token: string, questions: array<int, array<string, mixed>>}
     */
    public function parse(string $filePath, string $token): array
    {
        $parser = new Parser;
        $pdf = $parser->parseFile($filePath);
        $blocks = [];
        $imageCounter = 0;

        foreach ($pdf->getPages() as $page) {
            $text = trim($page->getText());
            if ($text !== '') {
                $blocks[] = ['type' => 'text', 'text' => $text];
            }

            // Best-effort extraction of embedded JPEG (DCTDecode) images/graphs.
            try {
                foreach ($page->getXObjects() as $xObject) {
                    $details = $xObject->getDetails();
                    if (($details['Subtype'] ?? '') !== 'Image') {
                        continue;
                    }
                    $filter = $details['Filter'] ?? '';
                    $isJpeg = $filter === 'DCTDecode' || (is_array($filter) && in_array('DCTDecode', $filter, true));
                    if (! $isJpeg) {
                        continue;
                    }

                    $content = $xObject->getContent();
                    if (! is_string($content) || strlen($content) < 256) {
                        continue;
                    }

                    $imageCounter++;
                    $tempPath = "import-temp/{$token}/pdf-img-{$imageCounter}.jpg";
                    Storage::disk('public')->put($tempPath, $content);
                    $blocks[] = ['type' => 'image', 'path' => $tempPath];
                }
            } catch (Throwable) {
                // Skip unsupported PDF image streams gracefully; admin can attach manually in preview.
            }
        }

        return [
            'token' => $token,
            'questions' => $this->blockParser->parse($blocks),
        ];
    }
}
