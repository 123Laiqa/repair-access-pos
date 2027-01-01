<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_sales_intake_outbox', function (Blueprint $t) {
            $t->id();
            $t->uuid('source_id')->unique();
            $t->string('kind', 24);
            $t->text('payload')->nullable();
            $t->timestamp('next_attempt_at')->nullable()->index();
            $t->timestamp('sent_at')->nullable();
            $t->unsignedInteger('attempts')->default(0);
            $t->string('last_result', 32)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('ra_sales_intake_outbox'); }
};
