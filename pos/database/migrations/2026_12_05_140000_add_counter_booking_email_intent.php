<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('ra_repairs','counter_booking_key')) {
            Schema::table('ra_repairs',function(Blueprint $t) {
                $t->uuid('counter_booking_key')->nullable();
                $t->char('counter_booking_hash',64)->nullable();
                $t->unique(['ra_shop_id','counter_booking_key'],'ra_counter_booking_key_unique');
            });
        }
        if (!Schema::hasColumn('ra_repair_email_outbox','booking_customer_id')) {
            Schema::table('ra_repair_email_outbox',function(Blueprint $t) {
                $t->unsignedBigInteger('booking_customer_id')->nullable();
            });
        }
    }
    public function down(): void
    {
        throw new RuntimeException('Review retained booking and delivery records before removing this schema.');
    }
};
