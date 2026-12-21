<?php

namespace App\Modules\Mastery\Services;

use App\Modules\ExamDelivery\Models\ExamAttempt;
use App\Modules\Mastery\Models\MasterySnapshot;
use App\Modules\Mastery\Models\SkillObservation;
use App\Modules\QuestionBank\Models\QuestionVersion;
use Illuminate\Support\Facades\DB;

class MasteryEstimationService
{
    private const P_INIT = 0.35;

    private const P_TRANSIT = 0.15;

    private const P_GUESS = 0.20;

    private const P_SLIP = 0.10;

    public function recordFromGradedAttempt(ExamAttempt $attempt): void
    {
        $attempt->load(['answers.gradingResult']);

        $affectedObjectiveIds = [];

        DB::transaction(function () use ($attempt, &$affectedObjectiveIds) {
            foreach ($attempt->answers as $answer) {
                $result = $answer->gradingResult;
                if (! $result || $result->review_status === 'pending_review' || $result->correctness_status === 'uncertain') {
                    continue;
                }

                $version = QuestionVersion::query()
                    ->withoutGlobalScopes()
                    ->with('learningObjectives')
                    ->find($answer->question_version_id);

                if (! $version || $version->learningObjectives->isEmpty()) {
                    continue;
                }

                $max = max(0.01, (float) $result->max_score);
                $ratio = min(1.0, max(0.0, (float) $result->final_score / $max));
                $isCorrect = $result->correctness_status === 'correct' || $ratio >= 0.80;

                foreach ($version->learningObjectives as $lo) {
                    SkillObservation::query()->updateOrCreate(
                        [
                            'grading_result_id' => $result->id,
                            'learning_objective_id' => $lo->id,
                        ],
                        [
                            'organization_id' => $attempt->organization_id,
                            'student_profile_id' => $attempt->student_profile_id,
                            'is_correct' => $isCorrect,
                            'score_ratio' => round($ratio, 4),
                            'question_difficulty' => $version->difficulty_level,
                            'evidence_reliability' => $result->confidence ?? 1.0,
                            'observed_at' => now(),
                        ]
                    );

                    $affectedObjectiveIds[$lo->id] = true;
                }
            }

            foreach (array_keys($affectedObjectiveIds) as $loId) {
                $this->recomputeMastery($attempt->organization_id, $attempt->student_profile_id, (int) $loId);
            }
        });
    }

    public function recomputeMastery(int $organizationId, int $studentProfileId, int $learningObjectiveId): ?MasterySnapshot
    {
        $observations = SkillObservation::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('student_profile_id', $studentProfileId)
            ->where('learning_objective_id', $learningObjectiveId)
            ->orderBy('observed_at')
            ->orderBy('id')
            ->get();

        if ($observations->isEmpty()) {
            return null;
        }

        $pKnown = self::P_INIT;
        foreach ($observations as $obs) {
            if ($obs->score_ratio >= 0.70) {
                $num = $pKnown * (1 - self::P_SLIP);
                $den = $num + (1 - $pKnown) * self::P_GUESS;
            } else {
                $num = $pKnown * self::P_SLIP;
                $den = $num + (1 - $pKnown) * (1 - self::P_GUESS);
            }

            $posterior = $den > 0 ? ($num / $den) : $pKnown;
            $pKnown = $posterior + (1 - $posterior) * self::P_TRANSIT;
        }

        $count = $observations->count();
        $confidence = min(0.99, round(1.0 - exp(-0.45 * $count), 4));

        $previous = MasterySnapshot::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('student_profile_id', $studentProfileId)
            ->where('learning_objective_id', $learningObjectiveId)
            ->orderByDesc('computed_at')
            ->orderByDesc('id')
            ->first();

        $trend = $this->classifyTrend($observations, $pKnown, $previous?->mastery_score);

        return MasterySnapshot::query()->create([
            'organization_id' => $organizationId,
            'student_profile_id' => $studentProfileId,
            'learning_objective_id' => $learningObjectiveId,
            'mastery_score' => round($pKnown, 4),
            'confidence' => $confidence,
            'trend_status' => $trend,
            'model_used' => 'bkt_v1',
            'evidence_count' => $count,
            'evidence_refs_json' => $observations->pluck('id')->values()->all(),
            'computed_at' => now(),
        ]);
    }

    private function classifyTrend(\Illuminate\Support\Collection $observations, float $currentScore, ?float $prevScore): string
    {
        if ($observations->count() < 2) {
            return 'uncertain';
        }

        $lastTwo = $observations->slice(-2)->values();
        if ($lastTwo->every(fn ($o) => $o->score_ratio < 0.5)) {
            return 'repeated_error';
        }

        if ($prevScore === null) {
            return $currentScore >= 0.75 ? 'newly_acquired' : 'stable';
        }

        $delta = $currentScore - $prevScore;
        if ($delta >= 0.10 && $prevScore < 0.75 && $currentScore >= 0.75) {
            return 'newly_acquired';
        }
        if ($delta >= 0.05) {
            return 'improving';
        }
        if ($delta <= -0.05) {
            return 'regressing';
        }

        return 'stable';
    }
}
