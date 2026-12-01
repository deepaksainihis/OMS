<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stage 3 index review — indexes for the hot query paths that were not yet
 * covered (every index starts with tenant_id, matching the tenant scope):
 *  - orders (tenant_id, payment_status, created_at): "Payment due" tab, dashboard, reports
 *  - orders (tenant_id, created_by, created_at): sales employees' own orders, dashboard "my sales"
 *  - payment_records (tenant_id, payment_status): pending cheques
 *  - products (tenant_id, status, name): active-product search / listing order
 *  - activity_logs (tenant_id, action): activity-log filter
 *  - subscriptions (tenant_id, status, end_date): access check on every request
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['tenant_id', 'payment_status', 'created_at'], 'orders_tenant_payment_status_created_idx');
            $table->index(['tenant_id', 'created_by', 'created_at'], 'orders_tenant_creator_created_idx');
        });
        Schema::table('payment_records', function (Blueprint $table) {
            $table->index(['tenant_id', 'payment_status'], 'payment_records_tenant_status_idx');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->index(['tenant_id', 'status', 'name'], 'products_tenant_status_name_idx');
        });
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->index(['tenant_id', 'action'], 'activity_logs_tenant_action_idx');
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->index(['tenant_id', 'status', 'end_date'], 'subscriptions_tenant_status_end_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_tenant_payment_status_created_idx');
            $table->dropIndex('orders_tenant_creator_created_idx');
        });
        Schema::table('payment_records', fn (Blueprint $t) => $t->dropIndex('payment_records_tenant_status_idx'));
        Schema::table('products', fn (Blueprint $t) => $t->dropIndex('products_tenant_status_name_idx'));
        Schema::table('activity_logs', fn (Blueprint $t) => $t->dropIndex('activity_logs_tenant_action_idx'));
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropIndex('subscriptions_tenant_status_end_idx'));
    }
};
