<?php

namespace App\Modules\Grading\Contracts;

use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\Grading\Dto\GradingDecision;

interface GradingStrategyInterface
{
    public function supports(string $questionType): bool;

    public function grade(AttemptAnswer $answer, array $questionSnapshot): GradingDecision;
}
