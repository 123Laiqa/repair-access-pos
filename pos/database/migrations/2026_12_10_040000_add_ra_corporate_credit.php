<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Q09 corporate credit (decided 2026-12-09, note 0051). Additive and reversible:
 * credit is off for every existing account until a shop turns it on.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_corporate_accounts') && !Schema::hasColumn('ra_corporate_accounts', 'credit_enabled')) {
            Schema::table('ra_corporate_accounts', function (Blueprint $t) {
                $t->boolean('credit_enabled')->default(false);
                $t->unsignedSmallInteger('credit_terms_days')->default(30);
                $t->unsignedBigInteger('credit_limit_minor')->nullable();
                $t->unsignedBigInteger('credit_updated_by')->nullable();
                $t->timestamp('credit_updated_at')->nullable();
            });
        }
        if (!Schema::hasTable('ra_corporate_credit_settlements')) {
            Schema::create('ra_corporate_credit_settlements', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('shop_id')->index();
                $t->unsignedBigInteger('account_id')->index();
                $t->unsignedBigInteger('preparation_id')->unique();
                $t->date('paid_on');
                $t->string('reference', 120)->nullable();
                $t->unsignedBigInteger('recorded_by');
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_corporate_credit_settlements');
        if (Schema::hasTable('ra_corporate_accounts') && Schema::hasColumn('ra_corporate_accounts', 'credit_enabled')) {
            Schema::table('ra_corporate_accounts', function (Blueprint $t) {
                $t->dropColumn(['credit_enabled', 'credit_terms_days', 'credit_limit_minor', 'credit_updated_by', 'credit_updated_at']);
            });
        }
    }
};
