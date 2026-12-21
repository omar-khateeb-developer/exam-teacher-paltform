<?php

namespace App\Modules\ActivityTracking\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ActivityTracking\Services\ActivityTrackingService;
use App\Modules\ExamDelivery\Models\ExamAttempt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityTrackingController extends Controller
{
    public function __construct(private readonly ActivityTrackingService $trackingService) {}

    public function ingestBatch(Request $request, int $attemptId): JsonResponse
    {
        $attempt = ExamAttempt::query()->findOrFail($attemptId);
        $studentId = $request->user()->studentProfile?->id;

        if ($studentId === null || $attempt->student_profile_id !== $studentId) {
            abort(403, __('Forbidden attempt tracking access.'));
        }

        $validated = $request->validate([
            'events' => ['required', 'array', 'min:1', 'max:100'],
            'events.*.idempotency_key' => ['required', 'uuid'],
            'events.*.event_type' => ['required', 'string', 'max:40'],
            'events.*.question_id' => ['nullable', 'integer'],
            'events.*.client_timestamp' => ['nullable', 'date'],
            'events.*.payload' => ['nullable', 'array'],
        ]);

        $sessionHash = $request->hasSession() ? hash('sha256', $request->session()->getId()) : null;
        $result = $this->trackingService->ingestBatch($attempt, $validated['events'], $sessionHash);

        return response()->json(['data' => $result]);
    }
}
