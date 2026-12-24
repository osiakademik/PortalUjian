<?php

namespace App\Services\Import;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DocxQuestionParser
{
    public function __construct(
        private readonly QuestionBlockParser $blockParser,
    ) {}

    /**
     * @return array{token: string, questions: array<int, array<string, mixed>>}
     */
    public function parse(string $filePath, string $token): array
    {
        $reader = (new SimpleZipReader)->open($filePath);

        try {
            $docXml = $reader->getFromName('word/document.xml');
            if ($docXml === null) {
                throw new RuntimeException('File tidak memiliki word/document.xml. Pastikan file berformat .docx (bukan .doc lama).');
            }

            $relsMap = $this->parseRelationships($reader->getFromName('word/_rels/document.xml.rels'));
            $blocks = $this->extractBlocks($docXml, $relsMap, $reader, $token);
        } finally {
            $reader->close();
        }

        return [
            'token' => $token,
            'questions' => $this->blockParser->parse($blocks),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function parseRelationships(?string $relsXml): array
    {
        if ($relsXml === null || trim($relsXml) === '') {
            return [];
        }

        $dom = new DOMDocument;
        @$dom->loadXML($relsXml);

        $map = [];
        foreach ($dom->getElementsByTagName('Relationship') as $rel) {
            if (! $rel instanceof DOMElement) {
                continue;
            }
            $id = $rel->getAttribute('Id');
            $target = $rel->getAttribute('Target');
            if ($id !== '' && $target !== '') {
                $target = ltrim(str_replace('\\', '/', $target), '/');
                if (! str_starts_with($target, 'word/')) {
                    $target = 'word/'.$target;
                }
                $map[$id] = $target;
            }
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $relsMap
     * @return array<int, array{type: 'text'|'image', text?: string, path?: string}>
     */
    private function extractBlocks(string $docXml, array $relsMap, SimpleZipReader $reader, string $token): array
    {
        $dom = new DOMDocument;
        @$dom->loadXML($docXml);

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
        $xpath->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $xpath->registerNamespace('v', 'urn:schemas-microsoft-com:vml');

        $blocks = [];
        $imageCounter = 0;

        $paragraphs = $xpath->query('//w:body//w:p');
        if ($paragraphs === false) {
            return [];
        }

        foreach ($paragraphs as $paragraph) {
            $text = '';
            $imageRelIds = [];

            $nodes = $xpath->query('.//w:t | .//w:br | .//w:tab | .//a:blip | .//v:imagedata', $paragraph);
            if ($nodes !== false) {
                foreach ($nodes as $node) {
                    if (! $node instanceof DOMElement) {
                        continue;
                    }

                    switch ($node->localName) {
                        case 't':
                            $text .= $node->textContent;
                            break;
                        case 'br':
                            $text .= "\n";
                            break;
                        case 'tab':
                            $text .= ' ';
                            break;
                        case 'blip':
                            $embed = $node->getAttribute('r:embed') ?: $node->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
                            if ($embed !== '') {
                                $imageRelIds[] = $embed;
                            }
                            break;
                        case 'imagedata':
                            $rid = $node->getAttribute('r:id') ?: $node->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
                            if ($rid !== '') {
                                $imageRelIds[] = $rid;
                            }
                            break;
                    }
                }
            }

            if (trim($text) !== '') {
                $blocks[] = ['type' => 'text', 'text' => $text];
            }

            foreach ($imageRelIds as $rid) {
                $target = $relsMap[$rid] ?? null;
                if ($target === null) {
                    continue;
                }

                $binary = $reader->getFromName($target);
                if ($binary === null || $binary === '') {
                    continue;
                }

                $ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
                if (! in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true)) {
                    $ext = 'png';
                }

                $imageCounter++;
                $tempPath = "import-temp/{$token}/img-{$imageCounter}.{$ext}";
                Storage::disk('public')->put($tempPath, $binary);

                $blocks[] = ['type' => 'image', 'path' => $tempPath];
            }
        }

        return $blocks;
    }
}
