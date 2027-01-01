<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_imei_consents', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->unsignedBigInteger('source');
            $t->unsignedBigInteger('recipient');
            $t->unsignedBigInteger('owner');
            $t->unsignedBigInteger('unit');
            $t->string('purpose', 40);
            $t->string('status', 16);
            $t->char('tag', 64)->nullable();
            $t->timestamp('expires_at')->index();
            $t->timestamps();
        });
        Schema::create('ra_imei_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop');
            $t->unsignedBigInteger('actor');
            $t->uuid('consent')->nullable();
            $t->string('action', 16);
            $t->string('outcome', 16);
            $t->timestamp('created_at');
            $t->index(['shop', 'action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_imei_events');
        Schema::dropIfExists('ra_imei_consents');
    }
};
