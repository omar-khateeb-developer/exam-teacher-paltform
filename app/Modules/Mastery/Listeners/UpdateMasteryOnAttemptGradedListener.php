<?php

namespace App\Modules\Mastery\Listeners;

use App\Modules\Grading\Events\AttemptGraded;
use App\Modules\Mastery\Services\MasteryEstimationService;

class UpdateMasteryOnAttemptGradedListener
{
    public function __construct(private readonly MasteryEstimationService $masteryService) {}

    public function handle(AttemptGraded $event): void
    {
        $this->masteryService->recordFromGradedAttempt($event->attempt);
    }
}
