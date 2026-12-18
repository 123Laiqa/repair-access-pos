<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_shipstation_connections')) Schema::create('ra_shipstation_connections', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->text('api_key_encrypted');
            $t->text('api_secret_encrypted');
            $t->boolean('active')->default(false);
            $t->timestamp('pulled_until')->nullable();
            $t->timestamp('last_run_at')->nullable();
            $t->string('last_error', 255)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_shipstation_connections');
    }
};
