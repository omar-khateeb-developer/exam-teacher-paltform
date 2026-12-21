<?php

namespace App\Modules\Reporting\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Services\AnalyticsService;
use App\Modules\People\Models\StudentProfile;
use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Services\LocalReportExportService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly LocalReportExportService $exportService,
        private readonly AnalyticsService $analyticsService,
    ) {}

    public function exportStudent(Request $request, int $studentProfileId): JsonResponse
    {
        if (! $this->tenantContext->hasPermission('reports.export')) {
            abort(403);
        }

        $validated = $request->validate([
            'format' => ['required', 'in:pdf,xlsx,csv'],
        ]);

        $orgId = $this->tenantContext->requireOrganizationId();
        $student = StudentProfile::query()->with('user')->findOrFail($studentProfileId);
        $summary = $this->analyticsService->studentSummary($orgId, $student);

        $rows = [];
        foreach ($summary['skill_mastery'] as $m) {
            $rows[] = [
                $student->global_student_code,
                $m->learningObjective?->code ?? $m->learning_objective_id,
                $m->mastery_score,
                $m->trend_status,
                $m->evidence_count,
            ];
        }

        $export = $this->exportService->generate(
            $orgId,
            $request->user()->id,
            'student',
            $validated['format'],
            "Student Report - {$student->global_student_code}",
            ['Student Code', 'Objective', 'Mastery Score', 'Trend', 'Evidence Count'],
            $rows,
            ['student_profile_id' => $student->id],
        );

        return response()->json(['data' => $export], 201);
    }

    public function download(int $exportId): StreamedResponse
    {
        if (! $this->tenantContext->hasPermission('reports.export')) {
            abort(403);
        }

        $export = ReportExport::query()->findOrFail($exportId);

        return Storage::disk('local')->download((string) $export->storage_path);
    }
}
