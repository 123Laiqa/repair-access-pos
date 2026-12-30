<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Plugins page cards (owner, 30 Dec 2026): staff ask for a plugin, the shop owner answers; and whether managers may buy. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_shops', 'plugins_managers_buy')) Schema::table('ra_shops', fn (Blueprint $t) => $t->boolean('plugins_managers_buy')->default(false));
        if (!Schema::hasTable('ra_plugin_requests')) Schema::create('ra_plugin_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('kind', 12);
            $t->string('item', 80);
            $t->string('name', 160);
            $t->string('price', 120);
            $t->string('note', 200)->nullable();
            $t->unsignedBigInteger('requested_by');
            $t->string('status', 12)->default('waiting');
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_plugin_requests');
        if (Schema::hasColumn('ra_shops', 'plugins_managers_buy')) Schema::table('ra_shops', fn (Blueprint $t) => $t->dropColumn('plugins_managers_buy'));
    }
};
