<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned core tables: users, settings, sequences, catalog, customers.
 * Every table has tenant_id (FK + leading column of composite indexes) and
 * tenant-scoped unique constraints.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name');
            $table->string('username', 50);
            $table->string('email')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('password');
            $table->string('pin')->nullable();                  // hashed; guest accounts only
            $table->boolean('is_owner')->default(false);
            $table->boolean('is_guest')->default(false);
            $table->string('status', 20)->default('active');    // active | inactive
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            // Identifiers are unique per business (MySQL allows multiple NULLs).
            $table->unique(['tenant_id', 'username']);
            $table->unique(['tenant_id', 'email']);
            $table->unique(['tenant_id', 'mobile']);
        });

        Schema::create('tenant_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('setting_key', 100);
            $table->text('setting_value')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'setting_key']);
        });

        // Race-free per-tenant document numbering (ORD/INV/RET), reset per calendar year.
        Schema::create('tenant_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('sequence_key', 20);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('next_value')->default(1);
            $table->timestamps();

            $table->unique(['tenant_id', 'sequence_key', 'year']);
        });

        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 50);                         // e.g. "GST 18%", "VAT 5%"
            $table->decimal('rate', 7, 3);                      // percent
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('product_categories')->restrictOnDelete();
            $table->foreignId('tax_rate_id')->nullable()->constrained('tax_rates')->restrictOnDelete();
            $table->string('sku', 64);
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('unit', 10)->default('pcs');
            $table->string('hsn_code', 20)->nullable();
            $table->decimal('cost_price', 15, 3)->default(0);
            $table->decimal('selling_price', 15, 3);
            $table->decimal('stock', 12, 3)->default(0);        // cached balance; ledger is source of truth
            $table->decimal('minimum_stock', 12, 3)->default(0);
            $table->string('image')->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'sku']);
            $table->index(['tenant_id', 'name']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'category_id']);
        });

        Schema::create('product_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('barcode', 100);
            $table->string('barcode_type', 20)->default('other');
            $table->timestamps();

            $table->unique(['tenant_id', 'barcode']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name');
            $table->string('mobile', 20)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('state', 100)->nullable();           // GST place of supply
            $table->string('tax_id', 30)->nullable();           // customer GSTIN / VAT no.
            $table->text('notes')->nullable();
            $table->boolean('is_walk_in')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'mobile']);
            $table->index(['tenant_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
        Schema::dropIfExists('product_barcodes');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
        Schema::dropIfExists('tax_rates');
        Schema::dropIfExists('tenant_sequences');
        Schema::dropIfExists('tenant_settings');
        Schema::dropIfExists('users');
    }
};
