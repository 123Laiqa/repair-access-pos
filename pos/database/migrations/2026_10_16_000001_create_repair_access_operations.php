<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_customers', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->string('name', 160); $t->string('phone', 40)->nullable();
            $t->string('email')->nullable(); $t->text('notes')->nullable(); $t->timestamps();
            $t->index(['ra_shop_id','name']);
        });
        Schema::create('ra_products', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->string('sku', 100); $t->string('name', 180); $t->string('category', 100)->nullable();
            $t->string('barcode', 120)->nullable();
            $t->unsignedBigInteger('price_pence'); $t->unsignedBigInteger('cost_pence')->default(0);
            $t->unsignedSmallInteger('vat_bps')->default(2000);
            $t->boolean('serialized')->default(false); $t->boolean('is_active')->default(true);
            $t->boolean('publish_website')->default(false); // Flag only: no public publishing API in this release
            $t->timestamps(); $t->unique(['ra_shop_id', 'sku']);
            $t->index(['ra_shop_id','is_active']);
        });
        Schema::create('ra_stocks', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->foreignId('ra_branch_id')->constrained('ra_branches')->cascadeOnDelete();
            $t->foreignId('ra_product_id')->constrained('ra_products')->cascadeOnDelete();
            $t->unsignedInteger('quantity')->default(0); $t->timestamps();
            $t->unique(['ra_branch_id','ra_product_id']);
        });
        Schema::create('ra_sales', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->foreignId('ra_customer_id')->nullable()->constrained('ra_customers')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedBigInteger('subtotal_pence'); $t->unsignedBigInteger('vat_pence');
            $t->unsignedBigInteger('total_pence'); $t->unsignedBigInteger('paid_pence');
            $t->unsignedBigInteger('change_pence')->default(0); $t->unsignedBigInteger('tendered_pence')->default(0);
            $t->string('payment_method', 32); $t->string('status',20)->default('completed');
            $t->timestamps(); $t->index(['ra_shop_id', 'created_at']);
        });
        Schema::create('ra_serial_units', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->foreignId('ra_product_id')->constrained('ra_products');
            $t->string('serial', 120); $t->string('status',20)->default('in_stock');
            $t->foreignId('ra_sale_id')->nullable()->constrained('ra_sales')->nullOnDelete();
            $t->timestamps(); $t->unique(['ra_shop_id','serial']);
            $t->index(['ra_product_id','ra_branch_id','status']);
        });
        Schema::create('ra_sale_lines', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_sale_id')->constrained('ra_sales')->cascadeOnDelete();
            $t->foreignId('ra_product_id')->constrained('ra_products');
            $t->foreignId('ra_serial_unit_id')->nullable()->constrained('ra_serial_units');
            $t->string('product_name', 180); $t->string('sku', 100);
            $t->unsignedInteger('quantity'); $t->unsignedBigInteger('unit_pence');
            $t->unsignedBigInteger('line_pence'); $t->unsignedSmallInteger('vat_bps');
            $t->unsignedBigInteger('vat_pence'); $t->timestamps();
        });
        Schema::create('ra_payments', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_sale_id')->constrained('ra_sales')->cascadeOnDelete();
            $t->string('method', 32); $t->unsignedBigInteger('amount_pence'); $t->timestamps();
        });
        Schema::create('ra_stock_movements', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->foreignId('ra_product_id')->constrained('ra_products');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('ra_sale_id')->nullable()->constrained('ra_sales')->nullOnDelete();
            $t->integer('quantity_change'); $t->string('reason',50); $t->string('serial',120)->nullable();
            $t->timestamps(); $t->index(['ra_shop_id','created_at']);
        });
        Schema::create('ra_repairs', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->foreignId('ra_customer_id')->constrained('ra_customers');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->string('device_brand',100); $t->string('device_model',130);
            $t->string('imei_serial',120)->nullable(); $t->text('fault'); $t->text('notes')->nullable();
            $t->unsignedBigInteger('quote_pence')->default(0); $t->string('status',30)->default('pending');
            $t->date('due_date')->nullable(); $t->unsignedSmallInteger('warranty_days')->default(90);
            $t->timestamps(); $t->index(['ra_shop_id','status']);
        });
        Schema::create('ra_repair_events', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_repair_id')->constrained('ra_repairs')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('old_status',30)->nullable(); $t->string('new_status',30);
            $t->text('note')->nullable(); $t->timestamps();
        });
        Schema::create('ra_support_tickets', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('subject',200); $t->string('priority',20)->default('normal');
            $t->string('status',25)->default('open'); $t->timestamps();
            $t->index(['ra_shop_id','status']);
        });
        Schema::create('ra_support_messages', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_support_ticket_id')->constrained('ra_support_tickets')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('body'); $t->boolean('internal')->default(false); $t->timestamps();
        });
    }
    public function down(): void
    {
        foreach (['ra_support_messages','ra_support_tickets','ra_repair_events','ra_repairs',
            'ra_stock_movements','ra_payments','ra_sale_lines','ra_serial_units','ra_sales',
            'ra_stocks','ra_products','ra_customers'] as $name) Schema::dropIfExists($name);
    }
};
