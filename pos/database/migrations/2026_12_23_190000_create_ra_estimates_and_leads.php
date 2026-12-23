<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Estimates given before a repair is booked, and people who asked but have not booked yet. Additive; the switch stays off. */
return new class extends Migration
{
    public function up(): void
    {
        $person = function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->unsignedBigInteger('ra_customer_id')->nullable();
            $t->string('name', 160);
            $t->string('phone', 40)->nullable();
            $t->string('email', 254)->nullable();
            $t->string('device_brand', 100)->nullable();
            $t->string('device_model', 130)->nullable();
        };
        Schema::create('ra_leads', function (Blueprint $t) use ($person) {
            $person($t);
            $t->string('problem', 1000)->nullable();
            $t->string('source', 20)->default('other');
            $t->unsignedBigInteger('value_pence')->default(0);
            $t->dateTime('follow_up_at')->nullable();
            $t->string('status', 20)->default('new');
            $t->string('lost_reason', 300)->nullable();
            $t->dateTime('closed_at')->nullable();
            $t->unsignedBigInteger('assigned_to')->nullable();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->index(['ra_shop_id', 'status', 'follow_up_at']);
        });
        Schema::create('ra_lead_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_lead_id')->constrained('ra_leads')->cascadeOnDelete();
            $t->unsignedBigInteger('user_id');
            $t->string('note', 1000);
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('ra_estimates', function (Blueprint $t) use ($person) {
            $person($t);
            $t->string('imei', 120)->nullable();
            $t->unsignedBigInteger('ra_lead_id')->nullable()->index();
            $t->string('status', 20)->default('draft');
            $t->date('valid_until')->nullable();
            $t->unsignedBigInteger('discount_pence')->default(0);
            $t->unsignedBigInteger('vat_pence')->default(0);
            $t->unsignedBigInteger('total_pence')->default(0);
            $t->text('notes')->nullable();
            $t->text('terms')->nullable();
            $t->dateTime('sent_at')->nullable();
            $t->dateTime('decided_at')->nullable();
            $t->unsignedBigInteger('ra_repair_id')->nullable()->unique();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->index(['ra_shop_id', 'status', 'created_at']);
        });
        Schema::create('ra_estimate_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_estimate_id')->constrained('ra_estimates')->cascadeOnDelete();
            $t->unsignedBigInteger('ra_product_id')->nullable();
            $t->string('name', 180);
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_pence'); // including VAT
            $t->unsignedInteger('vat_bps');
            $t->unsignedBigInteger('line_pence');
        });
        if (Schema::hasTable('ra_feature_entitlements')) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => 'estimates']);
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->where('feature', 'estimates')->delete();
            DB::table('ra_feature_entitlements')->where('feature', 'estimates')->delete();
        }
        foreach (['ra_estimate_lines', 'ra_estimates', 'ra_lead_notes', 'ra_leads'] as $t) Schema::dropIfExists($t);
    }
};
