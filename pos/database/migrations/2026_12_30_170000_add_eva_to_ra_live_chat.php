<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Eva answers website chats with the owner's permission. Off for every shop until its owner switches it on. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ra_live_chat_settings', function (Blueprint $t) {
            $t->string('eva_mode', 10)->default('off');   // off|ask|auto
            $t->string('eva_topics', 100)->nullable();    // JSON list: price, link, hours
        });
        Schema::table('ra_live_chat_threads', function (Blueprint $t) {
            $t->text('eva_state')->nullable();            // JSON: the model and repair being talked about
            $t->text('eva_draft')->nullable();            // a reply waiting for a person's tap
        });
    }

    public function down(): void
    {
        Schema::table('ra_live_chat_settings', fn (Blueprint $t) => $t->dropColumn(['eva_mode', 'eva_topics']));
        Schema::table('ra_live_chat_threads', fn (Blueprint $t) => $t->dropColumn(['eva_state', 'eva_draft']));
    }
};
