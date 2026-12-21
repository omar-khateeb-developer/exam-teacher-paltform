<?php

namespace App\Modules\Billing\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\OrganizationSubscription;
use App\Modules\Billing\Models\SubscriptionPlan;
use App\Modules\Billing\Services\SubscriptionService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly SubscriptionService $subscriptionService,
    ) {}

    public function plans(): JsonResponse
    {
        return response()->json([
            'data' => SubscriptionPlan::query()->where('is_active', true)->get(),
        ]);
    }

    public function currentSubscription(): JsonResponse
    {
        if (! $this->tenantContext->hasPermission('billing.manage')) {
            abort(403);
        }

        $sub = OrganizationSubscription::query()->with('plan')->latest('id')->first();
        $invoices = Invoice::query()->latest('id')->take(10)->get();

        return response()->json([
            'data' => ['subscription' => $sub, 'recent_invoices' => $invoices],
        ]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        if (! $this->tenantContext->hasPermission('billing.manage')) {
            abort(403);
        }

        $validated = $request->validate([
            'plan_code' => ['required', 'string', 'exists:subscription_plans,code'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'with_trial' => ['sometimes', 'boolean'],
            'renewal_policy' => ['sometimes', 'in:auto,manual'],
        ]);

        $plan = SubscriptionPlan::query()->where('code', $validated['plan_code'])->firstOrFail();
        $sub = $this->subscriptionService->startTrialOrSubscription(
            $this->tenantContext->requireOrganizationId(),
            $plan,
            $validated['currency'] ?? 'USD',
            $validated['with_trial'] ?? true,
            $validated['renewal_policy'] ?? 'manual',
        );

        return response()->json(['data' => $sub], 201);
    }

    public function issueInvoice(Request $request): JsonResponse
    {
        if (! $this->tenantContext->hasPermission('billing.manage')) {
            abort(403);
        }

        $validated = $request->validate([
            'subscription_id' => ['nullable', 'integer'],
            'currency' => ['required', 'string', 'size:3'],
            'subtotal_minor' => ['required', 'integer', 'min:0'],
            'tax_rate_bp' => ['sometimes', 'integer', 'min:0', 'max:5000'],
            'payment_method_type' => ['sometimes', 'in:manual,gateway,hybrid'],
        ]);

        $invoice = $this->subscriptionService->issueManualInvoice(
            $this->tenantContext->requireOrganizationId(),
            $validated['subscription_id'] ?? null,
            $validated['currency'],
            (int) $validated['subtotal_minor'],
            (int) ($validated['tax_rate_bp'] ?? 0),
            $validated['payment_method_type'] ?? 'hybrid',
        );

        return response()->json(['data' => $invoice], 201);
    }

    public function cancel(int $subscriptionId): JsonResponse
    {
        if (! $this->tenantContext->hasPermission('billing.manage')) {
            abort(403);
        }

        $sub = OrganizationSubscription::query()->findOrFail($subscriptionId);

        return response()->json(['data' => $this->subscriptionService->cancelAtPeriodEnd($sub)]);
    }
}
