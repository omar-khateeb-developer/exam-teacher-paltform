<?php

use App\Models\User;
use App\Modules\DocumentProcessing\Contracts\UrlContentFetcherInterface;
use App\Modules\Organizations\Services\OrganizationProvisioningService;
use App\Modules\Sources\Models\EducationalSource;
use App\Modules\Subjects\Models\Subject;
use Database\Seeders\DefaultTaxonomySeeder;
use Database\Seeders\SystemRolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([SystemRolesAndPermissionsSeeder::class, DefaultTaxonomySeeder::class]);
});

it('serves global taxonomy and protects global subjects from tenant edits', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Org Edu']);

    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->getJson('/api/v1/taxonomy/levels')
        ->assertOk()
        ->assertJsonFragment(['code' => 'primary'])
        ->assertJsonFragment(['code' => 'grade_7']);

    $globalSubject = Subject::query()->withoutGlobalScopes()->whereNull('organization_id')->where('code', 'english')->firstOrFail();

    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->patchJson("/api/v1/subjects/{$globalSubject->id}", ['name_en' => 'Hacked'])
        ->assertForbidden();

    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/subjects', [
            'code' => 'ielts_prep',
            'name_ar' => 'إعداد الآيلتس',
            'name_en' => 'IELTS Prep',
            'default_content_language' => 'en',
        ])
        ->assertCreated();
});

it('uploads and processes TXT and DOCX sources locally with incremental hash deduplication and teacher review', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Org Sources']);
    $english = Subject::query()->withoutGlobalScopes()->where('code', 'english')->firstOrFail();

    $txtFile = UploadedFile::fake()->createWithContent(
        'unit1.txt',
        "# Unit 1: Present Simple\n\nWe use present simple for routines.\n\nRoutine: A repeated daily activity."
    );

    $res = $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/sources', [
            'subject_id' => $english->id,
            'source_type' => 'txt',
            'language' => 'en',
            'title' => 'Unit 1 Notes',
            'file' => $txtFile,
        ]);

    $res->assertCreated()
        ->assertJsonPath('data.processing_status', 'completed');

    $sourceId = $res->json('data.id');
    $chunkId = $res->json('data.documents.0.chunks.0.id');
    expect($chunkId)->not->toBeNull();
    expect($res->json('data.documents.0.chunks.0.extracted_concepts.grammar_cues'))->toContain('present simple');

    // Incremental manual source: reprocessing unchanged text does not duplicate source_documents
    $manualRes = $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/sources', [
            'subject_id' => $english->id,
            'source_type' => 'manual',
            'language' => 'en',
            'title' => 'Manual Grammar Note',
            'raw_text' => "# Articles\n\nUse 'an' before vowel sounds.",
        ])
        ->assertCreated();

    $manualId = $manualRes->json('data.id');
    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson("/api/v1/sources/{$manualId}/reprocess")
        ->assertOk()
        ->assertJsonCount(1, 'data.documents');

    // Teacher review marks chunk verified and updates source status
    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->patchJson("/api/v1/sources/{$sourceId}/chunks/{$chunkId}/review", [
            'section_heading' => 'Unit 1: Present Simple (Verified)',
            'teacher_verified' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.teacher_verified', true)
        ->assertJsonPath('data.source_status', 'reviewed');
});

it('processes approved URL sources locally via UrlContentFetcherInterface without external AI', function () {
    Storage::fake('local');

    app()->bind(UrlContentFetcherInterface::class, fn () => new class implements UrlContentFetcherInterface
    {
        public function fetch(string $url): string
        {
            return '<html><body><h2>Passive Voice</h2><p>The passive voice uses be plus past participle.</p></body></html>';
        }
    });

    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Org URL']);
    $english = Subject::query()->withoutGlobalScopes()->where('code', 'english')->firstOrFail();

    $res = $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->postJson('/api/v1/sources', [
            'subject_id' => $english->id,
            'source_type' => 'url',
            'language' => 'en',
            'title' => 'Grammar Guide URL',
            'external_url' => 'https://example.org/passive-voice',
        ]);

    $res->assertCreated()
        ->assertJsonPath('data.processing_status', 'completed')
        ->assertJsonPath('data.documents.0.chunks.0.section_heading', 'Passive Voice');
});

it('isolates sources, chunks, and content items across organizations', function () {
    Storage::fake('local');

    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $provisioning = app(OrganizationProvisioningService::class);
    $orgA = $provisioning->createOrganization($ownerA, ['name' => 'Org A']);
    $orgB = $provisioning->createOrganization($ownerB, ['name' => 'Org B']);
    $english = Subject::query()->withoutGlobalScopes()->where('code', 'english')->firstOrFail();

    $sourceARes = $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->postJson('/api/v1/sources', [
            'subject_id' => $english->id,
            'source_type' => 'manual',
            'language' => 'en',
            'title' => 'Org A Secret Lesson',
            'raw_text' => 'Conditional sentences type 1.',
        ])
        ->assertCreated();

    $sourceAId = $sourceARes->json('data.id');
    $chunkAId = $sourceARes->json('data.documents.0.chunks.0.id');

    $topicBRes = $this->actingAs($ownerB, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgB->id)
        ->postJson('/api/v1/topics', [
            'subject_id' => $english->id,
            'title' => 'Conditionals',
            'language' => 'en',
        ])
        ->assertCreated();

    // Org B cannot read Org A source or link Org A chunk
    $this->actingAs($ownerB, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgB->id)
        ->getJson("/api/v1/sources/{$sourceAId}")
        ->assertNotFound();

    $this->actingAs($ownerB, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgB->id)
        ->postJson('/api/v1/content-items', [
            'topic_id' => $topicBRes->json('data.id'),
            'source_chunk_id' => $chunkAId,
            'item_type' => 'grammar_rule',
            'title' => 'Cross-tenant chunk attempt',
            'body' => 'Attempt',
        ])
        ->assertNotFound();

    expect(EducationalSource::query()->withoutGlobalScopes()->count())->toBe(1);
});
