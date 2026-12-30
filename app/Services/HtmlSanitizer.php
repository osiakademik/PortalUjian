<?php

namespace App\Services;

class HtmlSanitizer
{
    private const ALLOWED_TAGS = '<b><i><u><sup><sub><br><p><ul><ol><li>';

    public static function sanitize(?string $input): string
    {
        if ($input === null) {
            return '';
        }

        $clean = trim($input);
        if ($clean === '') {
            return '';
        }

        // Remove dangerous container tags and their inner contents first.
        $clean = (string) preg_replace('#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1>#is', '', $clean);

        // Strip all tags except the safe allowlist.
        $clean = strip_tags($clean, self::ALLOWED_TAGS);

        // Strip all attributes from allowed tags (prevents onclick/onerror/style/javascript: URLs).
        $clean = (string) preg_replace('/<(\/?(?:b|i|u|sup|sub|br|p|ul|ol|li))\b[^>]*>/i', '<$1>', $clean);

        // Neutralize any leftover javascript: scheme text.
        $clean = (string) preg_replace('/javascript\s*:/i', '', $clean);

        return trim($clean);
    }
}
