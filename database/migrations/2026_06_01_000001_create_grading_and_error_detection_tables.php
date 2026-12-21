<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('attempt_answer_id')->unique()->constrained('attempt_answers')->cascadeOnDelete();
            $table->foreignId('exam_attempt_id')->constrained('exam_attempts')->cascadeOnDelete();
            $table->decimal('auto_score', 6, 2)->default(0);
            $table->decimal('final_score', 6, 2)->default(0);
            $table->decimal('max_score', 6, 2)->default(1);
            $table->string('correctness_status', 20); // correct|partial|incorrect|uncertain
            $table->string('grading_method', 30); // deterministic|local_algo|local_model|external_ai|manual
            $table->decimal('confidence', 5, 4)->nullable();
            $table->json('applied_rules_json')->nullable();
            $table->text('explanation')->nullable();
            $table->string('review_status', 25)->default('auto_accepted'); // auto_accepted|pending_review|teacher_confirmed|teacher_overridden
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'review_status'], 'grading_org_review_idx');
            $table->index(['organization_id', 'exam_attempt_id']);
        });

        Schema::create('error_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->string('code', 60);
            $table->string('name', 150);
            $table->text('description');
            $table->string('grammar_topic', 100);
            $table->foreignId('educational_level_id')->nullable()->constrained('educational_levels')->nullOnDelete();
            $table->json('detection_logic_json');
            $table->json('positive_examples_json');
            $table->json('negative_examples_json');
            $table->text('explanation');
            $table->string('correct_form_template', 255)->nullable();
            $table->unsignedInteger('rule_version')->default(1);
            $table->decimal('min_confidence', 4, 3)->default(0.700);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'code', 'rule_version'], 'error_rules_org_code_ver_uk');
            $table->index(['organization_id', 'is_active']);
        });

        Schema::create('detected_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('grading_result_id')->constrained('grading_results')->cascadeOnDelete();
            $table->foreignId('student_profile_id')->constrained('student_profiles')->cascadeOnDelete();
            $table->foreignId('error_rule_id')->nullable()->constrained('error_rules')->nullOnDelete();
            $table->string('certainty_tier', 20); // confirmed|probable|potential|unclassified
            $table->decimal('confidence', 5, 4);
            $table->json('evidence_span_json');
            $table->text('explanation');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['organization_id', 'student_profile_id', 'certainty_tier'], 'detected_err_org_stu_tier_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detected_errors');
        Schema::dropIfExists('error_rules');
        Schema::dropIfExists('grading_results');
    }
};
