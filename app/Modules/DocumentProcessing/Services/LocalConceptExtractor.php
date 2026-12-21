<?php

namespace App\Modules\DocumentProcessing\Services;

class LocalConceptExtractor
{
    private const GRAMMAR_KEYWORDS = [
        'present simple', 'past simple', 'present continuous', 'future',
        'passive voice', 'conditional', 'modal verb', 'subject-verb agreement',
        'article', 'preposition', 'pronoun', 'plural', 'adjective', 'adverb',
        'المضارع البسيط', 'الماضي البسيط', 'المبني للمجهول', 'حروف الجر', 'أدوات التعريف',
    ];

    /**
     * @return array{heading: ?string, grammar_cues: array<int, string>, vocabulary_pairs: array<int, array{term: string, definition: string}>, key_terms: array<int, string>}
     */
    public function extract(string $text, ?string $heading = null): array
    {
        $lower = mb_strtolower($text.' '.($heading ?? ''));
        $grammarCues = [];

        foreach (self::GRAMMAR_KEYWORDS as $keyword) {
            if (str_contains($lower, $keyword)) {
                $grammarCues[] = $keyword;
            }
        }

        $vocabPairs = [];
        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^([A-Za-z\p{Arabic}][A-Za-z0-9\p{Arabic}\s\-]{1,40})\s*[:\-–]\s*(.{4,180})$/u', trim($line), $matches)) {
                $vocabPairs[] = [
                    'term' => trim($matches[1]),
                    'definition' => trim($matches[2]),
                ];
            }
        }

        preg_match_all('/\b[A-Z][a-z]{2,}(?:\s+[A-Z][a-z]{2,}){0,2}\b/', $text, $capMatches);
        $keyTerms = array_values(array_unique(array_slice($capMatches[0] ?? [], 0, 12)));

        return [
            'heading' => $heading,
            'grammar_cues' => array_values(array_unique($grammarCues)),
            'vocabulary_pairs' => array_slice($vocabPairs, 0, 15),
            'key_terms' => $keyTerms,
        ];
    }
}
