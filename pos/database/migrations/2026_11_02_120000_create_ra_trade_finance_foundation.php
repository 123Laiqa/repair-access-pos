<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('ra_trade_fee_rules', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('provider_application_id')->nullable()->index();
            $t->unsignedInteger('rate_basis_points'); // 10000 = 100%; 1000 = 10%
            $t->boolean('active')->default(false);
            $t->dateTime('effective_from');
            $t->dateTime('effective_until')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->string('reason', 500)->nullable();
            $t->timestamps();
            $t->index(['provider_application_id','active','effective_from'], 'ra_tfr_scope_active_date');
        });
        Schema::create('ra_trade_commissions', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('job_id')->unique();
            $t->unsignedBigInteger('provider_application_id')->index();
            $t->unsignedBigInteger('fee_rule_id');
            $t->unsignedInteger('rate_basis_points');
            $t->unsignedBigInteger('repair_base_pence');
            $t->unsignedBigInteger('delivery_excluded_pence')->default(0);
            $t->unsignedBigInteger('commission_pence');
            $t->string('status',32)->default('draft');
            $t->dateTime('calculated_at');
            $t->timestamps();
        });
        Schema::create('ra_trade_invoices', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('job_id')->index();
            $t->string('invoice_type',32); // provider_to_sender | platform_to_provider
            $t->string('status',32)->default('draft');
            $t->string('invoice_number',80)->nullable()->unique();
            $t->unsignedBigInteger('issuer_shop_id')->nullable();
            $t->unsignedBigInteger('recipient_shop_id')->nullable();
            $t->unsignedBigInteger('provider_application_id')->index();
            $t->char('currency',3)->default('GBP');
            $t->unsignedBigInteger('subtotal_pence')->default(0);
            $t->unsignedBigInteger('tax_pence')->default(0);
            $t->unsignedBigInteger('total_pence')->default(0);
            $t->unsignedBigInteger('paid_pence')->default(0);
            $t->dateTime('issued_at')->nullable();
            $t->dateTime('voided_at')->nullable();
            $t->timestamps();
            $t->unique(['job_id','invoice_type'],'ra_trade_invoice_job_type_unique');
        });
        Schema::create('ra_trade_invoice_lines', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('invoice_id')->index();
            $t->string('line_type',32); // repair | delivery | commission
            $t->string('description',255);
            $t->unsignedInteger('quantity')->default(1);
            $t->unsignedBigInteger('unit_price_pence');
            $t->unsignedBigInteger('line_total_pence');
            $t->timestamps();
        });
        Schema::create('ra_trade_invoice_payments', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('invoice_id')->index();
            $t->unsignedBigInteger('amount_pence');
            $t->string('payment_method',48);
            $t->string('reference',180)->nullable();
            $t->dateTime('paid_at');
            $t->unsignedBigInteger('recorded_by');
            $t->timestamps();
        });
        Schema::create('ra_trade_finance_audit', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->string('entity_type',48);
            $t->unsignedBigInteger('entity_id');
            $t->string('action',64);
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['entity_type','entity_id']);
        });
    }
    public function down(): void {
        // Explicit rollback only. Never delete financial tables through a routine rollback.
        throw new \RuntimeException('Financial tables require a reviewed manual rollback; no automatic DROP permitted.');
    }
};
