<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Photos a shop adds to its website product and repair-model pages. Files live in website-media/{shop}/.
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_catalogue_photos')) return;
        Schema::create('ra_catalogue_photos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('subject', 10);                 // product | model
            $t->unsignedBigInteger('subject_id');       // ra_products.id or ra_catalog_devices.id
            $t->string('path', 120);                    // {shop}/photo-xxxxxxxxxxxxxxxx.jpg
            $t->string('alt', 160)->nullable();
            $t->unsignedSmallInteger('position')->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'subject', 'subject_id'], 'ra_catalogue_photos_subject_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_catalogue_photos');
    }
};
