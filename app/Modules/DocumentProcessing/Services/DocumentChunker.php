<?php

namespace App\Modules\DocumentProcessing\Services;

use App\Modules\DocumentProcessing\Dto\ExtractedDocument;

class DocumentChunker
{
    public function __construct(private readonly int $maxChars = 1000) {}

    /**
     * @return array<int, array{chunk_index: int, page_number: int, section_heading: ?string, content_text: string, token_estimate: int}>
     */
    public function chunk(ExtractedDocument $document): array
    {
        $chunks = [];
        $index = 0;

        foreach ($document->pages as $page) {
            $buffer = '';
            $currentHeading = null;

            foreach ($page->sections as $section) {
                $heading = $section['heading'];
                $text = trim($section['text']);
                if ($text === '') {
                    continue;
                }

                $headingChanged = $buffer !== '' && $heading !== $currentHeading;
                $wouldExceed = $buffer !== '' && (mb_strlen($buffer) + mb_strlen($text) + 2) > $this->maxChars;

                if ($headingChanged || $wouldExceed) {
                    $chunks[] = $this->makeChunk($index++, $page->pageNumber, $currentHeading, $buffer);
                    $buffer = '';
                }

                $currentHeading = $heading;

                if (mb_strlen($text) > $this->maxChars) {
                    foreach ($this->splitLongText($text) as $slice) {
                        $chunks[] = $this->makeChunk($index++, $page->pageNumber, $currentHeading, $slice);
                    }
                } else {
                    $buffer = $buffer === '' ? $text : "{$buffer}\n\n{$text}";
                }
            }

            if ($buffer !== '') {
                $chunks[] = $this->makeChunk($index++, $page->pageNumber, $currentHeading, $buffer);
            }
        }

        return $chunks;
    }

    /**
     * @return array<int, string>
     */
    private function splitLongText(string $text): array
    {
        $sentences = preg_split('/(?<=[.!؟])\s+/u', $text) ?: [$text];
        $slices = [];
        $current = '';

        foreach ($sentences as $sentence) {
            if ($current !== '' && (mb_strlen($current) + mb_strlen($sentence) + 1) > $this->maxChars) {
                $slices[] = $current;
                $current = $sentence;
            } else {
                $current = $current === '' ? $sentence : "{$current} {$sentence}";
            }
        }

        if ($current !== '') {
            $slices[] = $current;
        }

        return $slices;
    }

    /**
     * @return array{chunk_index: int, page_number: int, section_heading: ?string, content_text: string, token_estimate: int}
     */
    private function makeChunk(int $index, int $pageNumber, ?string $heading, string $text): array
    {
        return [
            'chunk_index' => $index,
            'page_number' => $pageNumber,
            'section_heading' => $heading ? mb_substr($heading, 0, 255) : null,
            'content_text' => $text,
            'token_estimate' => (int) max(1, ceil(mb_strlen($text) / 4)),
        ];
    }
}
