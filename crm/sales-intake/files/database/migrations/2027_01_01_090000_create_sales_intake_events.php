<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sales_intake_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('installation_id');
            $t->uuid('source_id');
            $t->string('kind', 24);
            $t->string('fingerprint', 64);
            $t->string('result', 24);
            $t->unsignedBigInteger('client_id')->nullable();
            $t->unsignedBigInteger('shop_id')->nullable();
            $t->text('review_payload')->nullable();
            $t->timestamps();
            $t->unique(['installation_id','source_id']);
        });
        Schema::create('sales_intake_onboarding', function (Blueprint $t) {
            $t->unsignedBigInteger('client_id')->primary();
            $t->unsignedBigInteger('task_id')->unique();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_intake_onboarding');
        Schema::dropIfExists('sales_intake_events');
    }
};
