<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('ra_stripe_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->string('mode', 10);
            $t->string('publishable_key')->nullable();
            $t->text('secret_key_encrypted')->nullable();
            $t->text('webhook_secret_encrypted')->nullable();
            $t->boolean('enabled')->default(false);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'mode']);
        });
    }

    public function down(): void {
        Schema::dropIfExists('ra_stripe_settings');
    }
};
