<?php

use App\Models\User;
use App\Modules\AdaptiveTesting\Models\AdaptiveDecision;
use App\Modules\LearningObjectives\Models\LearningObjective;
use App\Modules\Mastery\Models\MasterySnapshot;
use App\Modules\Mastery\Models\SkillObservation;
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

it('runs rule-based adaptive exam, records adaptive decisions, updates BKT mastery, and computes analytics', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Org Adaptive']);
    $english = Subject::query()->withoutGlobalScopes()->where('code', 'english')->firstOrFail();

    [$lo, $questions] = app(TenantContext::class)->runForOrganization($org->id, function () use ($org, $owner, $english) {
        $lo = LearningObjective::query()->create([
            'organization_id' => $org->id,
            'subject_id' => $english->id,
            'code' => 'LO_PRESENT_SIMPLE',
            'title' => 'Present Simple Tense',
        ]);

        $bank = QuestionBank::query()->create([
            'organization_id' => $org->id,
            'owner_user_id' => $owner->id,
            'subject_id' => $english->id,
            'title' => 'Adaptive Bank',
        ]);

        $qs = app(QuestionService::class);
        $lc = app(QuestionLifecycleService::class);

        $pool = [];
        foreach ([2.5, 2.8, 4.2, 1.5] as $idx => $diff) {
            $q = $qs->create($org->id, $owner->id, [
                'question_bank_id' => $bank->id,
                'question_type' => 'mcq',
                'difficulty_level' => $diff,
                'prompt' => ['text' => "Adaptive Q{$idx} (diff {$diff})"],
                'options' => [['id' => 'a', 'text' => 'Wrong'], ['id' => 'b', 'text' => 'Right']],
                'answer_key' => ['correct_option_ids' => ['b']],
                'learning_objective_ids' => [$lo->id],
            ]);
            $lc->transition($q, 'under_review', $owner->id);
            $lc->transition($q, 'approved', $owner->id);
            $lc->transition($q, 'published', $owner->id);
            $pool[] = $q->fresh('currentVersion');
        }

        return [$lo, $pool];
    });

    $examId = $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/examinations', [
            'subject_id' => $english->id,
            'title' => 'Adaptive Grammar Check',
            'mode' => 'adaptive',
            'adaptive_config' => [
                'min_questions' => 3,
                'max_questions' => 3,
                'learning_objective_ids' => [$lo->id],
            ],
        ])
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/examinations/{$examId}/publish")->assertOk();

    $student = app(StudentOnboardingService::class)->onboardStudent($org->id, [
        'name' => 'Adaptive Student',
        'email' => 'adaptive@example.com',
    ]);

    // Step 1: Start attempt -> selects baseline medium question
    $startRes = $this->actingAs($student->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/examinations/{$examId}/attempts/start")
        ->assertCreated();

    $attemptId = $startRes->json('data.attempt.id');
    $q1VersionId = $startRes->json('data.questions.0.question_version_id');

    // Answer Q1 correctly
    $this->actingAs($student->user, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/attempts/{$attemptId}/answers", [
            'question_version_id' => $q1VersionId,
            'answer' => ['selected_option_id' => 'b'],
        ])->assertOk();

    // Step 2: Adaptive next -> still < 2 graded items -> baseline medium
    $next2 = $this->actingAs($student->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->getJson("/api/v1/attempts/{$attemptId}/adaptive-next")
        ->assertOk()
        ->assertJsonPath('data.stop', false);

    $q2VersionId = $next2->json('data.question.question_version_id');

    // Answer Q2 correctly (now 2 consecutive correct!)
    $this->actingAs($student->user, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/attempts/{$attemptId}/answers", [
            'question_version_id' => $q2VersionId,
            'answer' => ['selected_option_id' => 'b'],
        ])->assertOk();

    // Step 3: Adaptive next -> triggers STEP_UP_CONSECUTIVE_CORRECT to hard question (diff 4.2)
    $next3 = $this->actingAs($student->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->getJson("/api/v1/attempts/{$attemptId}/adaptive-next")
        ->assertOk()
        ->assertJsonPath('data.stop', false)
        ->assertJsonPath('data.reason_code', 'STEP_UP_CONSECUTIVE_CORRECT');

    $q3VersionId = $next3->json('data.question.question_version_id');

    // Answer Q3 and submit
    $this->actingAs($student->user, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/attempts/{$attemptId}/answers", [
            'question_version_id' => $q3VersionId,
            'answer' => ['selected_option_id' => 'b'],
        ])->assertOk();

    // Step 4: Max questions reached -> stop
    $this->actingAs($student->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->getJson("/api/v1/attempts/{$attemptId}/adaptive-next")
        ->assertOk()
        ->assertJsonPath('data.stop', true)
        ->assertJsonPath('data.reason_code', 'MAX_QUESTIONS_REACHED');

    $this->actingAs($student->user, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/attempts/{$attemptId}/submit")
        ->assertOk()
        ->assertJsonPath('data.status', 'graded');

    expect(AdaptiveDecision::query()->withoutGlobalScopes()->where('exam_attempt_id', $attemptId)->count())->toBe(3);
    expect(SkillObservation::query()->withoutGlobalScopes()->where('student_profile_id', $student->id)->count())->toBe(3);

    $latestMastery = MasterySnapshot::query()->withoutGlobalScopes()
        ->where('student_profile_id', $student->id)
        ->orderByDesc('id')
        ->first();
    expect($latestMastery)->not->toBeNull()
        ->and($latestMastery->mastery_score)->toBeGreaterThan(0.75);

    // Student & Question Analytics (small sample guard: < 10 -> not statistically reliable)
    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->getJson("/api/v1/analytics/students/{$student->id}")
        ->assertOk()
        ->assertJsonPath('data.attempts_count', 1);

    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->getJson("/api/v1/analytics/questions/{$questions[0]->id}")
        ->assertOk()
        ->assertJsonPath('data.is_statistically_reliable', false);
});

it('guards against single-answer remedial diagnosis and tracks pre/post remedial mastery', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Org Remedial']);
    $english = Subject::query()->withoutGlobalScopes()->where('code', 'english')->firstOrFail();

    [$lo, $q1, $q2] = app(TenantContext::class)->runForOrganization($org->id, function () use ($org, $owner, $english) {
        $lo = LearningObjective::query()->create([
            'organization_id' => $org->id,
            'subject_id' => $english->id,
            'code' => 'LO_ARTICLES',
            'title' => 'Definite and Indefinite Articles',
        ]);
        $bank = QuestionBank::query()->create([
            'organization_id' => $org->id,
            'owner_user_id' => $owner->id,
            'subject_id' => $english->id,
            'title' => 'Articles Bank',
        ]);
        $qs = app(QuestionService::class);
        $lc = app(QuestionLifecycleService::class);
        $created = [];
        foreach ([1, 2] as $n) {
            $q = $qs->create($org->id, $owner->id, [
                'question_bank_id' => $bank->id,
                'question_type' => 'mcq',
                'prompt' => ['text' => "Article Q{$n}"],
                'options' => [['id' => 'a', 'text' => 'a'], ['id' => 'b', 'text' => 'an']],
                'answer_key' => ['correct_option_ids' => ['b']],
                'learning_objective_ids' => [$lo->id],
            ]);
            $lc->transition($q, 'under_review', $owner->id);
            $lc->transition($q, 'approved', $owner->id);
            $lc->transition($q, 'published', $owner->id);
            $created[] = $q;
        }

        return [$lo, $created[0], $created[1]];
    });

    $student = app(StudentOnboardingService::class)->onboardStudent($org->id, [
        'name' => 'Remedial Stu',
        'email' => 'remedial@example.com',
    ]);

    // 1st exam with 1 incorrect answer -> evidence_count = 1 -> automated remediation blocked
    $exam1Id = $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/examinations', ['subject_id' => $english->id, 'title' => 'Ex1', 'settings' => ['question_ids' => [$q1->id]]])
        ->json('data.id');
    $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)->postJson("/api/v1/examinations/{$exam1Id}/publish")->assertOk();
    $a1 = $this->actingAs($student->user, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)->postJson("/api/v1/examinations/{$exam1Id}/attempts/start")->json('data.attempt.id');
    $this->actingAs($student->user, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)->postJson("/api/v1/attempts/{$a1}/answers", ['question_version_id' => $q1->current_version_id, 'answer' => ['selected_option_id' => 'a']])->assertOk();
    $this->actingAs($student->user, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)->postJson("/api/v1/attempts/{$a1}/submit")->assertOk();

    $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/remedial/assign', [
            'student_profile_id' => $student->id,
            'learning_objective_id' => $lo->id,
        ])
        ->assertUnprocessable();

    // 2nd exam with another incorrect answer -> evidence_count = 2 -> remediation allowed with approved template
    $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/remedial/templates', [
            'learning_objective_id' => $lo->id,
            'template_json' => ['prompt' => 'Practice {{objective_title}} with {{example}}.'],
            'explanation_body' => 'Use an before vowel sounds.',
            'is_approved' => true,
        ])
        ->assertCreated();

    $exam2Id = $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/examinations', ['subject_id' => $english->id, 'title' => 'Ex2', 'settings' => ['question_ids' => [$q2->id]]])
        ->json('data.id');
    $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)->postJson("/api/v1/examinations/{$exam2Id}/publish")->assertOk();
    $a2 = $this->actingAs($student->user, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)->postJson("/api/v1/examinations/{$exam2Id}/attempts/start")->json('data.attempt.id');
    $this->actingAs($student->user, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)->postJson("/api/v1/attempts/{$a2}/answers", ['question_version_id' => $q2->current_version_id, 'answer' => ['selected_option_id' => 'a']])->assertOk();
    $this->actingAs($student->user, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)->postJson("/api/v1/attempts/{$a2}/submit")->assertOk();

    $assignRes = $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/remedial/assign', [
            'student_profile_id' => $student->id,
            'learning_objective_id' => $lo->id,
            'variables' => ['example' => 'an umbrella'],
        ])
        ->assertCreated();

    expect($assignRes->json('data.exercise_payload_json.prompt'))
        ->toBe('Practice Definite and Indefinite Articles with an umbrella.');

    $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/remedial/{$assignRes->json('data.id')}/complete")
        ->assertOk()
        ->assertJsonPath('data.status', 'reassessed');
});
