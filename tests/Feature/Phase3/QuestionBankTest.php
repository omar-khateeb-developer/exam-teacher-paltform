<?php

use App\Models\User;
use App\Modules\Organizations\Services\OrganizationProvisioningService;
use App\Modules\Subjects\Models\Subject;
use Database\Seeders\DefaultTaxonomySeeder;
use Database\Seeders\SystemRolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([SystemRolesAndPermissionsSeeder::class, DefaultTaxonomySeeder::class]);
});

it('validates question types, creates immutable versions, and enforces lifecycle transitions', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Org QBank']);
    $english = Subject::query()->withoutGlobalScopes()->where('code', 'english')->firstOrFail();

    $bankRes = $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/question-banks', ['subject_id' => $english->id, 'title' => 'Grammar Bank'])
        ->assertCreated();
    $bankId = $bankRes->json('data.id');

    // Invalid MCQ payload rejected
    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/questions', [
            'question_bank_id' => $bankId,
            'question_type' => 'mcq',
            'prompt' => ['text' => 'Choose the right form'],
            'options' => [['id' => 'a', 'text' => 'Only one option']],
            'answer_key' => ['correct_option_ids' => ['a']],
        ])
        ->assertUnprocessable();

    // Valid MCQ created as draft v1
    $qRes = $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/questions', [
            'question_bank_id' => $bankId,
            'question_type' => 'mcq',
            'prompt' => ['text' => 'She ____ to school every day.'],
            'options' => [['id' => 'a', 'text' => 'go'], ['id' => 'b', 'text' => 'goes']],
            'answer_key' => ['correct_option_ids' => ['b']],
        ])
        ->assertCreated()
        ->assertJsonPath('data.review_status', 'draft')
        ->assertJsonPath('data.current_version.version_number', 1);

    $qId = $qRes->json('data.id');
    $v1Id = $qRes->json('data.current_version_id');

    // Cannot jump directly from draft to published
    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/questions/{$qId}/status", ['review_status' => 'published'])
        ->assertUnprocessable();

    // Valid transition chain: draft -> under_review -> approved -> published
    $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/questions/{$qId}/status", ['review_status' => 'under_review'])->assertOk();
    $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/questions/{$qId}/status", ['review_status' => 'approved'])->assertOk();
    $this->actingAs($owner, 'sanctum')->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/questions/{$qId}/status", ['review_status' => 'published'])->assertOk()
        ->assertJsonPath('data.review_status', 'published');

    // Editing creates immutable v2 and resets status to draft while preserving v1
    $editRes = $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->patchJson("/api/v1/questions/{$qId}", [
            'prompt' => ['text' => 'He ____ to work every morning.'],
        ])
        ->assertOk()
        ->assertJsonPath('data.review_status', 'draft')
        ->assertJsonPath('data.current_version.version_number', 2);

    expect($editRes->json('data.current_version_id'))->not->toBe($v1Id);
});

it('generates local draft question candidates from processed chunks with source traceability and tenant isolation', function () {
    Storage::fake('local');

    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $provisioning = app(OrganizationProvisioningService::class);
    $orgA = $provisioning->createOrganization($ownerA, ['name' => 'Org A']);
    $orgB = $provisioning->createOrganization($ownerB, ['name' => 'Org B']);
    $english = Subject::query()->withoutGlobalScopes()->where('code', 'english')->firstOrFail();

    $sourceRes = $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->postJson('/api/v1/sources', [
            'subject_id' => $english->id,
            'source_type' => 'manual',
            'language' => 'en',
            'title' => 'Vocabulary Unit',
            'raw_text' => "Habit: Something you do regularly.\nRoutine: A fixed sequence of actions.\nStudents practice daily routines every morning.",
        ])
        ->assertCreated();

    $chunkId = $sourceRes->json('data.documents.0.chunks.0.id');
    $bankARes = $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->postJson('/api/v1/question-banks', ['subject_id' => $english->id, 'title' => 'Bank A'])
        ->assertCreated();

    $genRes = $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->postJson('/api/v1/questions/generate-local', [
            'question_bank_id' => $bankARes->json('data.id'),
            'document_chunk_id' => $chunkId,
        ])
        ->assertCreated();

    expect(count($genRes->json('data')))->toBeGreaterThanOrEqual(1);
    expect($genRes->json('data.0.creation_method'))->toBe('local_algo');
    expect($genRes->json('data.0.review_status'))->toBe('draft');
    expect($genRes->json('data.0.current_version.source_references.0.source_id'))->toBe($sourceRes->json('data.id'));

    // Org B cannot access Org A question
    $qId = $genRes->json('data.0.id');
    $this->actingAs($ownerB, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgB->id)
        ->getJson("/api/v1/questions/{$qId}")
        ->assertNotFound();
});
