<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\ErrorDetection\Models\DetectedError;
use App\Modules\ErrorDetection\Models\ErrorRule;
use App\Modules\Grading\Models\GradingResult;
use App\Modules\Organizations\Services\OrganizationProvisioningService;
use App\Modules\People\Services\StudentOnboardingService;
use App\Modules\QuestionBank\Models\QuestionBank;
use App\Modules\QuestionBank\Services\QuestionLifecycleService;
use App\Modules\QuestionBank\Services\QuestionService;
use App\Modules\Subjects\Models\Subject;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DefaultErrorRulesSeeder;
use Database\Seeders\DefaultTaxonomySeeder;
use Database\Seeders\SystemRolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([
        SystemRolesAndPermissionsSeeder::class,
        DefaultTaxonomySeeder::class,
        DefaultErrorRulesSeeder::class,
    ]);
});

it('grades objective questions deterministically, detects English grammar errors, and queues uncertain answers for teacher review', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Org Grading']);
    $english = Subject::query()->withoutGlobalScopes()->where('code', 'english')->firstOrFail();

    $qIds = app(TenantContext::class)->runForOrganization($org->id, function () use ($org, $owner, $english) {
        $bank = QuestionBank::query()->create([
            'organization_id' => $org->id,
            'owner_user_id' => $owner->id,
            'subject_id' => $english->id,
            'title' => 'Grading Bank',
        ]);
        $qs = app(QuestionService::class);
        $lc = app(QuestionLifecycleService::class);

        $q1 = $qs->create($org->id, $owner->id, [
            'question_bank_id' => $bank->id,
            'question_type' => 'mcq',
            'max_score' => 2.0,
            'prompt' => ['text' => 'Pick the verb'],
            'options' => [['id' => 'a', 'text' => 'go'], ['id' => 'b', 'text' => 'goes']],
            'answer_key' => ['correct_option_ids' => ['b']],
        ]);
        $q2 = $qs->create($org->id, $owner->id, [
            'question_bank_id' => $bank->id,
            'question_type' => 'sentence_correction',
            'max_score' => 3.0,
            'prompt' => ['incorrect_sentence' => 'She go to school yesterday.'],
            'answer_key' => ['accepted_sentences' => ['She went to school yesterday.']],
        ]);
        $q3 = $qs->create($org->id, $owner->id, [
            'question_bank_id' => $bank->id,
            'question_type' => 'essay',
            'max_score' => 5.0,
            'prompt' => ['text' => 'Write a short paragraph.'],
            'answer_key' => ['rubric' => ['clarity' => 5]],
        ]);

        foreach ([$q1, $q2, $q3] as $q) {
            $lc->transition($q, 'under_review', $owner->id);
            $lc->transition($q, 'approved', $owner->id);
            $lc->transition($q, 'published', $owner->id);
        }

        return [
            'q1_id' => $q1->id, 'v1_id' => $q1->current_version_id,
            'q2_id' => $q2->id, 'v2_id' => $q2->current_version_id,
            'q3_id' => $q3->id, 'v3_id' => $q3->current_version_id,
        ];
    });

    $examId = $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/examinations', [
            'subject_id' => $english->id,
            'title' => 'Comprehensive Grading Exam',
            'settings' => ['question_ids' => [$qIds['q1_id'], $qIds['q2_id'], $qIds['q3_id']]],
        ])
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/examinations/{$examId}/publish")->assertOk();

    $student = app(StudentOnboardingService::class)->onboardStudent($org->id, [
        'name' => 'Student Grade',
        'email' => 'grade@example.com',
    ]);

    $attemptId = $this->actingAs($student->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/examinations/{$examId}/attempts/start")
        ->assertCreated()
        ->json('data.attempt.id');

    // Answer q1 correctly, q2 with SVA error ("She go to school"), q3 essay
    $this->actingAs($student->user, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/attempts/{$attemptId}/answers", ['question_version_id' => $qIds['v1_id'], 'answer' => ['selected_option_id' => 'b']])->assertOk();
    $this->actingAs($student->user, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/attempts/{$attemptId}/answers", ['question_version_id' => $qIds['v2_id'], 'answer' => ['text' => 'She go to school']])->assertOk();
    $this->actingAs($student->user, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/attempts/{$attemptId}/answers", ['question_version_id' => $qIds['v3_id'], 'answer' => ['text' => 'My essay response.']])->assertOk();

    // Submit triggers deterministic grading + English error detection; essay remains pending_review
    $submitRes = $this->actingAs($student->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/attempts/{$attemptId}/submit")
        ->assertOk()
        ->assertJsonPath('data.status', 'submitted')
        ->assertJsonPath('data.total_score', 2);

    expect(DetectedError::query()->withoutGlobalScopes()->where('student_profile_id', $student->id)->count())->toBeGreaterThanOrEqual(1);

    // Teacher reviews pending essay and overrides score to 4.5 -> attempt transitions to graded (total 6.5)
    $pendingRes = $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->getJson('/api/v1/grading/pending')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $gradingResultId = $pendingRes->json('data.0.id');

    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/grading/results/{$gradingResultId}/review", [
            'final_score' => 4.5,
            'correctness_status' => 'partial',
            'notes' => 'Good structure, minor grammar errors.',
        ])
        ->assertOk()
        ->assertJsonPath('data.review_status', 'teacher_overridden')
        ->assertJsonPath('data.final_score', 4.5);

    expect(AuditLog::query()->where('organization_id', $org->id)->where('action', 'grading.overridden')->exists())->toBeTrue();
    expect(GradingResult::query()->withoutGlobalScopes()->find($gradingResultId)->auto_score)->toBe(0.0);
});

it('allows teachers to create and test custom English error rules while protecting global rules', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Org Rules']);
    $globalRule = ErrorRule::query()->withoutGlobalScopes()->whereNull('organization_id')->firstOrFail();

    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->patchJson("/api/v1/error-rules/{$globalRule->id}", ['name' => 'Modified Global'])
        ->assertForbidden();

    $ruleRes = $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/error-rules', [
            'code' => 'CUSTOM_PREPOSITION_ON_NIGHT',
            'name' => 'In/At Night Preposition',
            'description' => 'Detects "in night" instead of "at night".',
            'grammar_topic' => 'Prepositions',
            'detection_logic_json' => ['regex' => '/\bin\s+night\b/i', 'confidence' => 0.85],
            'positive_examples_json' => ['at night'],
            'negative_examples_json' => ['in night'],
            'explanation' => 'Use "at night" rather than "in night".',
        ])
        ->assertCreated();

    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/error-rules/{$ruleRes->json('data.id')}/test", ['sample_text' => 'I study in night.'])
        ->assertOk()
        ->assertJsonPath('data.matched', true)
        ->assertJsonPath('data.certainty_tier', 'confirmed');
});
