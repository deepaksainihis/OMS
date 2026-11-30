<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orders, ledger, returns, invoices, payments, activity log.
 * Financial and inventory history is append-only: no soft deletes, and
 * foreign keys RESTRICT so nothing cascades into history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('order_number', 30);
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->json('customer_snapshot');
            $table->char('currency_code', 3);
            $table->string('tax_mode', 20);
            $table->boolean('prices_include_tax')->default(false);
            $table->boolean('is_inter_state')->default(false);  // GST: IGST instead of CGST+SGST
            $table->decimal('subtotal', 15, 3);                 // Σ line_net (after line discounts)
            $table->string('discount_type', 10)->nullable();    // fixed | percentage
            $table->decimal('discount_value', 15, 3)->nullable();
            $table->decimal('discount_amount', 15, 3)->default(0);
            $table->decimal('taxable_total', 15, 3);
            $table->decimal('tax_amount', 15, 3)->default(0);
            $table->decimal('cgst_total', 15, 3)->default(0);
            $table->decimal('sgst_total', 15, 3)->default(0);
            $table->decimal('igst_total', 15, 3)->default(0);
            $table->decimal('round_off', 15, 3)->default(0);
            $table->decimal('total_amount', 15, 3);
            $table->decimal('paid_total', 15, 3)->default(0);
            $table->decimal('refunded_total', 15, 3)->default(0);
            $table->decimal('returned_total', 15, 3)->default(0);
            $table->string('payment_status', 20)->default('unpaid');
            $table->string('order_status', 20)->default('confirmed');
            $table->string('guest_name', 100)->nullable();
            $table->text('notes')->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'order_number']);
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'customer_id']);
            $table->index(['tenant_id', 'created_by']);
            $table->index(['tenant_id', 'order_status']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            // Snapshots — never re-priced after placement.
            $table->string('product_name');
            $table->string('sku', 64);
            $table->string('unit', 10);
            $table->string('hsn_code', 20)->nullable();
            $table->decimal('unit_price', 15, 3);
            $table->decimal('quantity', 12, 3);
            $table->decimal('line_gross', 15, 3);
            $table->string('discount_type', 10)->nullable();
            $table->decimal('discount_value', 15, 3)->nullable();
            $table->decimal('discount_amount', 15, 3)->default(0);
            $table->decimal('line_net', 15, 3);
            $table->decimal('order_discount_share', 15, 3)->default(0);
            $table->string('tax_name', 50)->nullable();
            $table->decimal('tax_rate', 7, 3)->default(0);
            $table->decimal('taxable_amount', 15, 3);
            $table->decimal('tax_amount', 15, 3)->default(0);
            $table->decimal('cgst_amount', 15, 3)->default(0);
            $table->decimal('sgst_amount', 15, 3)->default(0);
            $table->decimal('igst_amount', 15, 3)->default(0);
            $table->decimal('line_total', 15, 3);
            $table->decimal('returned_quantity', 12, 3)->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'order_id']);
            $table->index(['tenant_id', 'product_id']);
        });

        Schema::create('inventory_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('transaction_type', 30);
            $table->decimal('quantity', 12, 3);                 // signed: + in, − out
            $table->decimal('balance_after', 12, 3);
            $table->string('reference_type', 50)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'product_id', 'created_at']);
            $table->index(['tenant_id', 'transaction_type']);
            $table->index(['reference_type', 'reference_id']);
        });

        Schema::create('sales_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('return_number', 30);
            $table->text('reason')->nullable();
            $table->decimal('taxable_total', 15, 3);
            $table->decimal('tax_total', 15, 3)->default(0);
            $table->decimal('refund_total', 15, 3);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'return_number']);
            $table->index(['tenant_id', 'order_id']);
        });

        Schema::create('sales_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('sales_return_id')->constrained('sales_returns')->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->decimal('taxable_amount', 15, 3);
            $table->decimal('tax_amount', 15, 3)->default(0);
            $table->decimal('refund_amount', 15, 3);
            $table->boolean('restock')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'sales_return_id']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('order_id')->unique()->constrained('orders')->restrictOnDelete();
            $table->string('invoice_number', 30);
            $table->json('business_snapshot');
            $table->json('customer_snapshot');
            $table->string('file_path')->nullable();
            $table->dateTime('issued_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'invoice_number']);
        });

        Schema::create('payment_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('sales_return_id')->nullable()->constrained('sales_returns')->restrictOnDelete();
            $table->string('type', 10)->default('payment');      // payment | refund
            $table->decimal('amount', 15, 3);
            $table->string('payment_method', 20);                 // cash | cheque | online
            $table->string('online_channel', 20)->nullable();     // upi | card | bank_transfer | other
            $table->string('reference', 100)->nullable();         // txn ref / cheque number
            $table->string('cheque_bank', 100)->nullable();
            $table->date('cheque_date')->nullable();
            $table->string('payment_status', 20)->default('completed'); // completed | pending | bounced
            $table->text('notes')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'order_id']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->string('action', 60);
            $table->string('entity_type', 60)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('payment_records');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('sales_return_items');
        Schema::dropIfExists('sales_returns');
        Schema::dropIfExists('inventory_transactions');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
