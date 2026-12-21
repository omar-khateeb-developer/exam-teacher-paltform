<?php

namespace App\Modules\DocumentProcessing\Extractors;

use App\Modules\DocumentProcessing\Contracts\TextExtractorInterface;
use App\Modules\DocumentProcessing\Dto\ExtractedDocument;
use App\Modules\DocumentProcessing\Dto\ExtractedPage;
use RuntimeException;

class TxtExtractor implements TextExtractorInterface
{
    public function supports(string $sourceType): bool
    {
        return in_array($sourceType, ['txt', 'manual'], true);
    }

    public function extract(string $input, bool $isFilePath = true): ExtractedDocument
    {
        $raw = $isFilePath ? @file_get_contents($input) : $input;
        if ($raw === false) {
            throw new RuntimeException('Unable to read text source.');
        }

        $text = str_replace(["\r\n", "\r"], "\n", trim($raw));
        $lines = explode("\n", $text);

        $sections = [];
        $currentHeading = null;
        $buffer = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($this->isHeading($trimmed)) {
                if ($buffer !== []) {
                    $sections[] = ['heading' => $currentHeading, 'text' => implode("\n", $buffer)];
                    $buffer = [];
                }
                $currentHeading = ltrim($trimmed, "# \t");

                continue;
            }

            if ($trimmed !== '') {
                $buffer[] = $trimmed;
            } elseif ($buffer !== []) {
                $sections[] = ['heading' => $currentHeading, 'text' => implode("\n", $buffer)];
                $buffer = [];
            }
        }

        if ($buffer !== []) {
            $sections[] = ['heading' => $currentHeading, 'text' => implode("\n", $buffer)];
        }

        return new ExtractedDocument([new ExtractedPage(1, $sections)], 1);
    }

    private function isHeading(string $line): bool
    {
        if ($line === '') {
            return false;
        }

        if (str_starts_with($line, '#')) {
            return true;
        }

        return (bool) preg_match('/^(Unit|Lesson|Chapter|Module|Section|الوحدة|الدرس|الفصل)\s+[\dA-Za-z\p{Arabic}]+/u', $line);
    }
}
