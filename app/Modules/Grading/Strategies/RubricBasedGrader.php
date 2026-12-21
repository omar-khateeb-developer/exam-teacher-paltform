<?php

namespace App\Modules\Grading\Strategies;

use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\Grading\Contracts\GradingStrategyInterface;
use App\Modules\Grading\Dto\GradingDecision;

class RubricBasedGrader implements GradingStrategyInterface
{
    public function supports(string $questionType): bool
    {
        return in_array($questionType, ['long_answer', 'essay', 'speaking'], true);
    }

    public function grade(AttemptAnswer $answer, array $questionSnapshot): GradingDecision
    {
        $maxScore = (float) ($questionSnapshot['max_score'] ?? 1.0);
        $raw = $answer->raw_answer_json ?? [];
        $hasContent = ! empty($raw['text']) || ! empty($raw['audio_path']);

        if (! $hasContent) {
            return new GradingDecision([], 0.0, $maxScore, 'incorrect', 'deterministic', 1.0, ['empty_answer'], 'No response submitted.');
        }

        return new GradingDecision(
            $raw,
            0.0,
            $maxScore,
            'uncertain',
            'manual',
            0.0,
            ['rubric_teacher_review_required'],
            'Open-ended response queued for rubric-based teacher review.',
            'pending_review',
        );
    }
}
