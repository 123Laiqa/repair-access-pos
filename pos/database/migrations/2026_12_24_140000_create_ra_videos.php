<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_videos')) return;
        Schema::create('ra_videos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('user_id');
            $t->string('template', 40);
            $t->string('film_hash', 64)->nullable()->unique();   // the phone's filming link, kept only as a hash
            $t->timestamp('film_until')->nullable();
            $t->timestamp('film_seen_at')->nullable();
            $t->string('clip_mime', 40)->nullable();             // set once the whole clip has arrived
            $t->string('final_mime', 40)->nullable();
            $t->unsignedInteger('final_bytes')->default(0);
            $t->unsignedTinyInteger('stars')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'final_mime', 'id']);
            $t->index(['template', 'stars']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_videos');
    }
};
