<?php

namespace App\Services\Import;

/**
 * Minimal pure-PHP ZIP writer (STORE method 0) for generating valid DOCX files without ext-zip.
 */
class SimpleZipWriter
{
    /** @var array<int, array{name: string, data: string}> */
    private array $files = [];

    public function addFromString(string $name, string $contents): self
    {
        $this->files[] = [
            'name' => str_replace('\\', '/', $name),
            'data' => $contents,
        ];

        return $this;
    }

    public function build(): string
    {
        $archive = '';
        $centralDir = '';
        $offset = 0;

        foreach ($this->files as $file) {
            $name = $file['name'];
            $data = $file['data'];
            $nameLen = strlen($name);
            $size = strlen($data);
            $crc = crc32($data);
            if ($crc < 0) {
                $crc += 0x100000000;
            }

            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034B50, // Local file header signature
                20,         // Version needed
                0,          // General purpose bit flag
                0,          // Compression method (0 = store)
                0,          // Mod time
                0,          // Mod date
                $crc,
                $size,
                $size,
                $nameLen,
                0,          // Extra field length
            );

            $archive .= $localHeader.$name.$data;

            $centralDir .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50, // Central directory header signature
                20,         // Version made by
                20,         // Version needed
                0,          // Flags
                0,          // Method (store)
                0,          // Mod time
                0,          // Mod date
                $crc,
                $size,
                $size,
                $nameLen,
                0,          // Extra field length
                0,          // Comment length
                0,          // Disk number start
                0,          // Internal file attrs
                0,          // External file attrs
                $offset,    // Relative offset of local header
            ).$name;

            $offset += strlen($localHeader) + $nameLen + $size;
        }

        $count = count($this->files);
        $cdSize = strlen($centralDir);

        $eocd = pack(
            'VvvvvVVv',
            0x06054B50, // EOCD signature
            0,          // Disk number
            0,          // Start disk
            $count,
            $count,
            $cdSize,
            $offset,
            0,          // Comment length
        );

        return $archive.$centralDir.$eocd;
    }
}
