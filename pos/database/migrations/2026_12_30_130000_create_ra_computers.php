<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The owner's rules for one shop computer, the record of what happened on it, and Super Admin's one stop for every shop. Additive only.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_computer_rules')) Schema::create('ra_computer_rules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_device_id')->unique();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->boolean('eva_on')->default(false);
            $t->boolean('help_on')->default(false);
            $t->text('sites')->nullable();
            $t->unsignedTinyInteger('from_hour')->default(9);
            $t->unsignedTinyInteger('to_hour')->default(18);
            $t->unsignedSmallInteger('job_minutes')->default(15);
            $t->unsignedSmallInteger('day_minutes')->default(20);
            $t->unsignedInteger('stops')->default(0); // goes up by one each time somebody presses Stop
            $t->string('app_version', 30)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_computer_log')) Schema::create('ra_computer_log', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_device_id');
            $t->string('client_uuid', 36)->nullable();
            $t->string('part', 8); // eva | help | app
            $t->string('words', 300);
            $t->string('site', 120)->nullable();
            $t->string('who', 120)->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->dateTime('happened_at');
            $t->timestamps();
            $t->unique(['ra_device_id', 'client_uuid']);
            $t->index(['ra_shop_id', 'ra_device_id', 'happened_at']);
        });
        if (!Schema::hasTable('ra_computer_master')) Schema::create('ra_computer_master', function (Blueprint $t) {
            $t->id();
            $t->boolean('stopped')->default(false);
            $t->unsignedInteger('stops')->default(0);
            $t->unsignedBigInteger('changed_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_computer_log');
        Schema::dropIfExists('ra_computer_rules');
        Schema::dropIfExists('ra_computer_master');
    }
};
