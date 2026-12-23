<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Expenses, the cost of each sale line at the time it was sold, and each person's favourite reports. Additive; both switches stay off.
return new class extends Migration
{
    private const FEATURES = ['expenses', 'shop-reports'];

    public function up(): void
    {
        Schema::create('ra_expense_categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('name', 60);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'name']);
        });
        Schema::create('ra_expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id')->nullable(); // null: the whole shop
            $t->foreignId('ra_expense_category_id')->constrained('ra_expense_categories');
            $t->date('spent_on');
            $t->string('paid_to', 120);
            $t->string('note', 300)->nullable();
            $t->unsignedBigInteger('total_pence');
            $t->unsignedBigInteger('vat_pence')->default(0); // VAT the shop can claim back
            $t->string('method', 20);
            $t->string('reference', 80)->nullable();
            $t->unsignedBigInteger('ra_cash_entry_id')->nullable()->unique(); // made from this till cash out
            $t->char('request_key', 36);
            $t->unsignedBigInteger('created_by');
            $t->dateTime('removed_at')->nullable();
            $t->unsignedBigInteger('removed_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'request_key']);
            $t->index(['ra_shop_id', 'spent_on']);
        });
        Schema::create('ra_sale_line_costs', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_sale_line_id')->primary();
            $t->unsignedBigInteger('unit_cost_pence');
            $t->boolean('estimated')->default(false); // worked out later, from today's cost price
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('ra_report_favourites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users');
            $t->string('report', 40);
            $t->unique(['user_id', 'report']);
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
        foreach (['ra_report_favourites', 'ra_sale_line_costs', 'ra_expenses', 'ra_expense_categories'] as $t) Schema::dropIfExists($t);
    }
};
