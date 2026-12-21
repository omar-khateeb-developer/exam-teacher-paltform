<?php

namespace App\Modules\AdaptiveTesting\Services;

use App\Modules\AdaptiveTesting\Contracts\AdaptiveSelectorInterface;
use App\Modules\AdaptiveTesting\Models\AdaptiveDecision;
use App\Modules\ExamDelivery\Models\ExamAttempt;
use App\Modules\Grading\Services\GradingEngineService;
use App\Modules\Mastery\Models\MasterySnapshot;
use App\Modules\QuestionBank\Models\Question;
use Illuminate\Support\Facades\DB;

class RuleBasedAdaptiveSelector implements AdaptiveSelectorInterface
{
    public function __construct(private readonly GradingEngineService $gradingEngine) {}

    public function selectNext(ExamAttempt $attempt): array
    {
        $attempt->load(['examination', 'answers.gradingResult']);
        $config = $attempt->examination->adaptive_config_json ?? [];

        $minQuestions = (int) ($config['min_questions'] ?? 3);
        $maxQuestions = (int) ($config['max_questions'] ?? 10);
        $targetMastery = (float) ($config['target_mastery'] ?? 0.85);
        $targetLoIds = $config['learning_objective_ids'] ?? [];

        $answeredCount = $attempt->answers->count();
        if ($answeredCount >= $maxQuestions) {
            return ['stop' => true, 'reason_code' => 'MAX_QUESTIONS_REACHED'];
        }

        // Grade any answered-but-ungraded items so adaptive decision uses latest evidence
        $ungradedExist = $attempt->answers->contains(fn ($a) => $a->raw_answer_json !== null && $a->gradingResult === null);
        if ($ungradedExist) {
            $this->gradingEngine->gradeAttempt($attempt, false);
            $attempt->load('answers.gradingResult');
        }

        if ($answeredCount >= $minQuestions && $targetLoIds !== []) {
            $masteries = MasterySnapshot::query()
                ->where('student_profile_id', $attempt->student_profile_id)
                ->whereIn('learning_objective_id', $targetLoIds)
                ->orderByDesc('computed_at')
                ->get()
                ->unique('learning_objective_id');

            if ($masteries->count() === count($targetLoIds) && $masteries->every(fn ($m) => $m->mastery_score >= $targetMastery)) {
                return ['stop' => true, 'reason_code' => 'TARGET_MASTERY_ACHIEVED'];
            }
        }

        // Anti-overreaction rule (Part 13.2): require >= 2 consecutive responses before major tier shift
        [$minDiff, $maxDiff, $reasonCode] = $this->computeDifficultyWindow($attempt);

        $askedQuestionIds = $attempt->answers->pluck('question_id')->all();

        $poolQuery = Question::query()
            ->with(['currentVersion.learningObjectives'])
            ->where('subject_id', $attempt->examination->subject_id)
            ->whereIn('review_status', ['approved', 'published'])
            ->whereNotIn('id', $askedQuestionIds);

        if ($targetLoIds !== []) {
            $poolQuery->whereHas('currentVersion.learningObjectives', fn ($q) => $q->whereIn('learning_objectives.id', $targetLoIds));
        }

        $candidates = $poolQuery->get()->filter(fn ($q) => $q->currentVersion !== null);
        if ($candidates->isEmpty()) {
            return ['stop' => true, 'reason_code' => 'POOL_EXHAUSTED'];
        }

        $inWindow = $candidates->filter(fn ($q) => $q->currentVersion->difficulty_level >= $minDiff && $q->currentVersion->difficulty_level <= $maxDiff);
        $selected = ($inWindow->isNotEmpty() ? $inWindow : $candidates)
            ->sortBy(fn ($q) => abs($q->currentVersion->difficulty_level - (($minDiff + $maxDiff) / 2)))
            ->first();

        $v = $selected->currentVersion;
        $stepNumber = (int) AdaptiveDecision::query()->where('exam_attempt_id', $attempt->id)->max('step_number') + 1;

        DB::transaction(function () use ($attempt, $stepNumber, $v, $reasonCode, $minDiff, $maxDiff, $candidates) {
            AdaptiveDecision::query()->create([
                'organization_id' => $attempt->organization_id,
                'exam_attempt_id' => $attempt->id,
                'step_number' => $stepNumber,
                'selected_question_version_id' => $v->id,
                'algorithm_name' => 'rule_based_v1',
                'reason_code' => $reasonCode,
                'input_evidence_json' => [
                    'answered_count' => $attempt->answers->count(),
                    'target_difficulty_window' => [$minDiff, $maxDiff],
                    'candidate_pool_count' => $candidates->count(),
                ],
                'created_at' => now(),
            ]);
        });

        return [
            'stop' => false,
            'reason_code' => $reasonCode,
            'question_snapshot' => [
                'question_id' => $selected->id,
                'question_version_id' => $v->id,
                'question_type' => $selected->question_type,
                'difficulty_level' => $v->difficulty_level,
                'max_score' => $v->max_score,
                'prompt' => $v->prompt_json,
                'options' => $v->options_json,
                'answer_key' => $v->answer_key_json,
                'grading_rules' => $v->grading_rules_json,
                'explanation' => $v->explanation_json,
                'media_paths' => $v->media_paths_json,
                'learning_objective_ids' => $v->learningObjectives->pluck('id')->values()->all(),
            ],
        ];
    }

    /**
     * @return array{0: float, 1: float, 2: string}
     */
    private function computeDifficultyWindow(ExamAttempt $attempt): array
    {
        $graded = $attempt->answers
            ->filter(fn ($a) => $a->gradingResult !== null)
            ->values();

        if ($graded->count() < 2) {
            return [2.0, 3.5, 'BASELINE_MEDIUM_DIFFICULTY'];
        }

        $lastTwo = $graded->slice(-2)->values();
        $bothCorrect = $lastTwo->every(fn ($a) => $a->gradingResult->correctness_status === 'correct');
        $bothIncorrect = $lastTwo->every(fn ($a) => $a->gradingResult->correctness_status === 'incorrect');

        if ($bothCorrect) {
            return [3.5, 5.0, 'STEP_UP_CONSECUTIVE_CORRECT'];
        }
        if ($bothIncorrect) {
            return [1.0, 2.5, 'STEP_DOWN_CONSECUTIVE_INCORRECT'];
        }

        return [2.0, 3.5, 'MAINTAIN_BALANCED_DIFFICULTY'];
    }
}
