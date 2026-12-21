<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_banks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->string('title', 200);
            $table->string('visibility', 20)->default('organization'); // private|organization|shared
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'subject_id']);
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('question_bank_id')->constrained('question_banks')->cascadeOnDelete();
            $table->string('question_type', 30);
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained('topics')->nullOnDelete();
            $table->foreignId('educational_level_id')->nullable()->constrained('educational_levels')->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->string('language', 10)->default('en');
            $table->string('creation_method', 25)->default('manual'); // manual|local_algo|ai_assisted
            $table->string('review_status', 25)->default('draft'); // draft|under_review|approved|published|archived
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'review_status', 'question_type'], 'questions_org_status_type_idx');
            $table->index(['organization_id', 'question_bank_id']);
        });

        Schema::create('question_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->decimal('difficulty_level', 4, 2)->default(2.50);
            $table->decimal('max_score', 6, 2)->default(1.00);
            $table->json('prompt_json');
            $table->json('options_json')->nullable();
            $table->json('answer_key_json');
            $table->json('grading_rules_json')->nullable();
            $table->json('explanation_json')->nullable();
            $table->json('incorrect_explanations_json')->nullable();
            $table->json('media_paths_json')->nullable();
            $table->json('tags_json')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['question_id', 'version_number']);
            $table->index(['organization_id', 'difficulty_level']);
        });

        Schema::create('question_objective_links', function (Blueprint $table) {
            $table->foreignId('question_version_id')->constrained('question_versions')->cascadeOnDelete();
            $table->foreignId('learning_objective_id')->constrained('learning_objectives')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->decimal('weight', 4, 2)->default(1.00);

            $table->primary(['question_version_id', 'learning_objective_id'], 'q_obj_link_pk');
            $table->index(['organization_id', 'learning_objective_id'], 'q_obj_org_lo_idx');
        });

        Schema::create('question_source_refs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('question_version_id')->constrained('question_versions')->cascadeOnDelete();
            $table->foreignId('source_id')->constrained('educational_sources')->cascadeOnDelete();
            $table->foreignId('source_document_id')->nullable()->constrained('source_documents')->nullOnDelete();
            $table->unsignedInteger('page_number')->nullable();
            $table->string('section_label', 255)->nullable();
            $table->text('excerpt')->nullable();
            $table->foreignId('learning_objective_id')->nullable()->constrained('learning_objectives')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'question_version_id'], 'q_src_org_qv_idx');
        });

        Schema::create('question_approval_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->foreignId('question_version_id')->constrained('question_versions')->cascadeOnDelete();
            $table->string('from_status', 25);
            $table->string('to_status', 25);
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['organization_id', 'question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_approval_logs');
        Schema::dropIfExists('question_source_refs');
        Schema::dropIfExists('question_objective_links');
        Schema::dropIfExists('question_versions');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('question_banks');
    }
};
