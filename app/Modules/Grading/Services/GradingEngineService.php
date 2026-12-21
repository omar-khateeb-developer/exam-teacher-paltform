<?php

namespace App\Modules\Grading\Services;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\ErrorDetection\Services\EnglishErrorDetectorService;
use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\ExamDelivery\Models\ExamAttempt;
use App\Modules\Grading\Contracts\GradingStrategyInterface;
use App\Modules\Grading\Events\AttemptGraded;
use App\Modules\Grading\Models\GradingResult;
use App\Modules\Grading\Strategies\FillBlankGrader;
use App\Modules\Grading\Strategies\MatchingGrader;
use App\Modules\Grading\Strategies\MediaDelegatingGrader;
use App\Modules\Grading\Strategies\MultipleChoiceGrader;
use App\Modules\Grading\Strategies\OrderingGrader;
use App\Modules\Grading\Strategies\RubricBasedGrader;
use App\Modules\Grading\Strategies\SentenceCorrectionGrader;
use App\Modules\Grading\Strategies\ShortAnswerGrader;
use App\Modules\Grading\Strategies\TrueFalseGrader;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class GradingEngineService
{
    /** @var array<int, GradingStrategyInterface> */
    private array $strategies;

    public function __construct(
        private readonly EnglishErrorDetectorService $errorDetector,
        private readonly AuditLogger $auditLogger,
        MultipleChoiceGrader $mcq,
        TrueFalseGrader $tf,
        FillBlankGrader $fill,
        MatchingGrader $matching,
        OrderingGrader $ordering,
        SentenceCorrectionGrader $sentence,
        ShortAnswerGrader $short,
        RubricBasedGrader $rubric,
        MediaDelegatingGrader $media,
    ) {
        $this->strategies = [$mcq, $tf, $fill, $matching, $ordering, $sentence, $short, $rubric, $media];
    }

    public function gradeAttempt(ExamAttempt $attempt, bool $finalizeAttemptStatus = true): ExamAttempt
    {
        $attempt->load(['snapshot', 'answers']);
        $snapshotMap = collect($attempt->snapshot->questions_payload_json)->keyBy('question_version_id');

        DB::transaction(function () use ($attempt, $snapshotMap, $finalizeAttemptStatus) {
            $totalScore = 0.0;
            $hasPendingReview = false;

            foreach ($attempt->answers as $answer) {
                if (! $finalizeAttemptStatus && $answer->raw_answer_json === null) {
                    continue;
                }
                $qSnapshot = $snapshotMap->get($answer->question_version_id);
                if (! $qSnapshot) {
                    $v = \App\Modules\QuestionBank\Models\QuestionVersion::query()->with('question')->find($answer->question_version_id);
                    if (! $v || ! $v->question) {
                        continue;
                    }
                    $qSnapshot = [
                        'question_type' => $v->question->question_type,
                        'max_score' => $v->max_score,
                        'prompt' => $v->prompt_json,
                        'options' => $v->options_json,
                        'answer_key' => $v->answer_key_json,
                        'grading_rules' => $v->grading_rules_json,
                        'explanation' => $v->explanation_json,
                    ];
                }

                $strategy = $this->resolveStrategy($qSnapshot['question_type']);
                $decision = $strategy->grade($answer, $qSnapshot);

                $answer->update(['normalized_answer_json' => $decision->normalizedAnswer]);

                $result = GradingResult::query()->updateOrCreate(
                    ['attempt_answer_id' => $answer->id],
                    [
                        'organization_id' => $attempt->organization_id,
                        'exam_attempt_id' => $attempt->id,
                        'auto_score' => $decision->autoScore,
                        'final_score' => $decision->autoScore,
                        'max_score' => $decision->maxScore,
                        'correctness_status' => $decision->correctnessStatus,
                        'grading_method' => $decision->gradingMethod,
                        'confidence' => $decision->confidence,
                        'applied_rules_json' => $decision->appliedRules,
                        'explanation' => $decision->explanation,
                        'review_status' => $decision->reviewStatus,
                    ]
                );

                if ($decision->reviewStatus === 'pending_review') {
                    $hasPendingReview = true;
                }

                $totalScore += (float) $result->final_score;

                $this->detectEnglishErrors($answer, $result, $attempt->student_profile_id, $qSnapshot['question_type']);
            }

            $attemptData = ['total_score' => round($totalScore, 2)];
            if ($finalizeAttemptStatus) {
                $attemptData['status'] = $hasPendingReview ? 'submitted' : 'graded';
            }

            $attempt->update($attemptData);
        });

        $fresh = $attempt->fresh(['answers.gradingResult.detectedErrors']);
        if ($finalizeAttemptStatus) {
            AttemptGraded::dispatch($fresh);
        }

        return $fresh;
    }

    public function reviewResult(GradingResult $result, float $finalScore, string $correctnessStatus, int $reviewerUserId, ?string $notes = null): GradingResult
    {
        $finalScore = max(0.0, min($finalScore, (float) $result->max_score));
        $isOverride = abs($finalScore - (float) $result->auto_score) > 0.001;
        $reviewStatus = $isOverride ? 'teacher_overridden' : 'teacher_confirmed';

        $before = $result->only(['final_score', 'correctness_status', 'review_status']);

        DB::transaction(function () use ($result, $finalScore, $correctnessStatus, $reviewStatus, $isOverride, $reviewerUserId, $notes, $before) {
            $result->update([
                'final_score' => $finalScore,
                'correctness_status' => $correctnessStatus,
                'review_status' => $reviewStatus,
                'reviewed_by_user_id' => $reviewerUserId,
                'reviewed_at' => now(),
                'explanation' => $notes ?? $result->explanation,
            ]);

            $attempt = ExamAttempt::query()->findOrFail($result->exam_attempt_id);
            $newTotal = (float) GradingResult::query()->where('exam_attempt_id', $attempt->id)->sum('final_score');
            $stillPending = GradingResult::query()
                ->where('exam_attempt_id', $attempt->id)
                ->where('review_status', 'pending_review')
                ->exists();

            $attempt->update([
                'total_score' => round($newTotal, 2),
                'status' => $stillPending ? 'submitted' : 'graded',
            ]);

            $this->auditLogger->record(
                $isOverride ? 'grading.overridden' : 'grading.confirmed',
                'grading_result',
                $result->id,
                $before,
                $result->only(['final_score', 'correctness_status', 'review_status']),
                $result->organization_id,
                $reviewerUserId,
            );
        });

        $attempt = ExamAttempt::query()->findOrFail($result->exam_attempt_id);
        AttemptGraded::dispatch($attempt);

        return $result->fresh();
    }

    private function detectEnglishErrors(AttemptAnswer $answer, GradingResult $result, int $studentProfileId, string $questionType): void
    {
        if (! in_array($questionType, ['sentence_correction', 'short_answer', 'long_answer', 'essay', 'fill_blank'], true)) {
            return;
        }

        $raw = $answer->raw_answer_json ?? [];
        $text = $raw['text'] ?? (isset($raw['blanks']) && is_array($raw['blanks']) ? implode(' ', $raw['blanks']) : '');

        if (is_string($text) && trim($text) !== '') {
            $result->detectedErrors()->delete();
            $this->errorDetector->recordForGradingResult($result, $studentProfileId, $text);
        }
    }

    private function resolveStrategy(string $questionType): GradingStrategyInterface
    {
        foreach ($this->strategies as $strategy) {
            if ($strategy->supports($questionType)) {
                return $strategy;
            }
        }

        throw new RuntimeException("No grading strategy registered for {$questionType}");
    }
}
