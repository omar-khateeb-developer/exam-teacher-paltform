<?php

use App\Models\User;
use App\Modules\ActivityTracking\Models\AttemptAnswerRevision;
use App\Modules\ActivityTracking\Models\AttemptEvent;
use App\Modules\Organizations\Services\OrganizationProvisioningService;
use App\Modules\People\Services\StudentOnboardingService;
use App\Modules\QuestionBank\Models\QuestionBank;
use App\Modules\QuestionBank\Services\QuestionLifecycleService;
use App\Modules\QuestionBank\Services\QuestionService;
use App\Modules\Subjects\Models\Subject;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DefaultTaxonomySeeder;
use Database\Seeders\SystemRolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([SystemRolesAndPermissionsSeeder::class, DefaultTaxonomySeeder::class]);
});

function createPublishedQuestion(int $orgId, int $actorId, int $subjectId): array
{
    return app(TenantContext::class)->runForOrganization($orgId, function () use ($orgId, $actorId, $subjectId) {
        $bank = QuestionBank::query()->create([
            'organization_id' => $orgId,
            'owner_user_id' => $actorId,
            'subject_id' => $subjectId,
            'title' => 'Test Bank',
        ]);

        $qService = app(QuestionService::class);
        $lifecycle = app(QuestionLifecycleService::class);

        $q = $qService->create($orgId, $actorId, [
            'question_bank_id' => $bank->id,
            'question_type' => 'mcq',
            'prompt' => ['text' => 'Original Prompt v1'],
            'options' => [['id' => 'a', 'text' => 'Option A'], ['id' => 'b', 'text' => 'Option B']],
            'answer_key' => ['correct_option_ids' => ['b']],
        ]);

        $lifecycle->transition($q, 'under_review', $actorId);
        $lifecycle->transition($q, 'approved', $actorId);
        $lifecycle->transition($q, 'published', $actorId);

        return ['question' => $q->fresh('currentVersion'), 'v1_id' => $q->current_version_id];
    });
}

it('freezes exam snapshots so later question edits do not mutate historical attempts', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Org Exam']);
    $english = Subject::query()->withoutGlobalScopes()->where('code', 'english')->firstOrFail();

    $qInfo = createPublishedQuestion($org->id, $owner->id, $english->id);
    $qId = $qInfo['question']->id;
    $v1Id = $qInfo['v1_id'];

    $examRes = $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/examinations', [
            'subject_id' => $english->id,
            'title' => 'Midterm Grammar',
            'settings' => ['question_ids' => [$qId]],
        ])
        ->assertCreated();

    $examId = $examRes->json('data.id');

    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/examinations/{$examId}/publish")
        ->assertOk()
        ->assertJsonPath('data.status', 'published');

    // Edit question to v2 after exam is published
    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->patchJson("/api/v1/questions/{$qId}", ['prompt' => ['text' => 'Edited Prompt v2']])
        ->assertOk();

    // Student starts exam and receives v1 prompt WITHOUT answer_key
    $studentProfile = app(StudentOnboardingService::class)->onboardStudent($org->id, [
        'name' => 'Student 1',
        'email' => 'stu1@example.com',
    ]);

    $startRes = $this->actingAs($studentProfile->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/examinations/{$examId}/attempts/start")
        ->assertCreated();

    expect($startRes->json('data.questions.0.question_version_id'))->toBe($v1Id)
        ->and($startRes->json('data.questions.0.prompt.text'))->toBe('Original Prompt v1')
        ->and($startRes->json('data.questions.0'))->not->toHaveKey('answer_key');
});

it('preserves answer revisions, deduplicates events by idempotency key, and serves live teacher monitor', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Org Track']);
    $english = Subject::query()->withoutGlobalScopes()->where('code', 'english')->firstOrFail();

    $qInfo = createPublishedQuestion($org->id, $owner->id, $english->id);
    $qId = $qInfo['question']->id;
    $v1Id = $qInfo['v1_id'];

    $examId = $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/examinations', [
            'subject_id' => $english->id,
            'title' => 'Live Tracked Exam',
            'allow_offline' => false,
            'settings' => ['question_ids' => [$qId]],
        ])
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/examinations/{$examId}/publish")
        ->assertOk();

    $studentProfile = app(StudentOnboardingService::class)->onboardStudent($org->id, [
        'name' => 'Student Track',
        'email' => 'track@example.com',
    ]);

    $attemptId = $this->actingAs($studentProfile->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/examinations/{$examId}/attempts/start")
        ->assertCreated()
        ->json('data.attempt.id');

    // Offline bundle blocked when allow_offline = false
    $this->actingAs($studentProfile->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->getJson("/api/v1/attempts/{$attemptId}/offline-bundle")
        ->assertForbidden();

    // Student saves answer A, then changes to B -> 2 immutable revisions kept
    $this->actingAs($studentProfile->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/attempts/{$attemptId}/answers", [
            'question_version_id' => $v1Id,
            'answer' => ['selected_option_id' => 'a'],
        ])
        ->assertOk();

    $this->actingAs($studentProfile->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/attempts/{$attemptId}/answers", [
            'question_version_id' => $v1Id,
            'answer' => ['selected_option_id' => 'b'],
        ])
        ->assertOk()
        ->assertJsonPath('data.revision_count', 2);

    expect(AttemptAnswerRevision::query()->withoutGlobalScopes()->where('exam_attempt_id', $attemptId)->count())->toBe(2);

    // Duplicate event idempotency check
    $idemKey = (string) Str::uuid();
    $this->actingAs($studentProfile->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/attempts/{$attemptId}/events/batch", [
            'events' => [['idempotency_key' => $idemKey, 'event_type' => 'question_viewed', 'question_id' => $qId]],
        ])
        ->assertOk()
        ->assertJsonPath('data.ingested', 1);

    $this->actingAs($studentProfile->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/attempts/{$attemptId}/events/batch", [
            'events' => [['idempotency_key' => $idemKey, 'event_type' => 'question_viewed', 'question_id' => $qId]],
        ])
        ->assertOk()
        ->assertJsonPath('data.ingested', 0)
        ->assertJsonPath('data.duplicates', 1);

    expect(AttemptEvent::query()->withoutGlobalScopes()->where('idempotency_key', $idemKey)->count())->toBe(1);

    // Teacher live monitor dashboard & timeline
    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->getJson("/api/v1/monitor/examinations/{$examId}")
        ->assertOk()
        ->assertJsonPath('data.0.attempt_id', $attemptId)
        ->assertJsonPath('data.0.answered_count', 1);

    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->getJson("/api/v1/monitor/examinations/{$examId}/attempts/{$attemptId}")
        ->assertOk()
        ->assertJsonPath('data.answers.0.revision_count', 2);

    // Student cannot open teacher monitor
    $this->actingAs($studentProfile->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->getJson("/api/v1/monitor/examinations/{$examId}")
        ->assertForbidden();
});

it('synchronizes offline exam answers and events idempotently when allow_offline is enabled', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Org Offline']);
    $english = Subject::query()->withoutGlobalScopes()->where('code', 'english')->firstOrFail();

    $qInfo = createPublishedQuestion($org->id, $owner->id, $english->id);
    $examId = $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/examinations', [
            'subject_id' => $english->id,
            'title' => 'Offline Allowed Exam',
            'allow_offline' => true,
            'settings' => ['question_ids' => [$qInfo['question']->id]],
        ])
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/examinations/{$examId}/publish")->assertOk();

    $studentProfile = app(StudentOnboardingService::class)->onboardStudent($org->id, [
        'name' => 'Offline Student',
        'email' => 'offline@example.com',
    ]);

    $attemptId = $this->actingAs($studentProfile->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/examinations/{$examId}/attempts/start")
        ->assertCreated()
        ->json('data.attempt.id');

    $this->actingAs($studentProfile->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->getJson("/api/v1/attempts/{$attemptId}/offline-bundle")
        ->assertOk()
        ->assertJsonCount(1, 'data.questions');

    $ansKey = (string) Str::uuid();
    $evKey = (string) Str::uuid();

    $this->actingAs($studentProfile->user, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/attempts/{$attemptId}/offline-sync", [
            'events' => [['idempotency_key' => $evKey, 'event_type' => 'connection_lost']],
            'answers' => [[
                'question_version_id' => $qInfo['v1_id'],
                'answer' => ['selected_option_id' => 'b'],
                'idempotency_key' => $ansKey,
            ]],
            'submit' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'graded')
        ->assertJsonPath('data.answers_synced', 1);
});
