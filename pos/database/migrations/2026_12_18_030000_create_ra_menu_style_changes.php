<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Audit and undo record for moving existing shops onto the starter sidebar (18 Dec brief). Layout only. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_menu_style_changes')) return;
        Schema::create('ra_menu_style_changes', function (Blueprint $t) {
            $t->id();
            $t->string('batch', 36)->index();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->string('from_style', 16)->nullable();
            $t->string('to_style', 16)->nullable();
            $t->string('action', 12); // convert | revert
            $t->string('actor', 60);
            $t->dateTime('changed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_menu_style_changes');
    }
};
