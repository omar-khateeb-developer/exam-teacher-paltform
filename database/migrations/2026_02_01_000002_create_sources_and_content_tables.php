<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('educational_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('educational_level_id')->nullable()->constrained('educational_levels')->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained('topics')->nullOnDelete();
            $table->string('language', 10)->default('en');
            $table->string('source_type', 20); // pdf|docx|txt|manual|url
            $table->string('title', 255);
            $table->string('external_url', 500)->nullable();
            $table->mediumText('raw_text')->nullable();
            $table->string('processing_status', 25)->default('pending'); // pending|processing|completed|failed|reviewed
            $table->text('processing_error')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'processing_status'], 'sources_org_status_idx');
            $table->index(['organization_id', 'subject_id']);
        });

        Schema::create('source_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('source_id')->constrained('educational_sources')->cascadeOnDelete();
            $table->string('storage_disk', 30)->default('local');
            $table->string('storage_path', 500);
            $table->string('original_filename', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->default(0);
            $table->char('sha256_hash', 64);
            $table->unsignedInteger('page_count')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'sha256_hash']);
            $table->index(['source_id', 'sha256_hash']);
        });

        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('source_document_id')->constrained('source_documents')->cascadeOnDelete();
            $table->unsignedInteger('chunk_index');
            $table->unsignedInteger('page_number')->nullable();
            $table->string('section_heading', 255)->nullable();
            $table->mediumText('content_text');
            $table->unsignedInteger('token_estimate')->default(0);
            $table->json('extracted_concepts_json')->nullable();
            $table->boolean('teacher_verified')->default(false);
            $table->timestamps();

            $table->unique(['source_document_id', 'chunk_index']);
            $table->index(['organization_id', 'page_number']);
        });

        Schema::create('content_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained('topics')->cascadeOnDelete();
            $table->foreignId('learning_objective_id')->nullable()->constrained('learning_objectives')->nullOnDelete();
            $table->string('item_type', 30); // lesson|grammar_rule|vocabulary|explanation|example|exercise
            $table->string('title', 255);
            $table->mediumText('body');
            $table->json('metadata_json')->nullable();
            $table->foreignId('source_chunk_id')->nullable()->constrained('document_chunks')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'item_type']);
            $table->index(['organization_id', 'topic_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_items');
        Schema::dropIfExists('document_chunks');
        Schema::dropIfExists('source_documents');
        Schema::dropIfExists('educational_sources');
    }
};
