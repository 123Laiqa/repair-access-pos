<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_website_receipt_preferences', 'repair_status_event_floor')) {
            Schema::table('ra_website_receipt_preferences', function (Blueprint $t) {
                $t->unsignedBigInteger('repair_status_event_floor')->nullable();
            });
        }
        if (!Schema::hasColumn('ra_repair_email_outbox', 'shop_message')) {
            Schema::table('ra_repair_email_outbox', function (Blueprint $t) {
                $t->text('shop_message')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Retain the nullable columns and historical email snapshots on application rollback.
    }
};
