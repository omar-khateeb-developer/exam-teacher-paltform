<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('global_student_code', 40)->unique();
            $table->unsignedSmallInteger('birth_year')->nullable();
            $table->boolean('is_minor')->default(true);
            $table->string('guardian_consent_status', 20)->default('pending'); // pending|approved|not_required
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('teacher_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->boolean('is_independent')->default(false);
            $table->string('specialization', 150)->nullable();
            $table->text('bio')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('parent_student_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('student_profile_id')->constrained('student_profiles')->cascadeOnDelete();
            $table->string('relationship', 30)->default('guardian');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['parent_user_id', 'student_profile_id']);
        });

        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('organization_branches')->nullOnDelete();
            $table->string('academic_year', 20);
            $table->string('name', 150);
            $table->string('code', 50)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'academic_year', 'status']);
        });

        Schema::create('class_teachers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('teacher_profile_id')->constrained('teacher_profiles')->cascadeOnDelete();
            $table->boolean('is_primary')->default(true);
            $table->timestamps();

            $table->unique(['class_id', 'teacher_profile_id']);
            $table->index(['organization_id', 'teacher_profile_id']);
        });

        Schema::create('class_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('student_profile_id')->constrained('student_profiles')->cascadeOnDelete();
            $table->string('status', 20)->default('active'); // active|completed|withdrawn
            $table->timestamp('enrolled_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['class_id', 'student_profile_id']);
            $table->index(['organization_id', 'student_profile_id', 'status'], 'enrollments_org_student_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_enrollments');
        Schema::dropIfExists('class_teachers');
        Schema::dropIfExists('classes');
        Schema::dropIfExists('parent_student_links');
        Schema::dropIfExists('teacher_profiles');
        Schema::dropIfExists('student_profiles');
    }
};
