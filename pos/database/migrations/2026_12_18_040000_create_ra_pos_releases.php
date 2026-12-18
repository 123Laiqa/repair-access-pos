<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** POS versions published centrally by Super Admin, and each shop's updates to them (18 Dec brief). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_pos_releases')) {
            Schema::create('ra_pos_releases', function (Blueprint $t) {
                $t->id();
                $t->string('version', 20)->unique();
                $t->string('revision', 40);
                $t->string('summary', 255);
                $t->text('changes');
                $t->unsignedSmallInteger('downtime_minutes')->default(0);
                $t->string('status', 12)->default('draft'); // draft | published | withdrawn
                $t->unsignedBigInteger('created_by');
                $t->unsignedBigInteger('published_by')->nullable();
                $t->dateTime('published_at')->nullable();
                $t->dateTime('withdrawn_at')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_shop_pos_updates')) {
            Schema::create('ra_shop_pos_updates', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id');
                $t->unsignedBigInteger('ra_pos_release_id');
                $t->string('from_version', 20)->nullable();
                $t->string('status', 12); // done | waiting | scheduled | failed | rolled_back
                $t->string('message', 255)->nullable();
                $t->unsignedBigInteger('requested_by');
                $t->dateTime('finished_at')->nullable();
                $t->timestamps();
                $t->unique(['ra_shop_id', 'ra_pos_release_id']);
                $t->index(['ra_shop_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_shop_pos_updates');
        Schema::dropIfExists('ra_pos_releases');
    }
};
