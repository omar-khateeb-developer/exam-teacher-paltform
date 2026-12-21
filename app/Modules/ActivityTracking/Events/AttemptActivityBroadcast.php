<?php

namespace App\Modules\ActivityTracking\Events;

use App\Support\Tenancy\TenantPaths;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class AttemptActivityBroadcast implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $examinationId,
        public readonly int $attemptId,
        public readonly int $studentProfileId,
        public readonly string $eventType,
        public readonly ?int $questionId,
        public readonly int $serverSequence,
        public readonly string $occurredAt,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(TenantPaths::reverbMonitorChannel($this->organizationId, $this->examinationId)),
        ];
    }

    public function broadcastAs(): string
    {
        return 'attempt.activity';
    }
}
