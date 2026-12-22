<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner, 22 Dec 2026: every shop already on our hosting gets the website licence free. The list is the hosting accounts on that day. Additive.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_free_licence_domains')) Schema::create('ra_free_licence_domains', function (Blueprint $t) {
            $t->id();
            $t->string('domain', 190)->unique();
            $t->unsignedBigInteger('ra_shop_id')->nullable();   // the one shop that used it
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_free_licence_domains');
    }
};
