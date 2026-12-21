<?php

namespace App\Modules\Grading\Strategies;

use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\Grading\Contracts\GradingStrategyInterface;
use App\Modules\Grading\Dto\GradingDecision;

class OrderingGrader implements GradingStrategyInterface
{
    public function supports(string $questionType): bool
    {
        return $questionType === 'ordering';
    }

    public function grade(AttemptAnswer $answer, array $questionSnapshot): GradingDecision
    {
        $maxScore = (float) ($questionSnapshot['max_score'] ?? 1.0);
        $expected = array_values($questionSnapshot['answer_key']['correct_order'] ?? []);
        $actual = array_values($answer->raw_answer_json['order'] ?? []);

        if ($actual === $expected) {
            return new GradingDecision(['order' => $actual], $maxScore, $maxScore, 'correct', 'deterministic', 1.0, ['exact_order_match'], 'Sequence matches expected order.');
        }

        $partialCredit = (bool) ($questionSnapshot['grading_rules']['partial_credit'] ?? false);
        if ($partialCredit && count($expected) > 0) {
            $hits = 0;
            foreach ($expected as $idx => $itemId) {
                if (($actual[$idx] ?? null) === $itemId) {
                    $hits++;
                }
            }
            if ($hits > 0) {
                return new GradingDecision(['order' => $actual], round($maxScore * ($hits / count($expected)), 2), $maxScore, 'partial', 'deterministic', 1.0, ['partial_order_match'], "{$hits} positions matched.");
            }
        }

        return new GradingDecision(['order' => $actual], 0.0, $maxScore, 'incorrect', 'deterministic', 1.0, ['order_mismatch'], 'Sequence order did not match.');
    }
}
