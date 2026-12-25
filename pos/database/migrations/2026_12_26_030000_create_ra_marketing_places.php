<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The shop's own list of Facebook groups it has joined and local Instagram pages to follow. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_marketing_places', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->string('kind', 10); // group, follow
            $t->string('name', 80);
            $t->string('url', 255);
            $t->string('note', 80)->nullable();
            $t->timestamp('last_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'kind', 'url'], 'ra_marketing_places_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_marketing_places');
    }
};
