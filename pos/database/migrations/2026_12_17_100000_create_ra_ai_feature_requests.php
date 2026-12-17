<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_ai_feature_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('ra_shop_id');
            $table->unsignedBigInteger('actor_id');
            $table->string('status', 20);
            $table->text('prompt')->nullable();
            $table->json('result')->nullable();
            $table->uuid('run_id')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->dateTime('expires_at')->index();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['ra_shop_id', 'actor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_ai_feature_requests');
    }
};
