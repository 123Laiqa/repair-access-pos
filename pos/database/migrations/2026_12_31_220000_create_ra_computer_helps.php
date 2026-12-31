<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One row for each time a shop asked for screen help: who asked, who came, who allowed it and how it ended. Never a picture. Additive only.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_computer_helps')) Schema::create('ra_computer_helps', function (Blueprint $t) {
            $t->id();
            $t->uuid('uid')->unique();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_device_id')->index();
            $t->unsignedBigInteger('open_device_id')->nullable()->unique(); // the same computer while it is open, so there is only ever one
            $t->string('status', 10); // asked | offered | live | ended
            $t->unsignedBigInteger('asked_by');
            $t->string('via', 8)->default('page'); // page | eva
            $t->unsignedBigInteger('ra_support_ticket_id')->nullable();
            $t->unsignedBigInteger('viewer_id')->nullable();
            $t->string('viewer_key', 64)->nullable(); // which browser of theirs, as a hash
            $t->dateTime('answer_by'); // asked: when it lapses; offered: when the shop must have answered
            $t->unsignedBigInteger('allowed_by')->nullable();
            $t->string('what', 8)->nullable(); // window | screen
            $t->boolean('paused')->default(false);
            $t->dateTime('started_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->dateTime('ended_at')->nullable();
            $t->string('end_why', 20)->nullable();
            $t->unsignedBigInteger('ended_by')->nullable();
            $t->timestamps();
            $t->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_computer_helps');
    }
};
