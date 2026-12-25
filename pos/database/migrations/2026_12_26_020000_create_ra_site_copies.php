<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// What was read from a shop's own old website, and what the shopkeeper chose. Additive.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_site_copies')) return;
        Schema::create('ra_site_copies', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->string('host', 253);
            $t->string('status', 12)->default('reading'); // reading, read, failed, done, skipped, undone
            $t->longText('state');                        // where the reading is, the prices and the details found
            $t->longText('changes')->nullable();          // what was saved, with the old values, for Undo
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamp('answered_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_site_copies');
    }
};
