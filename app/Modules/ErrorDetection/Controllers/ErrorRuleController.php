<?php

namespace App\Modules\ErrorDetection\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ErrorDetection\Models\ErrorRule;
use App\Modules\ErrorDetection\Services\EnglishErrorDetectorService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ErrorRuleController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly EnglishErrorDetectorService $detectorService,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', ErrorRule::class);

        $rules = ErrorRule::query()->orderBy('code')->get();

        return response()->json(['data' => $rules]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', ErrorRule::class);
        $orgId = $this->tenantContext->requireOrganizationId();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:60', 'alpha_dash', Rule::unique('error_rules', 'code')->where('organization_id', $orgId)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string'],
            'grammar_topic' => ['required', 'string', 'max:100'],
            'educational_level_id' => ['nullable', 'integer', 'exists:educational_levels,id'],
            'detection_logic_json' => ['required', 'array'],
            'detection_logic_json.regex' => ['required', 'string'],
            'positive_examples_json' => ['required', 'array'],
            'negative_examples_json' => ['required', 'array'],
            'explanation' => ['required', 'string'],
            'correct_form_template' => ['nullable', 'string', 'max:255'],
            'min_confidence' => ['sometimes', 'numeric', 'min:0.1', 'max:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $rule = ErrorRule::query()->create($validated);

        return response()->json(['data' => $rule], 201);
    }

    public function update(Request $request, int $ruleId): JsonResponse
    {
        $rule = ErrorRule::query()->findOrFail($ruleId);
        Gate::authorize('update', $rule);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'description' => ['sometimes', 'string'],
            'detection_logic_json' => ['sometimes', 'array'],
            'explanation' => ['sometimes', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $rule->update($validated);

        return response()->json(['data' => $rule]);
    }

    public function testRule(Request $request, int $ruleId): JsonResponse
    {
        $rule = ErrorRule::query()->findOrFail($ruleId);
        Gate::authorize('viewAny', ErrorRule::class);

        $validated = $request->validate(['sample_text' => ['required', 'string', 'max:2000']]);

        return response()->json(['data' => $this->detectorService->testSingleRule($rule, $validated['sample_text'])]);
    }
}
