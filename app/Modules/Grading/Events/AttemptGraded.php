<?php

namespace App\Modules\Grading\Events;

use App\Modules\ExamDelivery\Models\ExamAttempt;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AttemptGraded
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly ExamAttempt $attempt) {}
}
