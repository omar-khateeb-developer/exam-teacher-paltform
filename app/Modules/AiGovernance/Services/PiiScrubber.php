<?php

namespace App\Modules\AiGovernance\Services;

class PiiScrubber
{
    /**
     * Remove identifiable student/user data before any external AI invocation (Part 9.5 & 20.1).
     *
     * @param  array<int, string>  $knownIdentifiers
     */
    public function scrub(string $text, array $knownIdentifiers = []): string
    {
        $clean = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[REDACTED_EMAIL]', $text) ?? $text;
        $clean = preg_replace('/(?:\+?\d[\d\s\-]{7,15}\d)/', '[REDACTED_PHONE]', $clean) ?? $clean;
        $clean = preg_replace('/\bSTU-[A-Z0-9]{4,16}\b/i', '[REDACTED_STUDENT_CODE]', $clean) ?? $clean;

        foreach ($knownIdentifiers as $pii) {
            $trimmed = trim($pii);
            if (mb_strlen($trimmed) >= 3) {
                $clean = str_ireplace($trimmed, '[REDACTED_NAME]', $clean);
            }
        }

        return $clean;
    }
}
