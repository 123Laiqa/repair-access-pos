<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parcel2Go price comparison (RA_PARCEL2GO), each shop's own API client.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_parcel2go_settings')) Schema::create('ra_parcel2go_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->string('client_id', 120);
            $t->text('secret_encrypted');
            $t->boolean('sandbox')->default(true);
            $t->timestamp('checked_at')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_parcel2go_settings');
    }
};
