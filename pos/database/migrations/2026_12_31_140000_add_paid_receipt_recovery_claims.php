<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_storefront_requests', function (Blueprint $t) {
            $t->unsignedSmallInteger('receipt_attempts')->default(0);
            $t->timestamp('receipt_claimed_at')->nullable();
            $t->timestamp('receipt_recovery_checked_at')->nullable();
            $t->timestamp('receipt_recovery_done_at')->nullable();
            $t->index(['receipt_recovery_done_at','receipt_recovery_checked_at','id'],'ra_paid_receipt_recovery');
        });
        Schema::table('ra_booking_copy_deliveries', function (Blueprint $t) {
            $t->unsignedSmallInteger('receipt_attempts')->default(0);
            $t->timestamp('receipt_claimed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ra_booking_copy_deliveries', fn (Blueprint $t) => $t->dropColumn(['receipt_attempts','receipt_claimed_at']));
        Schema::table('ra_storefront_requests', function (Blueprint $t) {
            $t->dropIndex('ra_paid_receipt_recovery');
            $t->dropColumn(['receipt_attempts','receipt_claimed_at','receipt_recovery_checked_at','receipt_recovery_done_at']);
        });
    }
};
