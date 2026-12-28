<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A bag of devices booked in together (one repair ticket each) and handed back together with one payment. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_phone_repair_bookings')) Schema::create('ra_phone_repair_bookings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_customer_id')->index();
            $t->unsignedBigInteger('user_id');
            $t->string('note', 500)->nullable();
            $t->uuid('request_key');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'request_key'], 'ra_phone_repair_bookings_key');
        });
        if (!Schema::hasTable('ra_phone_handovers')) Schema::create('ra_phone_handovers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_customer_id')->index();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('ra_sale_id')->nullable()->index();
            $t->string('receiver', 160);
            $t->unsignedInteger('devices');
            $t->unsignedBigInteger('paid_pence')->default(0);
            $t->unsignedBigInteger('back_pence')->default(0);
            $t->string('note', 500)->nullable();
            $t->uuid('request_key');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'request_key'], 'ra_phone_handovers_key');
        });
        if (!Schema::hasTable('ra_phone_repairs')) Schema::create('ra_phone_repairs', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_repair_id')->primary();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedBigInteger('ra_phone_repair_booking_id')->nullable()->index();
            $t->unsignedBigInteger('ra_phone_handover_id')->nullable()->index();
            $t->string('outcome', 16)->nullable(); // repaired, not_repaired
            $t->unsignedBigInteger('booked_pence')->nullable();
            $t->timestamps();
        });
        // One receipt can now pay for several repairs. A repair still has at most one linked receipt.
        if (Schema::hasTable('ra_repair_sale_links') && !Schema::hasIndex('ra_repair_sale_links', 'ra_repair_sale_links_sale')) {
            Schema::table('ra_repair_sale_links', fn (Blueprint $t) => $t->index('ra_sale_id', 'ra_repair_sale_links_sale'));
            Schema::table('ra_repair_sale_links', fn (Blueprint $t) => $t->dropUnique(['ra_sale_id']));
        }
    }

    public function down(): void
    {
        // The old one-repair rule isn't put back, because receipts for several repairs may exist by then.
        foreach (['ra_phone_repairs', 'ra_phone_handovers', 'ra_phone_repair_bookings'] as $t) Schema::dropIfExists($t);
    }
};
