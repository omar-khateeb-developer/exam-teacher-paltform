<?php

namespace App\Modules\Billing\Services;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\AiCreditGrant;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\OrganizationSubscription;
use App\Modules\Billing\Models\SubscriptionPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SubscriptionService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function startTrialOrSubscription(
        int $organizationId,
        SubscriptionPlan $plan,
        string $currency = 'USD',
        bool $withTrial = true,
        string $renewalPolicy = 'manual',
    ): OrganizationSubscription {
        return DB::transaction(function () use ($organizationId, $plan, $currency, $withTrial, $renewalPolicy) {
            $now = now();
            $periodEnd = $plan->billing_cycle === 'annual' ? $now->copy()->addYear() : $now->copy()->addMonth();
            $trialEnd = $withTrial && $plan->trial_days > 0 ? $now->copy()->addDays($plan->trial_days) : null;

            $sub = OrganizationSubscription::query()->create([
                'organization_id' => $organizationId,
                'plan_id' => $plan->id,
                'status' => $trialEnd ? 'trial' : 'active',
                'currency' => strtoupper($currency),
                'trial_ends_at' => $trialEnd,
                'current_period_start' => $now,
                'current_period_end' => $periodEnd,
                'grace_ends_at' => $periodEnd->copy()->addDays($plan->grace_days),
                'cancel_at_period_end' => false,
                'renewal_policy' => $renewalPolicy,
            ]);

            if ($plan->included_ai_credits > 0) {
                AiCreditGrant::query()->create([
                    'organization_id' => $organizationId,
                    'source_type' => 'plan',
                    'credits_granted' => $plan->included_ai_credits,
                    'credits_remaining' => $plan->included_ai_credits,
                    'expires_at' => $periodEnd,
                ]);
            }

            $this->auditLogger->record('billing.subscription_created', 'organization_subscription', $sub->id, null, [
                'plan_code' => $plan->code,
                'status' => $sub->status,
            ], $organizationId);

            return $sub->load('plan');
        });
    }

    public function issueManualInvoice(
        int $organizationId,
        ?int $subscriptionId,
        string $currency,
        int $subtotalMinor,
        int $taxRateBp = 0,
        string $paymentMethodType = 'hybrid',
    ): Invoice {
        $taxMinor = (int) round($subtotalMinor * ($taxRateBp / 10000));
        $totalMinor = $subtotalMinor + $taxMinor;

        $invoice = Invoice::query()->create([
            'organization_id' => $organizationId,
            'subscription_id' => $subscriptionId,
            'invoice_number' => 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
            'currency' => strtoupper($currency),
            'subtotal_minor' => $subtotalMinor,
            'tax_rate_bp' => $taxRateBp,
            'tax_minor' => $taxMinor,
            'total_minor' => $totalMinor,
            'payment_method_type' => $paymentMethodType,
            'status' => 'issued',
            'issued_at' => now(),
        ]);

        $this->auditLogger->record('billing.invoice_issued', 'invoice', $invoice->id, null, [
            'invoice_number' => $invoice->invoice_number,
            'total_minor' => $totalMinor,
        ], $organizationId);

        return $invoice;
    }

    public function cancelAtPeriodEnd(OrganizationSubscription $subscription): OrganizationSubscription
    {
        $subscription->update([
            'cancel_at_period_end' => true,
            'status' => 'canceled_at_period_end',
        ]);

        $this->auditLogger->record('billing.subscription_cancel_scheduled', 'organization_subscription', $subscription->id, null, [
            'current_period_end' => $subscription->current_period_end?->toIso8601String(),
        ], $subscription->organization_id);

        return $subscription->fresh();
    }

    public function grantAiCredits(int $organizationId, int $credits, string $sourceType = 'topup', ?int $expiresInDays = 90): AiCreditGrant
    {
        return AiCreditGrant::query()->create([
            'organization_id' => $organizationId,
            'source_type' => $sourceType,
            'credits_granted' => $credits,
            'credits_remaining' => $credits,
            'expires_at' => $expiresInDays ? now()->addDays($expiresInDays) : null,
        ]);
    }
}
