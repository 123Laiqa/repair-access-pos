<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Things left with a device, before-and-after checks, and each person's order of the ticket sections. Additive; the switch stays off.
return new class extends Migration
{
    private const FEATURE = 'ticket-sections';

    public function up(): void
    {
        Schema::create('ra_repair_supplied', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_repair_id')->index();
            $t->string('name', 80);
            $t->unsignedSmallInteger('quantity')->default(1);
            $t->string('note', 200)->nullable();
            $t->unsignedBigInteger('user_id');
            $t->dateTime('returned_at')->nullable();
            $t->unsignedBigInteger('returned_by')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_repair_checks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_repair_id')->index();
            $t->string('phase', 6); // before | after
            $t->text('results'); // what was checked => ok | fault | na
            $t->string('note', 500)->nullable();
            $t->unsignedBigInteger('user_id');
            $t->dateTime('created_at');
        });
        Schema::create('ra_ticket_checklists', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->text('items');
            $t->timestamps();
        });
        Schema::create('ra_ticket_layouts', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id')->primary();
            $t->text('sections'); // {"order": [], "closed": []}
            $t->timestamps();
        });
        if (Schema::hasTable('ra_feature_entitlements')) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => self::FEATURE]);
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->where('feature', self::FEATURE)->delete();
            DB::table('ra_feature_entitlements')->where('feature', self::FEATURE)->delete();
        }
        foreach (['ra_ticket_layouts', 'ra_ticket_checklists', 'ra_repair_checks', 'ra_repair_supplied'] as $t) Schema::dropIfExists($t);
    }
};
