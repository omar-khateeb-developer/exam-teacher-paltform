<?php

namespace App\Modules\QuestionBank\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\QuestionBank\Models\QuestionBank;
use App\Modules\Subjects\Models\Subject;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class QuestionBankController extends Controller
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', QuestionBank::class);

        $banks = QuestionBank::query()->latest('id')->paginate(25);

        return response()->json([
            'data' => $banks->items(),
            'meta' => ['total' => $banks->total(), 'current_page' => $banks->currentPage()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', QuestionBank::class);

        $validated = $request->validate([
            'subject_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:200'],
            'visibility' => ['sometimes', 'in:private,organization,shared'],
        ]);

        Subject::query()->findOrFail($validated['subject_id']);

        $bank = QuestionBank::query()->create([
            'organization_id' => $this->tenantContext->requireOrganizationId(),
            'owner_user_id' => $request->user()->id,
            'subject_id' => $validated['subject_id'],
            'title' => $validated['title'],
            'visibility' => $validated['visibility'] ?? 'organization',
        ]);

        return response()->json(['data' => $bank], 201);
    }
}
