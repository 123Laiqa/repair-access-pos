<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// SEO A3: where the shop is listed (directories) and who links to it (backlinks), tracked by hand.
// The POS never logs in to or scrapes third-party sites.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_seo_listings')) Schema::create('ra_seo_listings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id')->nullable(); // null = whole shop (backlinks)
            $t->string('kind', 12);                             // directory, backlink
            $t->string('name', 120);
            $t->string('url', 255)->nullable();
            $t->string('status', 16)->default('todo');          // todo, submitted, live, needs_fix, declined
            $t->string('listed_name', 160)->nullable();
            $t->string('listed_address', 255)->nullable();
            $t->string('listed_postcode', 12)->nullable();
            $t->string('listed_phone', 30)->nullable();
            $t->string('notes', 500)->nullable();
            $t->date('checked_on')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_seo_listings');
    }
};
