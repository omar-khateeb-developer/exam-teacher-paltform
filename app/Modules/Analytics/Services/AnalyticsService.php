<?php

namespace App\Modules\Analytics\Services;

use App\Modules\Academics\Models\SchoolClass;
use App\Modules\ErrorDetection\Models\DetectedError;
use App\Modules\ExamDelivery\Models\AttemptAnswer;
use App\Modules\ExamDelivery\Models\ExamAttempt;
use App\Modules\Grading\Models\GradingResult;
use App\Modules\Mastery\Models\MasterySnapshot;
use App\Modules\People\Models\StudentProfile;
use App\Modules\QuestionBank\Models\Question;
use App\Modules\Remedial\Models\RemedialAssignment;

class AnalyticsService
{
    public function studentSummary(int $organizationId, StudentProfile $student): array
    {
        $attempts = ExamAttempt::query()
            ->where('organization_id', $organizationId)
            ->where('student_profile_id', $student->id)
            ->whereIn('status', ['submitted', 'graded'])
            ->orderBy('started_at')
            ->get();

        $masteries = MasterySnapshot::query()
            ->with('learningObjective:id,code,title')
            ->where('student_profile_id', $student->id)
            ->orderByDesc('computed_at')
            ->get()
            ->unique('learning_objective_id')
            ->values();

        $repeatedErrors = DetectedError::query()
            ->with('rule:id,code,name,grammar_topic')
            ->where('student_profile_id', $student->id)
            ->get()
            ->groupBy('error_rule_id')
            ->map(fn ($group) => [
                'rule_code' => $group->first()->rule?->code,
                'grammar_topic' => $group->first()->rule?->grammar_topic,
                'occurrences' => $group->count(),
            ])
            ->values();

        $remedials = RemedialAssignment::query()
            ->where('student_profile_id', $student->id)
            ->latest('assigned_at')
            ->get();

        return [
            'student_profile_id' => $student->id,
            'attempts_count' => $attempts->count(),
            'average_score_ratio' => $attempts->isNotEmpty()
                ? round($attempts->avg(fn ($a) => $a->max_score > 0 ? $a->total_score / $a->max_score : 0), 4)
                : null,
            'average_active_time_seconds' => $attempts->isNotEmpty() ? (int) round($attempts->avg('active_time_seconds')) : 0,
            'skill_mastery' => $masteries,
            'weak_areas' => $masteries->filter(fn ($m) => $m->mastery_score < 0.60 && $m->evidence_count >= 2)->values(),
            'repeated_mistakes' => $repeatedErrors,
            'remedial_activities' => $remedials,
        ];
    }

    public function classroomSummary(int $organizationId, SchoolClass $class): array
    {
        $studentIds = $class->enrollments()->where('status', 'active')->pluck('student_profile_id');

        $attempts = ExamAttempt::query()
            ->where('organization_id', $organizationId)
            ->whereIn('student_profile_id', $studentIds)
            ->whereIn('status', ['submitted', 'graded'])
            ->get();

        $masteries = MasterySnapshot::query()
            ->whereIn('student_profile_id', $studentIds)
            ->orderByDesc('computed_at')
            ->get()
            ->unique(fn ($m) => $m->student_profile_id.':'.$m->learning_objective_id);

        $studentsNeedingAttention = $masteries
            ->filter(fn ($m) => $m->mastery_score < 0.55 && $m->evidence_count >= 2)
            ->pluck('student_profile_id')
            ->unique()
            ->values();

        $commonMistakes = DetectedError::query()
            ->with('rule:id,code,grammar_topic')
            ->whereIn('student_profile_id', $studentIds)
            ->get()
            ->groupBy('error_rule_id')
            ->map(fn ($g) => [
                'rule_code' => $g->first()->rule?->code,
                'grammar_topic' => $g->first()->rule?->grammar_topic,
                'count' => $g->count(),
            ])
            ->sortByDesc('count')
            ->values();

        return [
            'class_id' => $class->id,
            'enrolled_students' => $studentIds->count(),
            'graded_attempts' => $attempts->count(),
            'class_average_ratio' => $attempts->isNotEmpty()
                ? round($attempts->avg(fn ($a) => $a->max_score > 0 ? $a->total_score / $a->max_score : 0), 4)
                : null,
            'common_mistakes' => $commonMistakes,
            'students_requiring_attention' => $studentsNeedingAttention,
        ];
    }

    public function questionAnalysis(Question $question): array
    {
        $answerIds = AttemptAnswer::query()
            ->where('question_id', $question->id)
            ->pluck('id');

        $results = GradingResult::query()
            ->whereIn('attempt_answer_id', $answerIds)
            ->where('review_status', '!=', 'pending_review')
            ->get();

        $sampleCount = $results->count();
        $correctCount = $results->where('correctness_status', 'correct')->count();
        $incorrectCount = $results->where('correctness_status', 'incorrect')->count();

        // Guard against labeling a question defective on a small sample (Part 17.3)
        $statisticallyReliable = $sampleCount >= 10;
        $correctRate = $sampleCount > 0 ? round($correctCount / $sampleCount, 4) : null;

        return [
            'question_id' => $question->id,
            'sample_count' => $sampleCount,
            'is_statistically_reliable' => $statisticallyReliable,
            'correct_rate' => $correctRate,
            'incorrect_rate' => $sampleCount > 0 ? round($incorrectCount / $sampleCount, 4) : null,
            'potentially_ambiguous' => $statisticallyReliable && $correctRate !== null && $correctRate < 0.25,
        ];
    }
}
