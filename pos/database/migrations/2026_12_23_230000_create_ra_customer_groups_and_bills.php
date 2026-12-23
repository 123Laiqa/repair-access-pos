<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Customer groups, the shop's own payment methods, store credit and repeat bills. Additive; every switch stays off.
return new class extends Migration
{
    private const FEATURES = ['customer-groups', 'invoice-tools', 'store-credit', 'repeat-bills'];

    public function up(): void
    {
        Schema::create('ra_customer_groups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('name', 60);
            $t->unsignedBigInteger('price_list_id')->nullable();
            $t->boolean('own_list')->default(false);              // the list was made by this group's own discounts
            $t->unsignedSmallInteger('terms_days')->nullable();   // starting point for a new credit account
            $t->unsignedBigInteger('limit_pence')->nullable();
            $t->unsignedBigInteger('bill_to_customer_id')->nullable(); // who pays for sales on account, such as an insurer
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'name']);
        });
        Schema::table('ra_customers', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_customer_group_id')->nullable();
            $t->index(['ra_shop_id', 'ra_customer_group_id'], 'ra_customers_group_idx');
        });
        Schema::table('ra_price_lists', fn (Blueprint $t) => $t->text('by_category')->nullable()); // category => bps, over adjust_bps
        Schema::create('ra_payment_methods', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('name', 40);
            $t->string('counts_as', 32); // card_recorded | bank_transfer_recorded
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'name']);
        });
        Schema::create('ra_payment_labels', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_payment_id')->primary();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_payment_method_id')->nullable();
            $t->string('label', 40);
            $t->timestamp('created_at')->nullable();
        });
        Schema::table('ra_gift_cards', fn (Blueprint $t) => $t->string('kind', 12)->default('gift')); // gift | credit
        Schema::create('ra_repeat_bills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->unsignedBigInteger('ra_customer_id');
            $t->string('name', 80);
            $t->text('items');
            $t->unsignedBigInteger('total_pence');
            $t->string('every', 10); // week | month | quarter | year
            $t->date('starts_on');
            $t->date('next_on');
            $t->date('ends_on')->nullable();
            $t->unsignedInteger('made')->default(0);
            $t->boolean('active')->default(true);
            $t->unsignedBigInteger('created_by');
            $t->char('request_key', 36);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'request_key']);
            $t->index(['active', 'next_on']);
        });
        Schema::create('ra_repeat_bill_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_repeat_bill_id')->constrained('ra_repeat_bills');
            $t->date('due_on');
            $t->unsignedBigInteger('ra_checkout_draft_id')->nullable();
            $t->timestamps();
            $t->unique(['ra_repeat_bill_id', 'due_on']);
        });
        if (Schema::hasTable('ra_feature_entitlements')) {
            foreach (self::FEATURES as $f) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => $f]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->whereIn('feature', self::FEATURES)->delete();
            DB::table('ra_feature_entitlements')->whereIn('feature', self::FEATURES)->delete();
        }
        foreach (['ra_repeat_bill_runs', 'ra_repeat_bills', 'ra_payment_labels', 'ra_payment_methods'] as $t) Schema::dropIfExists($t);
        Schema::table('ra_gift_cards', fn (Blueprint $t) => $t->dropColumn('kind'));
        Schema::table('ra_price_lists', fn (Blueprint $t) => $t->dropColumn('by_category'));
        Schema::table('ra_customers', function (Blueprint $t) { $t->dropIndex('ra_customers_group_idx'); });
        Schema::table('ra_customers', fn (Blueprint $t) => $t->dropColumn('ra_customer_group_id'));
        Schema::dropIfExists('ra_customer_groups');
    }
};
