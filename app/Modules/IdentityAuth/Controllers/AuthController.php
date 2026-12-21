<?php

namespace App\Modules\IdentityAuth\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\IdentityAuth\Requests\LoginRequest;
use App\Modules\IdentityAuth\Requests\RegisterRequest;
use App\Modules\IdentityAuth\Requests\SwitchOrganizationRequest;
use App\Modules\IdentityAuth\Resources\UserResource;
use App\Modules\Memberships\Models\OrganizationMembership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'preferred_locale' => $data['preferred_locale'] ?? 'ar',
            'preferred_theme' => $data['preferred_theme'] ?? 'light',
            'status' => 'active',
        ]);

        $this->auditLogger->record('user.registered', 'user', $user->id, null, [
            'name' => $user->name,
            'preferred_locale' => $user->preferred_locale,
        ], null, $user->id);

        if ($request->boolean('issue_token', true)) {
            $token = $user->createToken('api-token')->plainTextToken;

            return response()->json([
                'data' => [
                    'user' => new UserResource($user),
                    'token' => $token,
                ],
            ], 201);
        }

        Auth::login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return response()->json(['data' => ['user' => new UserResource($user)]], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $login = $data['login'];

        $user = User::query()
            ->where(fn ($q) => $q->where('email', $login)->orWhere('phone', $login))
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json([
                'error' => ['code' => 'INVALID_CREDENTIALS', 'message' => __('Invalid credentials.')],
            ], 422);
        }

        if ($user->status !== 'active') {
            return response()->json([
                'error' => ['code' => 'ACCOUNT_INACTIVE', 'message' => __('Account is not active.')],
            ], 403);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $user->load(['organizationMemberships' => fn ($q) => $q->where('status', 'active')->with(['organization', 'role'])]);

        $payload = ['user' => new UserResource($user)];

        if ($request->boolean('issue_token', false)) {
            $payload['token'] = $user->createToken($data['device_name'] ?? 'api-token')->plainTextToken;
        } else {
            Auth::login($user);
            if ($request->hasSession()) {
                $request->session()->regenerate();
                if ($user->organizationMemberships->count() === 1) {
                    $request->session()->put('active_organization_id', $user->organizationMemberships->first()->organization_id);
                }
            }
        }

        return response()->json(['data' => $payload]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user && $user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['data' => ['logged_out' => true]]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->load(['organizationMemberships' => fn ($q) => $q->where('status', 'active')->with(['organization', 'role'])]);

        $activeOrgId = $request->hasSession()
            ? $request->session()->get('active_organization_id')
            : ($request->header('X-Organization-Id') ? (int) $request->header('X-Organization-Id') : null);

        return response()->json([
            'data' => new UserResource($user),
            'meta' => ['active_organization_id' => $activeOrgId],
        ]);
    }

    public function switchOrganization(SwitchOrganizationRequest $request): JsonResponse
    {
        $user = $request->user();
        $organizationId = (int) $request->validated('organization_id');

        $membership = OrganizationMembership::query()
            ->with(['organization', 'role'])
            ->where('user_id', $user->id)
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->whereHas('organization', fn ($q) => $q->where('status', 'active'))
            ->first();

        if (! $membership) {
            return response()->json([
                'error' => ['code' => 'TENANT_ACCESS_DENIED', 'message' => __('No active membership in selected organization.')],
            ], 403);
        }

        if ($request->hasSession()) {
            $request->session()->put('active_organization_id', $organizationId);
        }

        return response()->json([
            'data' => [
                'active_organization_id' => $organizationId,
                'role_code' => $membership->role?->code,
            ],
        ]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'preferred_locale' => ['sometimes', 'in:ar,en'],
            'preferred_theme' => ['sometimes', 'in:light,dark'],
        ]);

        $user = $request->user();
        $user->update($validated);

        return response()->json(['data' => new UserResource($user)]);
    }
}
