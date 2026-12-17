<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_business_listings')) return;
        Schema::create('ra_business_listings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->string('directory', 40);
            $t->string('status', 12)->default('todo'); // todo | submitted | live | skipped
            $t->string('listing_url', 255)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'directory']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_business_listings');
    }
};
