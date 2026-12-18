<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SPT two-way sync: the last values both sides agreed on, per linked product, so each run sees what changed where. Additive. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_spt_sync_state')) return;
        Schema::create('ra_spt_sync_state', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->unsignedBigInteger('ra_product_id');
            $t->string('spt_id', 24);
            $t->integer('stock');            // agreed stock at the last run
            $t->json('fields');              // agreed name, sku, active
            $t->json('prices');              // agreed price per SPT price list (pence)
            $t->string('spt_version', 40)->nullable();
            $t->string('status', 20)->default('ok'); // ok | review (needs a person: first link with different values)
            $t->string('note', 190)->nullable();
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'ra_product_id']);
            $t->index(['ra_shop_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_spt_sync_state');
    }
};
