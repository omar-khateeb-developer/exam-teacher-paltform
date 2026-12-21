<?php

use App\Models\User;
use App\Modules\AiGovernance\Contracts\ExternalAiProviderInterface;
use App\Modules\AiGovernance\Services\AiOrchestrator;
use App\Modules\AiGovernance\Services\PiiScrubber;
use App\Modules\Billing\Models\AiCreditGrant;
use App\Modules\Billing\Models\SubscriptionPlan;
use App\Modules\Notifications\Services\TenantNotificationService;
use App\Modules\Organizations\Services\OrganizationProvisioningService;
use App\Modules\People\Services\StudentOnboardingService;
use Database\Seeders\SystemRolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(SystemRolesAndPermissionsSeeder::class);
});

it('keeps external AI disabled by default, scrubs PII, and enforces org AI policies and credit balances', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioningService::class)->createOrganization($owner, ['name' => 'Org AI']);

    // Default state: globally disabled
    $orchestrator = app(AiOrchestrator::class);
    $res = $orchestrator->execute($org->id, $owner->id, 'question_suggest', 'Student Ali ali@example.com STU-12345');
    expect($res['status'])->toBe('blocked_globally_disabled')
        ->and($res['requires_human_review'])->toBeTrue();

    // PII Scrubber test
    $scrubbed = (new PiiScrubber)->scrub('Name: Ali Hassan, Email: ali@test.com, Phone: +966501234567, Code: STU-ABC12345', ['Ali Hassan']);
    expect($scrubbed)->not->toContain('ali@test.com')
        ->and($scrubbed)->not->toContain('966501234567')
        ->and($scrubbed)->not->toContain('STU-ABC12345')
        ->and($scrubbed)->not->toContain('Ali Hassan');

    // Enable globally & configure org policy, but zero credits -> blocked_insufficient_credits
    config()->set('ai.external_enabled', true);

    $this->actingAs($owner, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $org->id)
        ->putJson('/api/v1/ai-policy', [
            'external_ai_enabled' => true,
            'local_model_enabled' => false,
            'allowed_operations_json' => ['question_suggest'],
            'monthly_budget_cents' => 5000,
        ])
        ->assertOk();

    $blockedNoCredits = app(AiOrchestrator::class)->execute($org->id, $owner->id, 'question_suggest', 'Prompt');
    expect($blockedNoCredits['status'])->toBe('blocked_insufficient_credits');

    // Grant credits and mock ExternalAiProviderInterface -> succeeds and deducts 1 credit
    AiCreditGrant::query()->create([
        'organization_id' => $org->id,
        'source_type' => 'topup',
        'credits_granted' => 5,
        'credits_remaining' => 5,
        'expires_at' => now()->addDays(30),
    ]);

    app()->bind(ExternalAiProviderInterface::class, fn () => new class implements ExternalAiProviderInterface
    {
        public function providerName(): string
        {
            return 'mock_llm';
        }

        public function complete(string $operationType, string $anonymizedPrompt): array
        {
            return ['ok' => true, 'output' => 'Generated suggestion', 'model' => 'mock-1', 'input_tokens' => 20, 'output_tokens' => 15, 'cost_cents' => 2];
        }
    });

    $okRes = app(AiOrchestrator::class)->execute($org->id, $owner->id, 'question_suggest', 'Explain present simple for STU-99999');
    expect($okRes['status'])->toBe('success')
        ->and($okRes['used_tier'])->toBe('external_ai')
        ->and(app(AiOrchestrator::class)->availableCredits($org->id))->toBe(4);
});

it('manages hybrid subscriptions, tax invoices, end-of-period cancellation, and local CSV/XLSX/PDF exports', function () {
    Storage::fake('local');

    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $provisioning = app(OrganizationProvisioningService::class);
    $orgA = $provisioning->createOrganization($ownerA, ['name' => 'Org Billing A']);
    $orgB = $provisioning->createOrganization($ownerB, ['name' => 'Org Billing B']);

    SubscriptionPlan::query()->create([
        'code' => 'pro_monthly',
        'name_ar' => 'الباقة الاحترافية',
        'name_en' => 'Pro Monthly',
        'billing_cycle' => 'monthly',
        'trial_days' => 14,
        'grace_days' => 7,
        'storage_limit_mb' => 5120,
        'included_ai_credits' => 100,
        'entitlements_json' => ['custom_branding' => true],
        'is_active' => true,
    ]);

    $subRes = $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->postJson('/api/v1/billing/subscribe', [
            'plan_code' => 'pro_monthly',
            'currency' => 'SAR',
            'with_trial' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'trial');

    $subId = $subRes->json('data.id');

    $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->postJson('/api/v1/billing/invoices', [
            'subscription_id' => $subId,
            'currency' => 'SAR',
            'subtotal_minor' => 10000,
            'tax_rate_bp' => 1500, // 15% VAT
            'payment_method_type' => 'hybrid',
        ])
        ->assertCreated()
        ->assertJsonPath('data.tax_minor', 1500)
        ->assertJsonPath('data.total_minor', 11500);

    $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->postJson("/api/v1/billing/subscriptions/{$subId}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'canceled_at_period_end')
        ->assertJsonPath('data.cancel_at_period_end', true);

    // Local report exports (CSV, XLSX, PDF) + cross-tenant download isolation
    $student = app(StudentOnboardingService::class)->onboardStudent($orgA->id, ['name' => 'Report Stu', 'email' => 'rep@example.com']);

    foreach (['csv', 'xlsx', 'pdf'] as $fmt) {
        $expRes = $this->actingAs($ownerA, 'sanctum')
            ->withHeader('X-Organization-Id', (string) $orgA->id)
            ->postJson("/api/v1/reports/students/{$student->id}/export", ['format' => $fmt])
            ->assertCreated()
            ->assertJsonPath('data.format', $fmt);

        $exportId = $expRes->json('data.id');
        $path = $expRes->json('data.storage_path');
        Storage::disk('local')->assertExists($path);

        if ($fmt === 'pdf') {
            expect(Storage::disk('local')->get($path))->toStartWith('%PDF-1.4');
        }

        // Org B cannot download Org A export
        $this->actingAs($ownerB, 'sanctum')
            ->withHeader('X-Organization-Id', (string) $orgB->id)
            ->get("/api/v1/reports/exports/{$exportId}/download")
            ->assertNotFound();
    }

    // Notifications & SuperAdmin checks
    app(TenantNotificationService::class)->send($orgA->id, $ownerA->id, 'review_needed', ['count' => 1]);
    $this->actingAs($ownerA, 'sanctum')
        ->withHeader('X-Organization-Id', (string) $orgA->id)
        ->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($ownerA, 'sanctum')->getJson('/api/v1/admin/organizations')->assertForbidden();

    $superAdmin = User::factory()->create(['is_super_admin' => true]);
    $this->actingAs($superAdmin, 'sanctum')->getJson('/api/v1/admin/organizations')->assertOk();
});
