<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One account list for traders: balances, payments, opening figures and invoice wording. New tables, and two empty columns. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_trade_accounts')) Schema::create('ra_trade_accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('kind', 12); // customer, supplier, bank, staff, expense, other
            $t->string('name', 180);
            $t->unsignedBigInteger('ra_customer_id')->nullable();
            $t->unsignedBigInteger('ra_po_supplier_id')->nullable();
            $t->string('contact', 120)->nullable();
            $t->string('phone', 60)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('address', 500)->nullable();
            $t->string('company_number', 20)->nullable();
            $t->string('vat_number', 20)->nullable();
            $t->unsignedSmallInteger('terms_days')->nullable();
            $t->string('note', 500)->nullable();
            $t->unsignedBigInteger('merged_into')->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'kind']);
            $t->index(['ra_shop_id', 'ra_customer_id']);
            $t->index(['ra_shop_id', 'ra_po_supplier_id']);
        });
        // Money received from or paid to an account. left_pence is the part not yet used on an invoice.
        if (!Schema::hasTable('ra_account_money')) Schema::create('ra_account_money', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('account_id');
            $t->string('direction', 3); // in, out
            $t->string('method', 8); // cash, card, bank
            $t->unsignedBigInteger('bank_account_id')->nullable();
            $t->unsignedBigInteger('pence');
            $t->unsignedBigInteger('left_pence');
            $t->date('paid_on');
            $t->string('note', 300)->nullable();
            $t->json('allocations');
            $t->uuid('request_key');
            $t->string('request_hash', 64);
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('removed_by')->nullable();
            $t->timestamp('removed_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'request_key']);
            $t->index(['ra_shop_id', 'account_id']);
            $t->index(['ra_shop_id', 'bank_account_id']);
        });
        // Opening balances, journals, supplier bills and credits. Plus means they owe the shop more.
        if (!Schema::hasTable('ra_account_entries')) Schema::create('ra_account_entries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('account_id');
            $t->string('kind', 10); // opening, journal, bill, credit
            $t->bigInteger('pence');
            $t->date('entry_on');
            $t->string('reference', 100)->nullable();
            $t->string('note', 300)->nullable();
            $t->uuid('group_key');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('removed_by')->nullable();
            $t->timestamp('removed_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'group_key', 'account_id']);
            $t->index(['ra_shop_id', 'account_id']);
        });
        if (!Schema::hasTable('ra_trade_settings')) Schema::create('ra_trade_settings', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->text('bank_details')->nullable();
            $t->text('payment_note')->nullable();
            $t->text('invoice_terms')->nullable();
            $t->text('receipt_terms')->nullable();
            $t->boolean('show_balance')->default(true);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_sale_sends')) Schema::create('ra_sale_sends', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_sale_id');
            $t->string('how', 10); // email, whatsapp
            $t->string('sent_to', 190)->nullable();
            $t->string('files', 20)->nullable();
            $t->string('status', 12);
            $t->uuid('request_key')->unique();
            $t->unsignedBigInteger('user_id');
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_sale_id']);
        });
        if (!Schema::hasColumn('ra_sale_extras', 'balance_before_pence')) Schema::table('ra_sale_extras', function (Blueprint $t) {
            $t->bigInteger('balance_before_pence')->nullable();
            $t->bigInteger('balance_after_pence')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_sale_extras', 'balance_before_pence')) Schema::table('ra_sale_extras', fn (Blueprint $t) => $t->dropColumn(['balance_before_pence', 'balance_after_pence']));
        foreach (['ra_sale_sends', 'ra_trade_settings', 'ra_account_entries', 'ra_account_money', 'ra_trade_accounts'] as $x) Schema::dropIfExists($x);
    }
};
