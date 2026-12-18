<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SPT website settings: section switches and the owner's confirmed "use this design" / undo request. Additive. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_spt_website')) return;
        Schema::create('ra_spt_website', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops')->cascadeOnDelete();
            $t->json('sections')->nullable();          // {"parts":true,"accessories":false,"phones":false}
            $t->string('request_action', 10)->nullable(); // switch | undo, waiting for the site to pick it up
            $t->string('request_design', 30)->nullable();
            $t->string('request_ticket', 32)->nullable();
            $t->unsignedBigInteger('requested_by')->nullable();
            $t->timestamp('requested_at')->nullable();
            $t->string('live_design', 30)->nullable();  // last design the site confirmed (spt-design.json)
            $t->timestamp('live_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_spt_website');
    }
};
