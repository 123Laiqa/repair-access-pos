<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Marketing screens (approved 25 Dec 2026): where each repair came from, calls and messages waiting to be matched, and staff
// reminders. Additive; the switch stays off. down() drops exactly what up() adds.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_marketing_contacts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->unsignedBigInteger('ra_branch_id')->nullable();
            $t->string('channel', 20);
            $t->string('kind', 12);                          // call | message
            $t->string('external_id', 190);
            $t->dateTime('happened_at');
            $t->unsignedInteger('seconds')->nullable();
            $t->string('who', 120)->nullable();              // caller number or name, only when the channel gives it
            $t->string('place', 120)->nullable();
            $t->string('about', 190)->nullable();
            $t->string('outcome', 10)->nullable();           // job | no_job | nobody
            $t->unsignedBigInteger('ra_repair_id')->nullable()->unique('ra_mk_contact_repair_uq');
            $t->unsignedBigInteger('answered_by')->nullable();
            $t->dateTime('answered_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'channel', 'external_id'], 'ra_mk_contact_uq');
            $t->index(['ra_shop_id', 'outcome', 'happened_at'], 'ra_mk_contact_open');
        });
        Schema::create('ra_repair_channels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->foreignId('ra_repair_id')->unique()->constrained('ra_repairs')->cascadeOnDelete();
            $t->string('channel', 20)->nullable();           // null: only the cost was typed
            $t->string('how', 10)->nullable();               // asked | call | message | website
            $t->unsignedBigInteger('cost_pence')->nullable(); // typed by staff; wins over the parts on the ticket
            $t->unsignedBigInteger('set_by')->nullable();
            $t->dateTime('set_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'channel']);
        });
        Schema::create('ra_marketing_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops')->cascadeOnDelete();
            $t->boolean('is_on')->default(true);
            $t->text('people')->nullable();                   // {"user id": true|false}
            $t->text('topics')->nullable();
            $t->unsignedSmallInteger('first_minutes')->default(30);
            $t->unsignedSmallInteger('every_minutes')->default(60);
            $t->unsignedTinyInteger('tell_after')->default(3);
            $t->boolean('tell_phone')->default(true);
            $t->boolean('tell_pos')->default(true);
            $t->boolean('aloud')->default(true);
            $t->boolean('suggest')->default(true);
            $t->date('suggested_on')->nullable();
            $t->dateTime('started_at');                      // nothing older than this is ever asked about
            $t->timestamps();
        });
        Schema::create('ra_marketing_reminders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->string('item', 40);                          // call:12, source:88, cost:88, listings:2026-12
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedTinyInteger('times')->default(0);
            $t->dateTime('last_at')->nullable();
            $t->dateTime('told_at')->nullable();
            $t->dateTime('left_out_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'item'], 'ra_mk_reminder_uq');
        });
    }

    public function down(): void
    {
        foreach (['ra_marketing_reminders', 'ra_marketing_rules', 'ra_repair_channels', 'ra_marketing_contacts'] as $t) Schema::dropIfExists($t);
    }
};
