<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ImageUploadValidator
{
    private const MAX_BYTES = 2097152; // 2 MB

    private const MAX_DIMENSION = 4000;

    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public static function validateAndStore(UploadedFile $file, string $field = 'image', string $directory = 'questions'): string
    {
        $size = $file->getSize();
        if ($size === false || $size > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                $field => 'Ukuran gambar maksimal 2 MB.',
            ]);
        }

        $realPath = $file->getRealPath();
        if (! $realPath || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                $field => 'File gambar tidak valid.',
            ]);
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $realPath) : false;
        if ($finfo) {
            finfo_close($finfo);
        }

        if (! is_string($mime) || ! isset(self::ALLOWED_MIMES[$mime])) {
            throw ValidationException::withMessages([
                $field => 'Format gambar harus JPG, PNG, atau WEBP (SVG dan file lain ditolak).',
            ]);
        }

        $dimensions = @getimagesize($realPath);
        if (! is_array($dimensions) || $dimensions[0] <= 0 || $dimensions[1] <= 0) {
            throw ValidationException::withMessages([
                $field => 'File bukan gambar yang valid.',
            ]);
        }

        if ($dimensions[0] > self::MAX_DIMENSION || $dimensions[1] > self::MAX_DIMENSION) {
            throw ValidationException::withMessages([
                $field => 'Dimensi gambar maksimal 4000 x 4000 piksel.',
            ]);
        }

        $filename = Str::uuid()->toString().'.'.self::ALLOWED_MIMES[$mime];
        $stored = $file->storeAs($directory, $filename, 'public');

        if (! is_string($stored) || $stored === '') {
            throw ValidationException::withMessages([
                $field => 'Gagal menyimpan file gambar.',
            ]);
        }

        return $stored;
    }
}
