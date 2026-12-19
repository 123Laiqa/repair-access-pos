<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Commercial settings (19 Dec, Taswar): every figure, commission, fee, split, minimum, perk and notice period lives here,
// editable from Super Admin. Additive; a missing row means the default in RaCommercialSettings::DEFINITIONS.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_commercial_settings')) {
            Schema::create('ra_commercial_settings', function (Blueprint $t) {
                $t->id();
                $t->string('key', 80)->unique();
                $t->string('value', 500)->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_commercial_settings_audit')) {
            Schema::create('ra_commercial_settings_audit', function (Blueprint $t) {
                $t->id();
                $t->string('key', 80)->index();
                $t->string('old_value', 500)->nullable();
                $t->string('new_value', 500)->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->dateTime('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_commercial_settings_audit');
        Schema::dropIfExists('ra_commercial_settings');
    }
};
