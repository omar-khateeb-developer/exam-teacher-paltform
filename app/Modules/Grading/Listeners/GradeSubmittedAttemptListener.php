<?php

namespace App\Modules\Grading\Listeners;

use App\Modules\ExamDelivery\Events\AttemptSubmitted;
use App\Modules\Grading\Services\GradingEngineService;

class GradeSubmittedAttemptListener
{
    public function __construct(private readonly GradingEngineService $gradingEngine) {}

    public function handle(AttemptSubmitted $event): void
    {
        $this->gradingEngine->gradeAttempt($event->attempt);
    }
}
