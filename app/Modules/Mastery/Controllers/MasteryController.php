<?php

namespace App\Modules\Mastery\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mastery\Models\MasterySnapshot;
use App\Modules\People\Models\StudentProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class MasteryController extends Controller
{
    public function timeline(int $studentProfileId): JsonResponse
    {
        $student = StudentProfile::query()->findOrFail($studentProfileId);
        Gate::authorize('view', $student);

        $snapshots = MasterySnapshot::query()
            ->with('learningObjective:id,code,title')
            ->where('student_profile_id', $student->id)
            ->orderByDesc('computed_at')
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $snapshots]);
    }
}
