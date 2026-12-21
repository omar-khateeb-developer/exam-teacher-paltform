<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 255);
            $table->string('mode', 20)->default('traditional'); // traditional|adaptive
            $table->string('status', 20)->default('draft'); // draft|published|closed|archived
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedTinyInteger('max_attempts')->default(1);
            $table->boolean('allow_offline')->default(false);
            $table->json('settings_json');
            $table->json('adaptive_config_json')->nullable();
            $table->unsignedBigInteger('published_snapshot_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'status', 'starts_at'], 'exams_org_status_start_idx');
        });

        Schema::create('exam_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('examination_id')->constrained('examinations')->cascadeOnDelete();
            $table->unsignedInteger('snapshot_version');
            $table->json('config_json');
            $table->mediumText('questions_payload_json');
            $table->decimal('total_max_score', 8, 2)->default(0);
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['examination_id', 'snapshot_version']);
            $table->index(['organization_id', 'examination_id']);
        });

        Schema::create('exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('examination_id')->constrained('examinations')->cascadeOnDelete();
            $table->foreignId('exam_snapshot_id')->constrained('exam_snapshots')->restrictOnDelete();
            $table->foreignId('student_profile_id')->constrained('student_profiles')->cascadeOnDelete();
            $table->unsignedTinyInteger('attempt_number')->default(1);
            $table->string('status', 25)->default('in_progress'); // in_progress|paused|submitted|expired|graded
            $table->timestamp('started_at');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('active_time_seconds')->default(0);
            $table->unsignedInteger('elapsed_seconds')->default(0);
            $table->decimal('total_score', 8, 2)->nullable();
            $table->decimal('max_score', 8, 2)->default(0);
            $table->boolean('is_offline_synced')->default(false);
            $table->unsignedBigInteger('current_question_id')->nullable();
            $table->timestamps();

            $table->unique(['examination_id', 'student_profile_id', 'attempt_number'], 'attempts_exam_student_num_uk');
            $table->index(['organization_id', 'examination_id', 'status'], 'attempts_org_exam_status_idx');
        });

        Schema::create('attempt_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('exam_attempt_id')->constrained('exam_attempts')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->restrictOnDelete();
            $table->foreignId('question_version_id')->constrained('question_versions')->restrictOnDelete();
            $table->unsignedInteger('display_order')->default(1);
            $table->json('raw_answer_json')->nullable();
            $table->json('normalized_answer_json')->nullable();
            $table->boolean('is_flagged')->default(false);
            $table->unsignedInteger('revision_count')->default(0);
            $table->timestamp('first_viewed_at')->nullable();
            $table->timestamp('first_answered_at')->nullable();
            $table->timestamp('last_answered_at')->nullable();
            $table->unsignedInteger('active_time_seconds')->default(0);
            $table->unsignedInteger('revisit_count')->default(0);
            $table->timestamps();

            $table->unique(['exam_attempt_id', 'question_version_id'], 'attempt_answers_uk');
            $table->index(['organization_id', 'exam_attempt_id']);
        });

        Schema::create('attempt_answer_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('attempt_answer_id')->constrained('attempt_answers')->cascadeOnDelete();
            $table->foreignId('exam_attempt_id')->constrained('exam_attempts')->cascadeOnDelete();
            $table->unsignedInteger('revision_sequence');
            $table->json('previous_answer_json')->nullable();
            $table->json('new_answer_json')->nullable();
            $table->unsignedBigInteger('attempt_event_id')->nullable();
            $table->timestamp('created_at', 3)->useCurrent();

            $table->unique(['attempt_answer_id', 'revision_sequence'], 'answer_revisions_seq_uk');
            $table->index(['organization_id', 'exam_attempt_id']);
        });

        Schema::create('attempt_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('exam_attempt_id')->constrained('exam_attempts')->cascadeOnDelete();
            $table->foreignId('student_profile_id')->constrained('student_profiles')->cascadeOnDelete();
            $table->unsignedBigInteger('question_id')->nullable();
            $table->string('event_type', 40);
            $table->unsignedInteger('server_sequence');
            $table->timestamp('server_timestamp', 3);
            $table->timestamp('client_timestamp', 3)->nullable();
            $table->char('idempotency_key', 36);
            $table->char('session_token_hash', 64)->nullable();
            $table->json('payload_json')->nullable();

            $table->unique(['exam_attempt_id', 'idempotency_key'], 'attempt_events_idem_uk');
            $table->index(['exam_attempt_id', 'server_sequence'], 'attempt_events_seq_idx');
            $table->index(['organization_id', 'exam_attempt_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attempt_events');
        Schema::dropIfExists('attempt_answer_revisions');
        Schema::dropIfExists('attempt_answers');
        Schema::dropIfExists('exam_attempts');
        Schema::dropIfExists('exam_snapshots');
        Schema::dropIfExists('examinations');
    }
};
