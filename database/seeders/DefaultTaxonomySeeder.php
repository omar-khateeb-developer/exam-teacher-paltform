<?php

namespace Database\Seeders;

use App\Modules\Subjects\Models\Subject;
use App\Modules\Taxonomy\Models\EducationalLevel;
use App\Modules\Taxonomy\Models\Grade;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

class DefaultTaxonomySeeder extends Seeder
{
    public function run(): void
    {
        app(TenantContext::class)->runAsSystem(function (): void {
            $this->seedTaxonomyAndSubjects();
        });
    }

    private function seedTaxonomyAndSubjects(): void
    {
        $levels = [
            ['code' => 'primary', 'name_ar' => 'المرحلة الابتدائية', 'name_en' => 'Primary', 'sort_order' => 1, 'grades' => [
                ['code' => 'grade_1', 'name_ar' => 'الصف الأول', 'name_en' => 'Grade 1', 'sort_order' => 1],
                ['code' => 'grade_2', 'name_ar' => 'الصف الثاني', 'name_en' => 'Grade 2', 'sort_order' => 2],
                ['code' => 'grade_3', 'name_ar' => 'الصف الثالث', 'name_en' => 'Grade 3', 'sort_order' => 3],
                ['code' => 'grade_4', 'name_ar' => 'الصف الرابع', 'name_en' => 'Grade 4', 'sort_order' => 4],
                ['code' => 'grade_5', 'name_ar' => 'الصف الخامس', 'name_en' => 'Grade 5', 'sort_order' => 5],
                ['code' => 'grade_6', 'name_ar' => 'الصف السادس', 'name_en' => 'Grade 6', 'sort_order' => 6],
            ]],
            ['code' => 'middle', 'name_ar' => 'المرحلة الإعدادية / المتوسطة', 'name_en' => 'Middle School', 'sort_order' => 2, 'grades' => [
                ['code' => 'grade_7', 'name_ar' => 'الصف السابع', 'name_en' => 'Grade 7', 'sort_order' => 7],
                ['code' => 'grade_8', 'name_ar' => 'الصف الثامن', 'name_en' => 'Grade 8', 'sort_order' => 8],
                ['code' => 'grade_9', 'name_ar' => 'الصف التاسع', 'name_en' => 'Grade 9', 'sort_order' => 9],
            ]],
            ['code' => 'secondary', 'name_ar' => 'المرحلة الثانوية', 'name_en' => 'Secondary', 'sort_order' => 3, 'grades' => [
                ['code' => 'grade_10', 'name_ar' => 'الصف العاشر', 'name_en' => 'Grade 10', 'sort_order' => 10],
                ['code' => 'grade_11', 'name_ar' => 'الصف الحادي عشر', 'name_en' => 'Grade 11', 'sort_order' => 11],
                ['code' => 'grade_12', 'name_ar' => 'الصف الثاني عشر', 'name_en' => 'Grade 12', 'sort_order' => 12],
            ]],
            ['code' => 'higher_adult', 'name_ar' => 'التعليم الجامعي / العام', 'name_en' => 'Higher & Adult', 'sort_order' => 4, 'grades' => []],
        ];

        foreach ($levels as $levelData) {
            $grades = $levelData['grades'];
            unset($levelData['grades']);

            $level = EducationalLevel::query()->updateOrCreate(['code' => $levelData['code']], $levelData);

            foreach ($grades as $gradeData) {
                Grade::query()->updateOrCreate(
                    ['code' => $gradeData['code']],
                    [...$gradeData, 'educational_level_id' => $level->id]
                );
            }
        }

        $subjects = [
            ['code' => 'english', 'name_ar' => 'اللغة الإنجليزية', 'name_en' => 'English Language', 'default_content_language' => 'en'],
            ['code' => 'arabic', 'name_ar' => 'اللغة العربية', 'name_en' => 'Arabic Language', 'default_content_language' => 'ar'],
            ['code' => 'mathematics', 'name_ar' => 'الرياضيات', 'name_en' => 'Mathematics', 'default_content_language' => 'ar'],
            ['code' => 'science', 'name_ar' => 'العلوم', 'name_en' => 'Science', 'default_content_language' => 'ar'],
        ];

        foreach ($subjects as $subjectData) {
            $existing = Subject::query()->withoutGlobalScopes()
                ->whereNull('organization_id')
                ->where('code', $subjectData['code'])
                ->first();

            if (! $existing) {
                Subject::query()->withoutGlobalScopes()->create([
                    'organization_id' => null,
                    ...$subjectData,
                ]);
            }
        }
    }
}

