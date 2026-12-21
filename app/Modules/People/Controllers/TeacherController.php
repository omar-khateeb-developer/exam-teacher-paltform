<?php

namespace App\Modules\People\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Memberships\Models\OrganizationMembership;
use App\Modules\Memberships\Services\MembershipService;
use App\Modules\People\Models\TeacherProfile;
use App\Modules\People\Resources\TeacherResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class TeacherController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly MembershipService $membershipService,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', TeacherProfile::class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $userIds = $this->tenantContext->runAsSystem(fn () => OrganizationMembership::query()
            ->where('organization_id', $orgId)
            ->pluck('user_id'));

        $teachers = TeacherProfile::query()
            ->whereIn('user_id', $userIds)
            ->with('user')
            ->paginate(25);

        return response()->json([
            'data' => TeacherResource::collection($teachers->items()),
            'meta' => ['total' => $teachers->total(), 'current_page' => $teachers->currentPage()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', TeacherProfile::class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'name' => ['required_without:user_id', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:30'],
            'specialization' => ['nullable', 'string', 'max:150'],
            'is_independent' => ['sometimes', 'boolean'],
            'branch_id' => ['nullable', 'integer'],
        ]);

        $profile = DB::transaction(function () use ($orgId, $validated) {
            $user = ! empty($validated['user_id'])
                ? User::query()->findOrFail($validated['user_id'])
                : User::query()->where('email', $validated['email'] ?? '')->first();

            if (! $user) {
                $user = User::query()->create([
                    'name' => $validated['name'],
                    'email' => $validated['email'] ?? null,
                    'phone' => $validated['phone'] ?? null,
                    'password' => Str::random(16),
                    'preferred_locale' => 'ar',
                    'status' => 'active',
                ]);
            }

            $teacherProfile = TeacherProfile::query()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'specialization' => $validated['specialization'] ?? null,
                    'is_independent' => $validated['is_independent'] ?? false,
                ]
            );

            $this->membershipService->assignMember($orgId, $user, 'teacher', $validated['branch_id'] ?? null);

            return $teacherProfile->load('user');
        });

        return response()->json(['data' => new TeacherResource($profile)], 201);
    }

    public function show(int $teacherProfileId): JsonResponse
    {
        $teacher = TeacherProfile::query()->with('user')->findOrFail($teacherProfileId);
        Gate::authorize('view', $teacher);

        return response()->json(['data' => new TeacherResource($teacher)]);
    }
}
