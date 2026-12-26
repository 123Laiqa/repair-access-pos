<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Eva's reminders, each person's alert choices, and what is waiting in a connected dashboard (record ids only). Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_eva_reminders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->string('what', 200);
            $t->dateTime('due_at');
            $t->string('every', 10)->default(''); // '', day, week
            $t->dateTime('told_at')->nullable();
            $t->dateTime('done_at')->nullable();
            $t->timestamps();
            $t->index(['done_at', 'told_at', 'due_at'], 'ra_eva_rem_due');
        });
        Schema::create('ra_eva_alert_choices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $t->boolean('alerts')->default(true);
            $t->boolean('sound')->default(true);
            $t->text('topics')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_eva_waiting', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('kind', 24);
            $t->mediumText('ids');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_eva_waiting');
        Schema::dropIfExists('ra_eva_alert_choices');
        Schema::dropIfExists('ra_eva_reminders');
    }
};
