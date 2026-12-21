<?php

namespace App\Modules\Taxonomy\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Taxonomy\Models\EducationalLevel;
use Illuminate\Http\JsonResponse;

class TaxonomyController extends Controller
{
    public function levels(): JsonResponse
    {
        $levels = EducationalLevel::query()
            ->with('grades')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (EducationalLevel $level) => [
                'id' => $level->id,
                'code' => $level->code,
                'name_ar' => $level->name_ar,
                'name_en' => $level->name_en,
                'grades' => $level->grades->map(fn ($g) => [
                    'id' => $g->id,
                    'code' => $g->code,
                    'name_ar' => $g->name_ar,
                    'name_en' => $g->name_en,
                ]),
            ]);

        return response()->json(['data' => $levels]);
    }
}
