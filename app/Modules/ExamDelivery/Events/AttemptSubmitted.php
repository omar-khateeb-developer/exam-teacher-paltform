<?php

namespace App\Modules\ExamDelivery\Events;

use App\Modules\ExamDelivery\Models\ExamAttempt;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AttemptSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly ExamAttempt $attempt) {}
}
