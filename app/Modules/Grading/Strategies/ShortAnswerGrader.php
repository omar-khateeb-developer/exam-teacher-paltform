<?php

namespace App\Modules\Grading\Strategies;

use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\Grading\Contracts\GradingStrategyInterface;
use App\Modules\Grading\Dto\GradingDecision;
use App\Modules\Grading\Services\TextNormalizer;

class ShortAnswerGrader implements GradingStrategyInterface
{
    public function __construct(private readonly TextNormalizer $normalizer) {}

    public function supports(string $questionType): bool
    {
        return $questionType === 'short_answer';
    }

    public function grade(AttemptAnswer $answer, array $questionSnapshot): GradingDecision
    {
        $maxScore = (float) ($questionSnapshot['max_score'] ?? 1.0);
        $rules = $questionSnapshot['grading_rules'] ?? [];
        $rawText = (string) ($answer->raw_answer_json['text'] ?? '');
        $norm = $this->normalizer->normalize($rawText, $rules);

        if ($norm === '') {
            return new GradingDecision(['text' => ''], 0.0, $maxScore, 'incorrect', 'deterministic', 1.0, ['empty_answer'], 'No answer provided.');
        }

        $accepted = array_map(
            fn ($s) => $this->normalizer->normalize((string) $s, $rules),
            $questionSnapshot['answer_key']['accepted_answers'] ?? []
        );

        if ($accepted !== [] && in_array($norm, $accepted, true)) {
            return new GradingDecision(['text' => $norm], $maxScore, $maxScore, 'correct', 'deterministic', 1.0, ['accepted_answer_match'], 'Matched accepted short answer.');
        }

        // Open-ended short answers with keywords or partial match must be reviewed rather than silently failed or auto-awarded full marks (Part 9.3 & 10.3)
        $keywords = $questionSnapshot['answer_key']['keywords'] ?? [];
        if ($keywords !== []) {
            $hits = 0;
            foreach ($keywords as $kw) {
                if (str_contains($norm, $this->normalizer->normalize((string) $kw, $rules))) {
                    $hits++;
                }
            }
            $ratio = $hits / count($keywords);

            return new GradingDecision(
                ['text' => $norm],
                0.0,
                $maxScore,
                'uncertain',
                'local_algo',
                round($ratio, 4),
                ['keyword_coverage_pending_review'],
                "Matched {$hits} of ".count($keywords).' expected keywords; requires teacher confirmation.',
                'pending_review',
            );
        }

        return new GradingDecision(['text' => $norm], 0.0, $maxScore, 'uncertain', 'local_algo', 0.50, ['short_answer_needs_review'], 'Requires teacher review.', 'pending_review');
    }
}
