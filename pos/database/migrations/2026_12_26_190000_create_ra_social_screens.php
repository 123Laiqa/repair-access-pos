<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Eva's social media screens (approved 26 Dec 2026). New tables only. */
return new class extends Migration
{
    public function up(): void
    {
        // One post on one day of a shop's week. Nothing leaves this table without the owner's yes.
        Schema::create('ra_week_posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->unsignedBigInteger('ra_branch_id')->nullable();
            $t->date('day');
            $t->string('time', 5);                           // UK time, HH:MM
            $t->string('kind', 20);                          // tip | offer | price | clip | hours | before_after | idea | own
            $t->string('from_key', 80)->nullable();          // the idea or fact it came from; one per week
            $t->string('title', 80);
            $t->text('words');
            $t->json('art')->nullable();                     // the card: look and three lines
            $t->json('targets');
            $t->string('note', 255)->nullable();
            $t->string('photo', 160)->nullable();
            $t->unsignedBigInteger('ra_design_job_id')->nullable(); // the picture or clip that goes out
            $t->string('tiktok_who', 12)->nullable();
            $t->string('status', 10)->default('draft');      // draft | yes | skipped | missed
            $t->unsignedBigInteger('ra_social_post_id')->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->dateTime('decided_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'day']);
            $t->index(['status', 'day']);
        });
        // The first time a week is opened Eva writes it, once.
        Schema::create('ra_week_plans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->date('monday');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'monday']);
        });
        Schema::create('ra_idea_passes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->string('from_key', 80);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'from_key']);
        });
        // Shops to watch. No shop id: the shared list kept in Super Admin. Otherwise one shop's own addition.
        Schema::create('ra_watch_shops', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->nullable()->index();
            $t->string('name', 100);
            $t->string('town', 80)->nullable();
            $t->string('facebook', 120)->nullable();
            $t->string('instagram', 60)->nullable();
            $t->string('tiktok', 60)->nullable();
            $t->string('website', 190)->nullable();
            $t->string('status', 10)->default('new');        // new | kept | rejected
            $t->string('reason', 12)->nullable();            // uk | kind | weak | small
            $t->boolean('example')->default(false);
            $t->string('found_by', 10)->default('hand');     // hand | search
            $t->json('figures')->nullable();                 // counts and links only, never another shop's words or pictures
            $t->dateTime('read_at')->nullable();
            $t->dateTime('tried_at')->nullable();
            $t->unsignedBigInteger('added_by')->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->dateTime('decided_at')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_watch_hidden', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->foreignId('ra_watch_shop_id')->constrained('ra_watch_shops')->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'ra_watch_shop_id']);
        });
        Schema::create('ra_watch_settings', function (Blueprint $t) {
            $t->id();
            $t->json('looks_for')->nullable();
            $t->boolean('search_on')->default(false);
            $t->unsignedInteger('search_limit')->default(100);
            $t->string('search_month', 7)->nullable();
            $t->unsignedInteger('search_used')->default(0);
            $t->dateTime('search_tested_at')->nullable();
            $t->string('search_problem', 190)->nullable();
            $t->timestamps();
        });
        // A person who wrote to the shop. WhatsApp keeps its messages where they already are.
        Schema::create('ra_buyer_threads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->unsignedBigInteger('ra_branch_id')->nullable();
            $t->string('channel', 20);                       // facebook | instagram | whatsapp | tiktok
            $t->string('kind', 10)->default('message');      // message | comment
            $t->string('person_key', 120);
            $t->string('who', 120)->nullable();
            $t->string('label', 8)->nullable();              // book | buy | price | else
            $t->string('why', 190)->nullable();
            $t->unsignedBigInteger('moved_by')->nullable();  // a person's choice is never changed back
            $t->unsignedBigInteger('ra_repair_id')->nullable();
            $t->dateTime('last_in_at');
            $t->dateTime('last_out_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'channel', 'kind', 'person_key'], 'ra_buyer_thread_uq');
            $t->index(['ra_shop_id', 'last_in_at']);
        });
        Schema::create('ra_buyer_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_buyer_thread_id')->constrained('ra_buyer_threads')->cascadeOnDelete();
            $t->string('direction', 3);
            $t->text('body');
            $t->string('external_id', 190)->nullable();
            $t->unsignedBigInteger('sent_by')->nullable();
            $t->dateTime('said_at');
            $t->timestamps();
            $t->unique(['ra_buyer_thread_id', 'external_id'], 'ra_buyer_message_uq');
        });
    }

    public function down(): void
    {
        foreach (['ra_buyer_messages', 'ra_buyer_threads', 'ra_watch_settings', 'ra_watch_hidden', 'ra_watch_shops', 'ra_idea_passes', 'ra_week_plans', 'ra_week_posts'] as $t) Schema::dropIfExists($t);
    }
};
