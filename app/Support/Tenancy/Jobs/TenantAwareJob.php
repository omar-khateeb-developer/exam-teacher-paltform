<?php

namespace App\Support\Tenancy\Jobs;

use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

abstract class TenantAwareJob implements ShouldQueue
{
    use Queueable;

    public readonly int $tenantOrganizationId;

    public function __construct(?int $organizationId = null)
    {
        $this->tenantOrganizationId = $organizationId ?? app(TenantContext::class)->requireOrganizationId();
    }

    public function handle(): void
    {
        app(TenantContext::class)->runForOrganization(
            $this->tenantOrganizationId,
            fn () => $this->handleInTenant(),
        );
    }

    abstract protected function handleInTenant(): void;
}
