<?php

namespace App\Modules\AdaptiveTesting\Contracts;

use App\Modules\ExamDelivery\Models\ExamAttempt;

interface AdaptiveSelectorInterface
{
    /**
     * Select the next question version from the candidate pool or indicate stopping.
     *
     * @return array{stop: bool, reason_code: string, question_snapshot?: array<string, mixed>, evidence?: array<string, mixed>}
     */
    public function selectNext(ExamAttempt $attempt): array;
}
