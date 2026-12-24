<?php

namespace App\Services\Import;

use RuntimeException;

/**
 * Pure-PHP ZIP/DOCX reader that uses ext-zip when available,
 * and falls back to Central Directory + gzinflate() (ext-zlib) when ext-zip is disabled.
 */
class SimpleZipReader
{
    private ?\ZipArchive $zipArchive = null;

    /** @var array<string, array{method: int, compressedSize: int, offset: int}> */
    private array $entries = [];

    private string $data = '';

    public function open(string $path): self
    {
        if (! is_file($path)) {
            throw new RuntimeException('File DOCX tidak ditemukan.');
        }

        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive;
            if ($zip->open($path) !== true) {
                throw new RuntimeException('Gagal membuka file DOCX.');
            }
            $this->zipArchive = $zip;

            return $this;
        }

        $raw = file_get_contents($path);
        if ($raw === false || strlen($raw) < 22) {
            throw new RuntimeException('File DOCX tidak valid atau rusak.');
        }

        $this->data = $raw;
        $this->parseCentralDirectory();

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public function listNames(): array
    {
        if ($this->zipArchive !== null) {
            $names = [];
            for ($i = 0; $i < $this->zipArchive->numFiles; $i++) {
                $name = $this->zipArchive->getNameIndex($i);
                if (is_string($name)) {
                    $names[] = $name;
                }
            }

            return $names;
        }

        return array_keys($this->entries);
    }

    public function getFromName(string $name): ?string
    {
        if ($this->zipArchive !== null) {
            $content = $this->zipArchive->getFromName($name);

            return $content === false ? null : $content;
        }

        $normalized = str_replace('\\', '/', $name);
        if (! isset($this->entries[$normalized])) {
            return null;
        }

        $entry = $this->entries[$normalized];
        $offset = $entry['offset'];

        if (substr($this->data, $offset, 4) !== "PK\x03\x04") {
            return null;
        }

        $header = unpack('vnameLen/vextraLen', substr($this->data, $offset + 26, 4));
        if (! is_array($header)) {
            return null;
        }

        $dataStart = $offset + 30 + (int) $header['nameLen'] + (int) $header['extraLen'];
        $compressed = substr($this->data, $dataStart, $entry['compressedSize']);

        return match ($entry['method']) {
            0 => $compressed,
            8 => ($inflated = @gzinflate($compressed)) !== false ? $inflated : null,
            default => null,
        };
    }

    public function close(): void
    {
        if ($this->zipArchive !== null) {
            $this->zipArchive->close();
            $this->zipArchive = null;
        }
        $this->data = '';
        $this->entries = [];
    }

    private function parseCentralDirectory(): void
    {
        $len = strlen($this->data);
        $searchOffset = max(0, $len - 65557);
        $eocdPos = strrpos($this->data, "PK\x05\x06", $searchOffset);
        if ($eocdPos === false) {
            throw new RuntimeException('Struktur arsip DOCX (EOCD) tidak valid.');
        }

        $eocd = unpack('vtotalEntries/VcdSize/VcdOffset', substr($this->data, $eocdPos + 10, 10));
        if (! is_array($eocd)) {
            throw new RuntimeException('Header arsip DOCX tidak valid.');
        }

        $pos = (int) $eocd['cdOffset'];
        $total = (int) $eocd['totalEntries'];

        for ($i = 0; $i < $total; $i++) {
            if (substr($this->data, $pos, 4) !== "PK\x01\x02") {
                break;
            }

            $meta = unpack(
                'vmethod/x8/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/x8/VlocalOffset',
                substr($this->data, $pos + 10, 36),
            );
            if (! is_array($meta)) {
                break;
            }

            $nameLen = (int) $meta['nameLen'];
            $extraLen = (int) $meta['extraLen'];
            $commentLen = (int) $meta['commentLen'];

            $name = str_replace('\\', '/', substr($this->data, $pos + 46, $nameLen));
            $this->entries[$name] = [
                'method' => (int) $meta['method'],
                'compressedSize' => (int) $meta['compSize'],
                'offset' => (int) $meta['localOffset'],
            ];

            $pos += 46 + $nameLen + $extraLen + $commentLen;
        }
    }
}
