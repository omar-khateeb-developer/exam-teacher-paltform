<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adaptive_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('exam_attempt_id')->constrained('exam_attempts')->cascadeOnDelete();
            $table->unsignedInteger('step_number');
            $table->foreignId('selected_question_version_id')->constrained('question_versions')->restrictOnDelete();
            $table->string('algorithm_name', 60);
            $table->string('reason_code', 80);
            $table->json('input_evidence_json');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['exam_attempt_id', 'step_number'], 'adaptive_dec_attempt_step_uk');
        });

        Schema::create('skill_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('student_profile_id')->constrained('student_profiles')->cascadeOnDelete();
            $table->foreignId('learning_objective_id')->constrained('learning_objectives')->cascadeOnDelete();
            $table->foreignId('grading_result_id')->constrained('grading_results')->cascadeOnDelete();
            $table->boolean('is_correct')->nullable();
            $table->decimal('score_ratio', 5, 4);
            $table->decimal('question_difficulty', 4, 2)->default(2.50);
            $table->decimal('evidence_reliability', 4, 3)->default(1.000);
            $table->timestamp('observed_at');

            $table->unique(['grading_result_id', 'learning_objective_id'], 'skill_obs_gr_lo_uk');
            $table->index(['organization_id', 'student_profile_id', 'learning_objective_id', 'observed_at'], 'skill_obs_stu_lo_idx');
        });

        Schema::create('mastery_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('student_profile_id')->constrained('student_profiles')->cascadeOnDelete();
            $table->foreignId('learning_objective_id')->constrained('learning_objectives')->cascadeOnDelete();
            $table->decimal('mastery_score', 5, 4);
            $table->decimal('confidence', 5, 4);
            $table->string('trend_status', 25); // improving|regressing|stable|repeated_error|newly_acquired|uncertain
            $table->string('model_used', 40)->default('bkt_v1');
            $table->unsignedInteger('evidence_count');
            $table->json('evidence_refs_json');
            $table->timestamp('computed_at');

            $table->index(['organization_id', 'student_profile_id', 'learning_objective_id', 'computed_at'], 'mastery_stu_lo_time_idx');
        });

        Schema::create('remedial_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('learning_objective_id')->constrained('learning_objectives')->cascadeOnDelete();
            $table->foreignId('error_rule_id')->nullable()->constrained('error_rules')->nullOnDelete();
            $table->decimal('difficulty_level', 4, 2)->default(2.00);
            $table->json('template_json');
            $table->text('explanation_body');
            $table->boolean('is_approved')->default(false);
            $table->timestamps();
        });

        Schema::create('remedial_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('student_profile_id')->constrained('student_profiles')->cascadeOnDelete();
            $table->foreignId('learning_objective_id')->constrained('learning_objectives')->cascadeOnDelete();
            $table->foreignId('remedial_template_id')->nullable()->constrained('remedial_templates')->nullOnDelete();
            $table->foreignId('triggered_by_attempt_id')->nullable()->constrained('exam_attempts')->nullOnDelete();
            $table->string('status', 25)->default('assigned'); // assigned|in_progress|completed|reassessed
            $table->decimal('pre_mastery_score', 5, 4)->nullable();
            $table->decimal('post_mastery_score', 5, 4)->nullable();
            $table->json('exercise_payload_json')->nullable();
            $table->timestamp('assigned_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'student_profile_id', 'status'], 'remedial_org_stu_status_idx');
        });

        Schema::create('analytics_rollups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('scope_type', 30); // student|class|question|exam
            $table->unsignedBigInteger('scope_id');
            $table->string('period_key', 20);
            $table->json('metrics_json');
            $table->timestamp('computed_at');

            $table->unique(['organization_id', 'scope_type', 'scope_id', 'period_key'], 'analytics_rollups_uk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_rollups');
        Schema::dropIfExists('remedial_assignments');
        Schema::dropIfExists('remedial_templates');
        Schema::dropIfExists('mastery_snapshots');
        Schema::dropIfExists('skill_observations');
        Schema::dropIfExists('adaptive_decisions');
    }
};
