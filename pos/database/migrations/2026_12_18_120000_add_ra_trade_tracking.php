<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Retail <-> trade tracking (18 Dec 2026). Additive only; every new column is nullable.
// Rollback: down() drops exactly what up() adds.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_trade_jobs') && !Schema::hasColumn('ra_trade_jobs', 'retail_repair_id')) {
            Schema::table('ra_trade_jobs', function (Blueprint $t) {
                $t->unsignedBigInteger('retail_repair_id')->nullable();   // the sending shop's own ra_repairs row
                $t->string('imei', 20)->nullable();
                $t->string('courier', 40)->nullable();
                $t->string('tracking_number', 60)->nullable();
                $t->timestamp('customer_updated_at')->nullable();
                $t->index('retail_repair_id');
            });
        }
        if (Schema::hasTable('ra_trade_orders') && !Schema::hasColumn('ra_trade_orders', 'fulfilment_status')) {
            Schema::table('ra_trade_orders', function (Blueprint $t) {
                $t->string('fulfilment_status', 16)->nullable();   // packed, dispatched, delivered
                $t->string('courier', 40)->nullable();
                $t->string('tracking_number', 60)->nullable();
            });
        }
        if (!Schema::hasTable('ra_trade_order_events')) Schema::create('ra_trade_order_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('trade_order_id');
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->unsignedBigInteger('actor_shop_id');
            $t->string('stage', 16);
            $t->text('note')->nullable();
            $t->string('courier', 40)->nullable();
            $t->string('tracking_number', 60)->nullable();
            $t->timestamps();
            $t->index(['trade_order_id', 'id']);
        });
        if (!Schema::hasTable('ra_trade_order_mail_outbox')) Schema::create('ra_trade_order_mail_outbox', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('trade_order_id');
            $t->string('recipient_email', 190);
            $t->string('subject', 190);
            $t->text('body');
            $t->string('status', 16)->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->text('last_error')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_trade_order_mail_outbox');
        Schema::dropIfExists('ra_trade_order_events');
        if (Schema::hasColumn('ra_trade_orders', 'fulfilment_status')) {
            Schema::table('ra_trade_orders', fn (Blueprint $t) => $t->dropColumn(['fulfilment_status', 'courier', 'tracking_number']));
        }
        if (Schema::hasColumn('ra_trade_jobs', 'retail_repair_id')) {
            Schema::table('ra_trade_jobs', function (Blueprint $t) {
                $t->dropIndex(['retail_repair_id']);
                $t->dropColumn(['retail_repair_id', 'imei', 'courier', 'tracking_number', 'customer_updated_at']);
            });
        }
    }
};
