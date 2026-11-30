<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Platform-level tables (no tenant scope). Managed by the Super Admin only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role', 30)->default('admin');      // super_admin | admin
            $table->string('status', 20)->default('active');   // active | inactive
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('description')->nullable();
            $table->decimal('monthly_price', 15, 3)->nullable();
            $table->decimal('yearly_price', 15, 3)->nullable();
            $table->json('billing_cycle_options');               // ["monthly","yearly"]
            $table->unsignedInteger('product_limit')->nullable();  // null = unlimited
            $table->unsignedInteger('employee_limit')->nullable(); // null = unlimited
            $table->json('features');                              // {"inventory":true,...}
            $table->string('status', 20)->default('active');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('business_name');
            $table->string('business_code', 30)->unique();
            $table->string('owner_name');
            $table->string('email');
            $table->string('mobile', 20);
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('status', 20)->default('pending');   // pending | active | suspended
            $table->text('suspension_reason')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->char('currency_code', 3)->default('INR');
            $table->string('tax_mode', 20)->default('none');    // none | standard | gst_india
            $table->string('tax_id', 30)->nullable();           // GSTIN / VAT number
            $table->string('timezone', 64)->nullable();         // null = platform timezone
            $table->unsignedSmallInteger('grace_days')->nullable(); // null = platform default
            $table->timestamp('setup_completed_at')->nullable();
            $table->boolean('is_demo')->default(false);         // seeded demo data marker
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('billing_cycle', 10);                // monthly | yearly
            $table->decimal('price', 15, 3);
            $table->char('currency_code', 3);
            $table->json('plan_snapshot');                      // limits/features at purchase
            $table->dateTime('start_date')->nullable();
            $table->dateTime('end_date')->nullable();
            $table->string('status', 20)->default('pending_payment');
            $table->foreignId('approved_by')->nullable()->constrained('platform_users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['status', 'end_date']);
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->restrictOnDelete();
            $table->decimal('amount', 15, 3);
            $table->char('currency_code', 3);
            $table->string('payment_method', 20);               // bank_transfer | cash | upi | cheque | other
            $table->string('payment_reference', 100)->nullable();
            $table->date('payment_date');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending');   // pending | approved | rejected
            $table->foreignId('recorded_by')->nullable()->constrained('platform_users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('platform_users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index('status');
        });

        Schema::create('subscription_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->restrictOnDelete();
            $table->string('action', 40);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('platform_users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('app_releases', function (Blueprint $table) {
            $table->id();
            $table->string('version_name', 30);                 // e.g. 1.0.3
            $table->unsignedInteger('version_code')->unique();  // Android versionCode
            $table->string('file_path')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->text('release_notes')->nullable();
            $table->boolean('is_mandatory')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamp('released_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_releases');
        Schema::dropIfExists('subscription_history');
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('tenants');
        Schema::dropIfExists('subscription_plans');
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('platform_users');
    }
};
