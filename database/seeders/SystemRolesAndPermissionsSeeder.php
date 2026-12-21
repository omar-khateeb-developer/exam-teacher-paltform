<?php

namespace Database\Seeders;

use App\Modules\Memberships\Models\Permission;
use App\Modules\Memberships\Models\Role;
use Illuminate\Database\Seeder;

class SystemRolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['module' => 'organizations', 'code' => 'organizations.view', 'description' => 'View organization settings'],
            ['module' => 'organizations', 'code' => 'organizations.update', 'description' => 'Update organization settings'],
            ['module' => 'branches', 'code' => 'branches.view', 'description' => 'View organization branches'],
            ['module' => 'branches', 'code' => 'branches.manage', 'description' => 'Create, update, and delete branches'],
            ['module' => 'memberships', 'code' => 'memberships.view', 'description' => 'View organization memberships'],
            ['module' => 'memberships', 'code' => 'memberships.manage', 'description' => 'Invite, update roles, and suspend members'],
            ['module' => 'roles', 'code' => 'roles.view', 'description' => 'View roles and permissions'],
            ['module' => 'roles', 'code' => 'roles.manage', 'description' => 'Create or customize organization roles'],
            ['module' => 'classes', 'code' => 'classes.view', 'description' => 'View classes and rosters'],
            ['module' => 'classes', 'code' => 'classes.manage', 'description' => 'Create and manage classes, teachers, and enrollments'],
            ['module' => 'students', 'code' => 'students.view', 'description' => 'View students within organization'],
            ['module' => 'students', 'code' => 'students.manage', 'description' => 'Create and update student records within organization'],
            ['module' => 'teachers', 'code' => 'teachers.view', 'description' => 'View teachers within organization'],
            ['module' => 'teachers', 'code' => 'teachers.manage', 'description' => 'Manage teacher assignments within organization'],
            ['module' => 'audit', 'code' => 'audit.view', 'description' => 'View organization audit logs'],
            ['module' => 'subjects', 'code' => 'subjects.view', 'description' => 'View subjects, topics, and learning objectives'],
            ['module' => 'subjects', 'code' => 'subjects.manage', 'description' => 'Manage organization subjects, topics, and learning objectives'],
            ['module' => 'sources', 'code' => 'sources.view', 'description' => 'View educational sources and extracted chunks'],
            ['module' => 'sources', 'code' => 'sources.manage', 'description' => 'Upload, process, and review educational sources'],
            ['module' => 'content', 'code' => 'content.view', 'description' => 'View educational content items'],
            ['module' => 'content', 'code' => 'content.manage', 'description' => 'Create and manage educational content items'],
            ['module' => 'questions', 'code' => 'questions.view', 'description' => 'View question banks and questions'],
            ['module' => 'questions', 'code' => 'questions.manage', 'description' => 'Create, edit, and generate draft questions'],
            ['module' => 'questions', 'code' => 'questions.approve', 'description' => 'Approve and publish questions'],
            ['module' => 'exams', 'code' => 'exams.view', 'description' => 'View examinations'],
            ['module' => 'exams', 'code' => 'exams.manage', 'description' => 'Create, configure, and publish examinations'],
            ['module' => 'exams', 'code' => 'exams.monitor', 'description' => 'Monitor live exam attempts and review student timelines'],
            ['module' => 'exams', 'code' => 'exams.take', 'description' => 'Take assigned examinations'],
            ['module' => 'grading', 'code' => 'grading.view', 'description' => 'View grading results'],
            ['module' => 'grading', 'code' => 'grading.review', 'description' => 'Confirm or override grading results manually'],
            ['module' => 'error_rules', 'code' => 'error_rules.manage', 'description' => 'Create, edit, and test English error detection rules'],
            ['module' => 'ai', 'code' => 'ai.manage', 'description' => 'Configure organization AI policies and view usage logs'],
            ['module' => 'reports', 'code' => 'reports.export', 'description' => 'Generate and download local reports'],
            ['module' => 'billing', 'code' => 'billing.manage', 'description' => 'Manage organization subscriptions, invoices, and AI credits'],
        ];

        $permissionIdsByCode = [];
        foreach ($permissions as $item) {
            $perm = Permission::query()->updateOrCreate(
                ['code' => $item['code']],
                ['module' => $item['module'], 'description' => $item['description']]
            );
            $permissionIdsByCode[$perm->code] = $perm->id;
        }

        $roles = [
            'org_owner' => [
                'name_ar' => 'مالك المؤسسة',
                'name_en' => 'Organization Owner',
                'permissions' => array_keys($permissionIdsByCode),
            ],
            'org_admin' => [
                'name_ar' => 'مدير المؤسسة',
                'name_en' => 'Organization Administrator',
                'permissions' => [
                    'organizations.view', 'organizations.update',
                    'branches.view', 'branches.manage',
                    'memberships.view', 'memberships.manage',
                    'roles.view',
                    'classes.view', 'classes.manage',
                    'students.view', 'students.manage',
                    'teachers.view', 'teachers.manage',
                    'audit.view',
                    'subjects.view', 'subjects.manage',
                    'sources.view', 'sources.manage',
                    'content.view', 'content.manage',
                    'questions.view', 'questions.manage', 'questions.approve',
                    'exams.view', 'exams.manage', 'exams.monitor',
                    'grading.view', 'grading.review', 'error_rules.manage',
                    'ai.manage', 'reports.export', 'billing.manage',
                ],
            ],
            'teacher' => [
                'name_ar' => 'معلم',
                'name_en' => 'Teacher',
                'permissions' => [
                    'organizations.view',
                    'branches.view',
                    'classes.view',
                    'students.view',
                    'teachers.view',
                    'subjects.view', 'subjects.manage',
                    'sources.view', 'sources.manage',
                    'content.view', 'content.manage',
                    'questions.view', 'questions.manage', 'questions.approve',
                    'exams.view', 'exams.manage', 'exams.monitor',
                    'grading.view', 'grading.review', 'error_rules.manage',
                    'reports.export',
                ],
            ],
            'student' => [
                'name_ar' => 'طالب',
                'name_en' => 'Student',
                'permissions' => [
                    'classes.view',
                    'subjects.view',
                    'content.view',
                    'exams.view',
                    'exams.take',
                ],
            ],
            'parent' => [
                'name_ar' => 'ولي أمر',
                'name_en' => 'Parent',
                'permissions' => [],
            ],
        ];

        foreach ($roles as $code => $definition) {
            $role = Role::query()->whereNull('organization_id')->where('code', $code)->first();
            if (! $role) {
                $role = Role::query()->create([
                    'organization_id' => null,
                    'code' => $code,
                    'name_ar' => $definition['name_ar'],
                    'name_en' => $definition['name_en'],
                    'is_system' => true,
                ]);
            } else {
                $role->update([
                    'name_ar' => $definition['name_ar'],
                    'name_en' => $definition['name_en'],
                    'is_system' => true,
                ]);
            }

            $ids = array_map(fn (string $permCode) => $permissionIdsByCode[$permCode], $definition['permissions']);
            $role->permissions()->sync($ids);
        }
    }
}
