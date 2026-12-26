<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Emails a person sees in the POS with Eva's help (made-up ones for now), and the replies written to them. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_my_emails', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->boolean('sample')->default(true);
            $t->string('from_name', 120);
            $t->string('from_email', 190);
            $t->string('subject', 200);
            $t->text('body');
            $t->string('matters', 60)->nullable(); // why it needs the person; empty means it can wait
            $t->dateTime('came_at');
            $t->dateTime('read_at')->nullable();
            $t->text('reply')->nullable();
            $t->dateTime('sent_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'came_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_my_emails');
    }
};
