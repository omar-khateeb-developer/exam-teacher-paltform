<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_organization_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained('organizations')->cascadeOnDelete();
            $table->boolean('external_ai_enabled')->default(false);
            $table->boolean('local_model_enabled')->default(false);
            $table->json('allowed_operations_json');
            $table->boolean('require_human_approval')->default(true);
            $table->unsignedInteger('monthly_budget_cents')->default(0);
            $table->foreignId('updated_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('operation_type', 60);
            $table->string('tier_used', 25); // local_model|external_ai
            $table->string('provider', 50)->nullable();
            $table->string('model_name', 80)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cost_cents')->default(0);
            $table->unsignedInteger('credits_deducted')->default(0);
            $table->string('status', 20); // success|blocked|failed|fallback
            $table->boolean('pii_scrubbed')->default(true);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['organization_id', 'created_at'], 'ai_usage_org_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
        Schema::dropIfExists('ai_organization_policies');
    }
};
