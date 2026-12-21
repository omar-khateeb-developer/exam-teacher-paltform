<?php

namespace App\Modules\Grading\Strategies;

use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\Grading\Contracts\GradingStrategyInterface;
use App\Modules\Grading\Dto\GradingDecision;

class MediaDelegatingGrader implements GradingStrategyInterface
{
    public function __construct(
        private readonly MultipleChoiceGrader $mcqGrader,
        private readonly ShortAnswerGrader $shortAnswerGrader,
        private readonly RubricBasedGrader $rubricGrader,
    ) {}

    public function supports(string $questionType): bool
    {
        return in_array($questionType, ['listening', 'image_based'], true);
    }

    public function grade(AttemptAnswer $answer, array $questionSnapshot): GradingDecision
    {
        $key = $questionSnapshot['answer_key'] ?? [];

        if (! empty($key['correct_option_ids'])) {
            return $this->mcqGrader->grade($answer, $questionSnapshot);
        }

        if (! empty($key['accepted_answers']) || ! empty($key['keywords'])) {
            return $this->shortAnswerGrader->grade($answer, $questionSnapshot);
        }

        return $this->rubricGrader->grade($answer, $questionSnapshot);
    }
}
