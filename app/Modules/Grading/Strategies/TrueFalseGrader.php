<?php

namespace App\Modules\Grading\Strategies;

use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\Grading\Contracts\GradingStrategyInterface;
use App\Modules\Grading\Dto\GradingDecision;

class TrueFalseGrader implements GradingStrategyInterface
{
    public function supports(string $questionType): bool
    {
        return $questionType === 'true_false';
    }

    public function grade(AttemptAnswer $answer, array $questionSnapshot): GradingDecision
    {
        $maxScore = (float) ($questionSnapshot['max_score'] ?? 1.0);
        $expected = (bool) ($questionSnapshot['answer_key']['correct_boolean'] ?? false);
        $raw = $answer->raw_answer_json ?? [];

        if (! array_key_exists('value', $raw) || $raw['value'] === null) {
            return new GradingDecision(['value' => null], 0.0, $maxScore, 'incorrect', 'deterministic', 1.0, ['empty_answer'], 'No boolean selection.');
        }

        $actual = filter_var($raw['value'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $correct = $actual === $expected;

        return new GradingDecision(
            ['value' => $actual],
            $correct ? $maxScore : 0.0,
            $maxScore,
            $correct ? 'correct' : 'incorrect',
            'deterministic',
            1.0,
            [$correct ? 'exact_boolean_match' : 'boolean_mismatch'],
            $correct ? 'Correct.' : 'Incorrect true/false selection.',
        );
    }
}
