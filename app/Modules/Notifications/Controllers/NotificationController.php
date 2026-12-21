<?php

namespace App\Modules\Notifications\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Models\TenantNotification;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $this->tenantContext->requireOrganizationId();

        $notifications = TenantNotification::query()
            ->where('organization_id', $orgId)
            ->where('user_id', $request->user()->id)
            ->latest('created_at')
            ->paginate(25);

        return response()->json(['data' => $notifications->items()]);
    }

    public function markRead(Request $request, string $notificationId): JsonResponse
    {
        $orgId = $this->tenantContext->requireOrganizationId();

        $notification = TenantNotification::query()
            ->where('organization_id', $orgId)
            ->where('user_id', $request->user()->id)
            ->findOrFail($notificationId);

        $notification->update(['read_at' => now()]);

        return response()->json(['data' => $notification]);
    }
}
