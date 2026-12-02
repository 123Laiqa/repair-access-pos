<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_retail_payment_accounts')) {
            Schema::create('ra_retail_payment_accounts', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
                $t->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();
                $t->foreignId('ra_sale_id')->constrained('ra_sales')->restrictOnDelete();
                $t->foreignId('ra_customer_id')->nullable()->constrained('ra_customers')->restrictOnDelete();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->unsignedSmallInteger('version')->default(1);
                foreach (['original_total_pence', 'original_vat_pence', 'initial_paid_pence', 'initial_tendered_pence', 'initial_change_pence'] as $column) {
                    $t->unsignedBigInteger($column);
                }
                $t->dateTime('created_at');
                $t->unique('ra_sale_id', 'ra_payment_account_sale_unique');
                $t->index(['ra_shop_id', 'ra_branch_id', 'created_at'], 'ra_payment_account_scope_idx');
            });
        }
        if (!Schema::hasTable('ra_retail_payment_events')) {
            Schema::create('ra_retail_payment_events', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_retail_payment_account_id')->constrained('ra_retail_payment_accounts', 'id', 'ra_pay_event_account_fk')->restrictOnDelete();
                $t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
                $t->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();
                $t->foreignId('ra_sale_id')->constrained('ra_sales')->restrictOnDelete();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->string('event_kind', 20);
                $t->string('status', 20)->default('recorded');
                $t->foreignId('initial_sale_id')->nullable()->constrained('ra_sales')->restrictOnDelete();
                $t->uuid('request_key');
                $t->char('request_sha256', 64);
                foreach (['received_pence', 'applied_pence', 'change_pence'] as $column) $t->unsignedBigInteger($column);
                $t->dateTime('received_at');
                $t->json('snapshot');
                $t->char('snapshot_sha256', 64);
                $t->dateTime('created_at');
                $t->unique('initial_sale_id', 'ra_payment_event_initial_unique');
                $t->unique(['ra_shop_id', 'request_key'], 'ra_payment_event_request_unique');
                $t->index(['ra_shop_id', 'ra_branch_id', 'received_at'], 'ra_payment_event_scope_time_idx');
            });
        }
        if (!Schema::hasTable('ra_retail_payment_event_lines')) {
            Schema::create('ra_retail_payment_event_lines', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_retail_payment_event_id')->constrained('ra_retail_payment_events', 'id', 'ra_pay_line_event_fk')->restrictOnDelete();
                $t->foreignId('ra_payment_id')->constrained('ra_payments')->restrictOnDelete();
                $t->string('method', 40);
                foreach (['amount_pence', 'received_pence', 'change_pence'] as $column) $t->unsignedBigInteger($column);
                $t->string('reference', 160)->nullable();
                $t->dateTime('received_at');
                $t->dateTime('created_at');
                $t->unique('ra_payment_id', 'ra_payment_event_line_payment_unique');
            });
        }
        if (!Schema::hasTable('ra_retail_account_credits')) {
            Schema::create('ra_retail_account_credits', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_retail_payment_account_id')->constrained('ra_retail_payment_accounts', 'id', 'ra_account_credit_account_fk')->restrictOnDelete();
                $t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
                $t->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();
                $t->foreignId('ra_sale_id')->constrained('ra_sales')->restrictOnDelete();
                $t->foreignId('ra_sale_return_id')->constrained('ra_sale_returns')->restrictOnDelete();
                $t->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
                $t->string('status', 20)->default('issued');
                foreach (['total_pence', 'vat_pence', 'net_pence'] as $column) $t->unsignedBigInteger($column);
                $t->dateTime('issued_at');
                $t->json('snapshot');
                $t->char('snapshot_sha256', 64);
                $t->dateTime('created_at');
                $t->unique('ra_sale_return_id', 'ra_account_credit_return_unique');
                $t->index(['ra_shop_id', 'ra_branch_id', 'issued_at'], 'ra_account_credit_scope_time_idx');
            });
        }
        if (!Schema::hasTable('ra_retail_account_refunds')) {
            Schema::create('ra_retail_account_refunds', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_retail_payment_account_id')->constrained('ra_retail_payment_accounts', 'id', 'ra_account_refund_account_fk')->restrictOnDelete();
                $t->foreignId('ra_retail_account_credit_id')->constrained('ra_retail_account_credits', 'id', 'ra_account_refund_credit_fk')->restrictOnDelete();
                $t->foreignId('ra_sale_refund_id')->constrained('ra_sale_refunds')->restrictOnDelete();
                $t->unsignedBigInteger('amount_pence');
                $t->dateTime('created_at');
                $t->unique('ra_sale_refund_id', 'ra_account_refund_source_unique');
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retail payment and credit history must be retained; schema rollback requires a separate reviewed plan.');
    }
};
