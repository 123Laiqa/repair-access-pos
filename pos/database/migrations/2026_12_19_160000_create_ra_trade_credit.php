<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Trade credit: credit accounts per customer, the invoices sold on account and the payments received
// against them. Additive; the trade-credit switch stays off until a shop turns it on.
return new class extends Migration
{
    private const FEATURES = ['trade-credit'];

    public function up(): void
    {
        Schema::create('ra_credit_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_customer_id');
            $t->boolean('enabled')->default(true);
            $t->unsignedSmallInteger('terms_days')->default(30);
            $t->unsignedBigInteger('limit_pence')->nullable();
            $t->boolean('block_when_overdue')->default(true);
            $t->string('note', 300)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'ra_customer_id']);
        });
        Schema::create('ra_credit_invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_customer_id');
            $t->unsignedBigInteger('ra_sale_id')->unique();
            $t->unsignedSmallInteger('terms_days');
            $t->timestamp('issued_at');
            $t->date('due_on');
            $t->unsignedBigInteger('total_pence');
            $t->unsignedBigInteger('created_by');
            $t->timestamp('reminded_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_customer_id', 'due_on']);
        });
        Schema::create('ra_credit_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_customer_id');
            $t->uuid('request_key');
            $t->string('method', 32);
            $t->unsignedBigInteger('amount_pence');
            $t->string('reference', 160)->nullable();
            $t->json('allocations');
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'request_key']);
            $t->index(['ra_shop_id', 'ra_customer_id']);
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
        Schema::dropIfExists('ra_credit_receipts');
        Schema::dropIfExists('ra_credit_invoices');
        Schema::dropIfExists('ra_credit_accounts');
    }
};
