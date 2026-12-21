<?php

namespace App\Modules\Remedial\Services;

use App\Modules\LearningObjectives\Models\LearningObjective;
use App\Modules\Mastery\Models\MasterySnapshot;
use App\Modules\Mastery\Services\MasteryEstimationService;
use App\Modules\People\Models\StudentProfile;
use App\Modules\Remedial\Models\RemedialAssignment;
use App\Modules\Remedial\Models\RemedialTemplate;
use Illuminate\Validation\ValidationException;

class RemedialLearningService
{
    public function __construct(private readonly MasteryEstimationService $masteryService) {}

    public function assignForWeakness(
        int $organizationId,
        StudentProfile $student,
        LearningObjective $objective,
        ?int $triggeredByAttemptId = null,
        array $variables = [],
    ): RemedialAssignment {
        $latestMastery = MasterySnapshot::query()
            ->where('student_profile_id', $student->id)
            ->where('learning_objective_id', $objective->id)
            ->orderByDesc('computed_at')
            ->first();

        // Guard against diagnosing weakness from a single unverified answer (Part 9.3 & 16)
        if ($latestMastery !== null && $latestMastery->evidence_count < 2 && empty($variables['force_teacher_override'])) {
            throw ValidationException::withMessages([
                'learning_objective_id' => [__('Insufficient evidence (< 2 observations) to assign automated remediation.')],
            ]);
        }

        $template = RemedialTemplate::query()
            ->where('learning_objective_id', $objective->id)
            ->where('is_approved', true)
            ->orderByRaw('organization_id IS NULL')
            ->first();

        $exercisePayload = $template
            ? $this->substituteVariables($template->template_json, array_merge(['objective_title' => $objective->title], $variables))
            : [
                'type' => 'guided_practice',
                'prompt' => "Targeted practice for: {$objective->title}",
                'explanation' => $objective->description ?? $objective->title,
            ];

        return RemedialAssignment::query()->create([
            'organization_id' => $organizationId,
            'student_profile_id' => $student->id,
            'learning_objective_id' => $objective->id,
            'remedial_template_id' => $template?->id,
            'triggered_by_attempt_id' => $triggeredByAttemptId,
            'status' => 'assigned',
            'pre_mastery_score' => $latestMastery?->mastery_score,
            'exercise_payload_json' => $exercisePayload,
            'assigned_at' => now(),
        ]);
    }

    public function completeAndReassess(RemedialAssignment $assignment): RemedialAssignment
    {
        $post = $this->masteryService->recomputeMastery(
            $assignment->organization_id,
            $assignment->student_profile_id,
            $assignment->learning_objective_id,
        );

        $assignment->update([
            'status' => 'reassessed',
            'completed_at' => $assignment->completed_at ?? now(),
            'post_mastery_score' => $post?->mastery_score ?? $assignment->pre_mastery_score,
        ]);

        return $assignment->fresh();
    }

    private function substituteVariables(array $template, array $variables): array
    {
        array_walk_recursive($template, function (&$val) use ($variables) {
            if (! is_string($val)) {
                return;
            }
            foreach ($variables as $key => $replacement) {
                if (is_scalar($replacement)) {
                    $val = str_replace('{{'.$key.'}}', (string) $replacement, $val);
                }
            }
        });

        return $template;
    }
}
