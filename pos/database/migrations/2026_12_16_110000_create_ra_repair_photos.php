<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_repair_photos')) return;
        Schema::create('ra_repair_photos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_repair_id');
            $t->string('stage', 12); // intake | during | completed | collection
            $t->string('stored_name', 80)->unique();
            $t->string('mime_type', 30);
            $t->unsignedInteger('file_size');
            $t->unsignedSmallInteger('width')->nullable();
            $t->unsignedSmallInteger('height')->nullable();
            $t->string('caption', 200)->nullable();
            $t->unsignedBigInteger('uploaded_by');
            $t->timestamp('removed_at')->nullable();
            $t->unsignedBigInteger('removed_by')->nullable();
            $t->string('removed_reason', 200)->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_repair_id'], 'ra_repair_photos_repair_idx');
        });
    }

    public function down(): void
    {
        // Files under storage/app/private/ra_repair_photos are kept; remove them by hand only after a retention review.
        Schema::dropIfExists('ra_repair_photos');
    }
};
