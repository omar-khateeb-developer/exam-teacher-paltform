<?php

namespace App\Modules\Grading\Services;

class TextNormalizer
{
    public function normalize(string $text, array $rules = []): string
    {
        $value = $text;

        if ($rules['trim_whitespace'] ?? true) {
            $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        }

        if ($rules['strip_punctuation'] ?? false) {
            $value = preg_replace('/[.,!?;:"\'()\[\]{}،؛؟]/u', '', $value) ?? $value;
            $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        }

        if (! ($rules['case_sensitive'] ?? false)) {
            $value = mb_strtolower($value);
        }

        return $value;
    }

    public function similarityRatio(string $a, string $b): float
    {
        if ($a === '' && $b === '') {
            return 1.0;
        }
        if ($a === '' || $b === '') {
            return 0.0;
        }

        $maxLen = max(mb_strlen($a), mb_strlen($b));
        $dist = levenshtein(mb_substr($a, 0, 255), mb_substr($b, 0, 255));

        return max(0.0, 1.0 - ($dist / $maxLen));
    }
}
