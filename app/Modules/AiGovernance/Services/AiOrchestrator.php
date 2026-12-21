<?php

namespace App\Modules\AiGovernance\Services;

use App\Modules\AiGovernance\Contracts\ExternalAiProviderInterface;
use App\Modules\AiGovernance\Contracts\LocalModelGatewayInterface;
use App\Modules\AiGovernance\Models\AiOrganizationPolicy;
use App\Modules\AiGovernance\Models\AiUsageLog;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\AiCreditGrant;
use Illuminate\Support\Facades\DB;

class AiOrchestrator
{
    public function __construct(
        private readonly PiiScrubber $piiScrubber,
        private readonly LocalModelGatewayInterface $localGateway,
        private readonly ExternalAiProviderInterface $externalProvider,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Central governance gateway: Local-First -> External AI (disabled by default) -> Safe Fallback.
     *
     * @param  array<int, string>  $knownPii
     * @return array{used_tier: string, status: string, output: ?string, requires_human_review: bool}
     */
    public function execute(
        int $organizationId,
        ?int $actorUserId,
        string $operationType,
        string $prompt,
        array $knownPii = [],
    ): array {
        $policy = AiOrganizationPolicy::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->first();

        $allowedOps = $policy?->allowed_operations_json ?? [];
        $scrubbedPrompt = $this->piiScrubber->scrub($prompt, $knownPii);

        // 1. Try local open-source model if enabled globally AND for the organization
        if ((bool) config('ai.local_enabled', false) && $policy?->local_model_enabled && in_array($operationType, $allowedOps, true)) {
            $localRes = $this->localGateway->generate($operationType, $scrubbedPrompt);
            if ($localRes['ok']) {
                $this->logUsage($organizationId, $actorUserId, $operationType, 'local_model', 'ollama', $localRes['model'], $localRes['input_tokens'], $localRes['output_tokens'], 0, 0, 'success');

                return [
                    'used_tier' => 'local_model',
                    'status' => 'success',
                    'output' => $localRes['output'],
                    'requires_human_review' => (bool) ($policy->require_human_approval ?? true),
                ];
            }
        }

        // 2. Enforce strict External AI gate (disabled by default!)
        if (! (bool) config('ai.external_enabled', false)) {
            $this->logUsage($organizationId, $actorUserId, $operationType, 'external_ai', null, null, 0, 0, 0, 0, 'blocked');

            return ['used_tier' => 'fallback', 'status' => 'blocked_globally_disabled', 'output' => null, 'requires_human_review' => true];
        }

        if (! $policy || ! $policy->external_ai_enabled || ! in_array($operationType, $allowedOps, true)) {
            $this->logUsage($organizationId, $actorUserId, $operationType, 'external_ai', null, null, 0, 0, 0, 0, 'blocked');

            return ['used_tier' => 'fallback', 'status' => 'blocked_by_org_policy', 'output' => null, 'requires_human_review' => true];
        }

        // 3. Enforce monthly budget + unexpired AI credits
        $monthSpend = (int) AiUsageLog::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('tier_used', 'external_ai')
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('cost_cents');

        if ($policy->monthly_budget_cents > 0 && $monthSpend >= $policy->monthly_budget_cents) {
            $this->logUsage($organizationId, $actorUserId, $operationType, 'external_ai', null, null, 0, 0, 0, 0, 'blocked');

            return ['used_tier' => 'fallback', 'status' => 'blocked_budget_exceeded', 'output' => null, 'requires_human_review' => true];
        }

        $availableCredits = $this->availableCredits($organizationId);
        if ($availableCredits < 1) {
            $this->logUsage($organizationId, $actorUserId, $operationType, 'external_ai', null, null, 0, 0, 0, 0, 'blocked');

            return ['used_tier' => 'fallback', 'status' => 'blocked_insufficient_credits', 'output' => null, 'requires_human_review' => true];
        }

        $res = $this->externalProvider->complete($operationType, $scrubbedPrompt);
        if (! $res['ok']) {
            $this->logUsage($organizationId, $actorUserId, $operationType, 'external_ai', $this->externalProvider->providerName(), $res['model'], 0, 0, 0, 0, 'failed');

            return ['used_tier' => 'fallback', 'status' => 'provider_unavailable', 'output' => null, 'requires_human_review' => true];
        }

        $this->deductCredits($organizationId, 1);
        $this->logUsage(
            $organizationId,
            $actorUserId,
            $operationType,
            'external_ai',
            $this->externalProvider->providerName(),
            $res['model'],
            $res['input_tokens'],
            $res['output_tokens'],
            $res['cost_cents'],
            1,
            'success',
        );

        return [
            'used_tier' => 'external_ai',
            'status' => 'success',
            'output' => $res['output'],
            'requires_human_review' => $policy->require_human_approval,
        ];
    }

    public function availableCredits(int $organizationId): int
    {
        return (int) AiCreditGrant::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('credits_remaining', '>', 0)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->sum('credits_remaining');
    }

    private function deductCredits(int $organizationId, int $amount): void
    {
        DB::transaction(function () use ($organizationId, $amount) {
            $remainingToDeduct = $amount;
            $grants = AiCreditGrant::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->where('credits_remaining', '>', 0)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->orderByRaw('expires_at IS NULL')
                ->orderBy('expires_at')
                ->get();

            foreach ($grants as $grant) {
                if ($remainingToDeduct <= 0) {
                    break;
                }
                $take = min($grant->credits_remaining, $remainingToDeduct);
                $grant->decrement('credits_remaining', $take);
                $remainingToDeduct -= $take;
            }
        });
    }

    private function logUsage(
        int $organizationId,
        ?int $actorUserId,
        string $operationType,
        string $tierUsed,
        ?string $provider,
        ?string $modelName,
        int $inputTokens,
        int $outputTokens,
        int $costCents,
        int $creditsDeducted,
        string $status,
    ): void {
        AiUsageLog::query()->create([
            'organization_id' => $organizationId,
            'actor_user_id' => $actorUserId,
            'operation_type' => $operationType,
            'tier_used' => $tierUsed,
            'provider' => $provider,
            'model_name' => $modelName,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'cost_cents' => $costCents,
            'credits_deducted' => $creditsDeducted,
            'status' => $status,
            'pii_scrubbed' => true,
            'created_at' => now(),
        ]);

        $this->auditLogger->record('ai.orchestrator_called', 'ai_usage', null, null, [
            'operation_type' => $operationType,
            'tier_used' => $tierUsed,
            'status' => $status,
        ], $organizationId, $actorUserId);
    }
}
