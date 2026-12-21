<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('report_type', 40);
            $table->string('format', 10); // pdf|xlsx|csv
            $table->json('filters_json')->nullable();
            $table->string('status', 20)->default('pending'); // pending|completed|failed
            $table->string('storage_path', 500)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 120);
            $table->json('data_json');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'organization_id', 'read_at'], 'notif_user_org_read_idx');
        });

        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name_ar', 120);
            $table->string('name_en', 120);
            $table->string('billing_cycle', 20)->default('monthly');
            $table->unsignedSmallInteger('trial_days')->default(14);
            $table->unsignedSmallInteger('grace_days')->default(7);
            $table->unsignedInteger('storage_limit_mb')->default(1024);
            $table->unsignedInteger('included_ai_credits')->default(0);
            $table->json('entitlements_json');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('organization_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('status', 25)->default('trial'); // trial|active|grace|canceled_at_period_end|expired
            $table->char('currency', 3)->default('USD');
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start');
            $table->timestamp('current_period_end');
            $table->timestamp('grace_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->string('renewal_policy', 25)->default('manual');
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        Schema::create('ai_credit_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('source_type', 25); // plan|topup|manual
            $table->unsignedInteger('credits_granted');
            $table->unsignedInteger('credits_remaining');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'expires_at']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('organization_subscriptions')->nullOnDelete();
            $table->string('invoice_number', 60)->unique();
            $table->char('currency', 3)->default('USD');
            $table->bigInteger('subtotal_minor');
            $table->unsignedInteger('tax_rate_bp')->default(0);
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('total_minor');
            $table->string('payment_method_type', 25)->default('hybrid'); // manual|gateway|hybrid
            $table->string('status', 25)->default('issued'); // draft|issued|paid|void
            $table->timestamp('issued_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('ai_credit_grants');
        Schema::dropIfExists('organization_subscriptions');
        Schema::dropIfExists('subscription_plans');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('report_exports');
    }
};
