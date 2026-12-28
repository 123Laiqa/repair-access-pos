<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Saved bulk sales, shop rules, ticks per person, monthly costs and a chosen receipt printer. New tables and empty columns only. */
return new class extends Migration
{
    private const COLUMNS = ['ra_trade_settings' => ['rules' => 'text'], 'ra_phone_products' => ['specs' => 'string'], 'ra_trade_accounts' => ['visit_days' => 'smallInteger', 'whatsapp_group' => 'string'], 'ra_print_jobs' => ['for_agent_id' => 'unsignedBigInteger']];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $cols) foreach ($cols as $c => $type) if (Schema::hasTable($table) && !Schema::hasColumn($table, $c)) Schema::table($table, fn (Blueprint $t) => ($type === 'string' ? $t->string($c, 200) : $t->$type($c))->nullable());
        if (!Schema::hasTable('ra_phone_drafts')) Schema::create('ra_phone_drafts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_customer_id')->nullable();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('corrects_sale_id')->nullable();
            $t->longText('data');
            $t->unsignedInteger('items')->default(0);
            $t->unsignedBigInteger('pence')->default(0);
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_branch_id']);
        });
        if (!Schema::hasTable('ra_phone_people')) Schema::create('ra_phone_people', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id')->primary();
            $t->unsignedBigInteger('ra_shop_id');
            $t->text('off'); // what this person may not do
            $t->unsignedBigInteger('updated_by');
            $t->timestamps();
            $t->index('ra_shop_id');
        });
        if (!Schema::hasTable('ra_monthly_costs')) Schema::create('ra_monthly_costs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('account_id');
            $t->string('name', 120);
            $t->unsignedBigInteger('pence');
            $t->unsignedTinyInteger('day')->default(1);
            $t->boolean('active')->default(true);
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->index('ra_shop_id');
        });
        if (!Schema::hasTable('ra_monthly_cost_posts')) Schema::create('ra_monthly_cost_posts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_monthly_cost_id');
            $t->char('month', 7);
            $t->unsignedBigInteger('pence');
            $t->uuid('group_key'); // the account entry and the expense made from it
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->unique(['ra_monthly_cost_id', 'month']);
        });
    }

    public function down(): void
    {
        foreach (['ra_monthly_cost_posts', 'ra_monthly_costs', 'ra_phone_people', 'ra_phone_drafts'] as $t) Schema::dropIfExists($t);
        foreach (self::COLUMNS as $table => $cols) if (Schema::hasTable($table)) Schema::table($table, fn (Blueprint $t) => $t->dropColumn(array_keys($cols)));
    }
};
