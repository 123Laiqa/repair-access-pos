<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Google Drive folder plan + ImageKit image storage (Taswar, 19 Dec). Additive: two columns and two new tables.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_google_drive_connections') && !Schema::hasColumn('ra_google_drive_connections', 'exported')) {
            Schema::table('ra_google_drive_connections', function (Blueprint $t) {
                $t->json('exported')->nullable();          // area => refs last written to the sheet (to spot deleted rows)
                $t->timestamp('exported_at')->nullable();
            });
        }
        if (!Schema::hasTable('ra_product_images')) {
            Schema::create('ra_product_images', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id');
                $t->unsignedBigInteger('ra_product_id');
                $t->string('provider', 12);                // imagekit
                $t->string('file_id', 120);
                $t->string('url', 500);
                $t->string('file_name', 190);
                $t->unsignedBigInteger('size_bytes')->default(0);
                $t->unsignedSmallInteger('position')->default(1);
                $t->string('source', 12);                  // drive, phone, upload
                $t->string('source_ref', 120)->nullable(); // Drive file id, so a photo is not imported twice
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['ra_shop_id', 'ra_product_id']);
                $t->unique(['ra_shop_id', 'source_ref']);
            });
        }
        if (!Schema::hasTable('ra_image_storage_settings')) {
            Schema::create('ra_image_storage_settings', function (Blueprint $t) {
                $t->id();
                $t->string('public_key', 120)->nullable();
                $t->text('private_key_encrypted')->nullable();
                $t->string('url_endpoint', 190)->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_image_storage_settings');
        Schema::dropIfExists('ra_product_images');
        if (Schema::hasColumn('ra_google_drive_connections', 'exported')) {
            Schema::table('ra_google_drive_connections', fn (Blueprint $t) => $t->dropColumn(['exported', 'exported_at']));
        }
    }
};
