<?php

namespace App\Modules\Grading\Strategies;

use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\Grading\Contracts\GradingStrategyInterface;
use App\Modules\Grading\Dto\GradingDecision;

class MatchingGrader implements GradingStrategyInterface
{
    public function supports(string $questionType): bool
    {
        return $questionType === 'matching';
    }

    public function grade(AttemptAnswer $answer, array $questionSnapshot): GradingDecision
    {
        $maxScore = (float) ($questionSnapshot['max_score'] ?? 1.0);
        $expectedPairs = $questionSnapshot['answer_key']['pairs'] ?? [];
        $partialCredit = (bool) ($questionSnapshot['grading_rules']['partial_credit'] ?? true);

        $expectedMap = [];
        foreach ($expectedPairs as $pair) {
            $expectedMap[$pair['left_id']] = $pair['right_id'];
        }

        $studentPairs = $answer->raw_answer_json['pairs'] ?? [];
        $studentMap = [];
        foreach ($studentPairs as $pair) {
            if (isset($pair['left_id'], $pair['right_id'])) {
                $studentMap[$pair['left_id']] = $pair['right_id'];
            }
        }

        $matched = 0;
        foreach ($expectedMap as $leftId => $rightId) {
            if (($studentMap[$leftId] ?? null) === $rightId) {
                $matched++;
            }
        }

        $total = max(1, count($expectedMap));
        if ($matched === $total) {
            return new GradingDecision(['pairs' => $studentMap], $maxScore, $maxScore, 'correct', 'deterministic', 1.0, ['all_pairs_matched'], 'All pairs matched.');
        }
        if ($matched > 0 && $partialCredit) {
            return new GradingDecision(['pairs' => $studentMap], round($maxScore * ($matched / $total), 2), $maxScore, 'partial', 'deterministic', 1.0, ['partial_pairs_matched'], "{$matched} of {$total} pairs matched.");
        }

        return new GradingDecision(['pairs' => $studentMap], 0.0, $maxScore, 'incorrect', 'deterministic', 1.0, ['pairs_mismatch'], 'Pairs did not match.');
    }
}
