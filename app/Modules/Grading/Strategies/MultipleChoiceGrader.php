<?php

namespace App\Modules\Grading\Strategies;

use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\Grading\Contracts\GradingStrategyInterface;
use App\Modules\Grading\Dto\GradingDecision;

class MultipleChoiceGrader implements GradingStrategyInterface
{
    public function supports(string $questionType): bool
    {
        return $questionType === 'mcq';
    }

    public function grade(AttemptAnswer $answer, array $questionSnapshot): GradingDecision
    {
        $maxScore = (float) ($questionSnapshot['max_score'] ?? 1.0);
        $correctIds = array_values(array_unique($questionSnapshot['answer_key']['correct_option_ids'] ?? []));
        $rules = $questionSnapshot['grading_rules'] ?? [];
        $partialCredit = (bool) ($rules['partial_credit'] ?? false);

        $raw = $answer->raw_answer_json ?? [];
        $selected = $raw['selected_option_ids'] ?? (isset($raw['selected_option_id']) ? [$raw['selected_option_id']] : []);
        $selected = array_values(array_unique(array_filter($selected, fn ($v) => $v !== null && $v !== '')));

        if ($selected === []) {
            return new GradingDecision(['selected_option_ids' => []], 0.0, $maxScore, 'incorrect', 'deterministic', 1.0, ['empty_answer'], 'No option selected.');
        }

        sort($correctIds);
        sort($selected);

        if ($selected === $correctIds) {
            return new GradingDecision(['selected_option_ids' => $selected], $maxScore, $maxScore, 'correct', 'deterministic', 1.0, ['exact_match'], $questionSnapshot['explanation']['correct'] ?? 'Correct selection.');
        }

        if ($partialCredit && count($correctIds) > 1) {
            $hits = count(array_intersect($selected, $correctIds));
            $wrong = count(array_diff($selected, $correctIds));
            $ratio = max(0.0, ($hits - $wrong) / count($correctIds));
            if ($ratio > 0) {
                return new GradingDecision(['selected_option_ids' => $selected], round($maxScore * $ratio, 2), $maxScore, 'partial', 'deterministic', 1.0, ['partial_credit'], 'Partially correct selection.');
            }
        }

        return new GradingDecision(['selected_option_ids' => $selected], 0.0, $maxScore, 'incorrect', 'deterministic', 1.0, ['mismatch'], $questionSnapshot['explanation']['incorrect'] ?? 'Selected option does not match the answer key.');
    }
}
