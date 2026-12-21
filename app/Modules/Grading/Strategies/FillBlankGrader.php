<?php

namespace App\Modules\Grading\Strategies;

use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\Grading\Contracts\GradingStrategyInterface;
use App\Modules\Grading\Dto\GradingDecision;
use App\Modules\Grading\Services\TextNormalizer;

class FillBlankGrader implements GradingStrategyInterface
{
    public function __construct(private readonly TextNormalizer $normalizer) {}

    public function supports(string $questionType): bool
    {
        return $questionType === 'fill_blank';
    }

    public function grade(AttemptAnswer $answer, array $questionSnapshot): GradingDecision
    {
        $maxScore = (float) ($questionSnapshot['max_score'] ?? 1.0);
        $blanks = $questionSnapshot['answer_key']['blanks'] ?? [];
        $rules = $questionSnapshot['grading_rules'] ?? [];
        $partialCredit = (bool) ($rules['partial_credit'] ?? true);

        $raw = $answer->raw_answer_json ?? [];
        $studentBlanks = $raw['blanks'] ?? (isset($raw['text']) ? [$raw['text']] : []);
        $normalizedList = [];
        $matched = 0;

        foreach ($blanks as $idx => $blankSpec) {
            $given = (string) ($studentBlanks[$blankSpec['blank_index'] ?? $idx] ?? '');
            $normGiven = $this->normalizer->normalize($given, $rules);
            $normalizedList[] = $normGiven;

            $accepted = array_map(
                fn ($a) => $this->normalizer->normalize((string) $a, $rules),
                $blankSpec['accepted_answers'] ?? []
            );

            if ($normGiven !== '' && in_array($normGiven, $accepted, true)) {
                $matched++;
            }
        }

        $total = max(1, count($blanks));
        if ($matched === $total) {
            return new GradingDecision(['blanks' => $normalizedList], $maxScore, $maxScore, 'correct', 'deterministic', 1.0, ['all_blanks_matched'], 'All blanks matched accepted answers.');
        }

        if ($matched > 0 && $partialCredit) {
            $score = round($maxScore * ($matched / $total), 2);

            return new GradingDecision(['blanks' => $normalizedList], $score, $maxScore, 'partial', 'deterministic', 1.0, ['partial_blanks_matched'], "{$matched} of {$total} blanks matched.");
        }

        return new GradingDecision(['blanks' => $normalizedList], 0.0, $maxScore, 'incorrect', 'deterministic', 1.0, ['blanks_mismatch'], 'Blank answer(s) did not match accepted alternatives.');
    }
}
