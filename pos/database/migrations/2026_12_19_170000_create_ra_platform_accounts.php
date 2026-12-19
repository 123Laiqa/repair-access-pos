<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Super Admin accounts (encrypted keys for Repair Access's own provider accounts), resold services with a
// price and per-shop monthly caps, usage per month, and who connects each integration. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_platform_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('slot', 40)->unique();
            $t->json('plain')->nullable();
            $t->text('secrets_encrypted')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_resell_services', function (Blueprint $t) {
            $t->id();
            $t->string('service', 40)->unique();
            $t->boolean('enabled')->default(false);
            $t->unsignedInteger('price_pence')->default(0);
            $t->unsignedInteger('default_cap')->default(0);
            $t->boolean('terms_confirmed')->default(false);
            $t->string('note', 300)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_resell_shop_services', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('service', 40);
            $t->boolean('enabled')->default(false);
            $t->unsignedInteger('cap')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'service']);
        });
        Schema::create('ra_resell_usage', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('service', 40);
            $t->char('period', 7);
            $t->unsignedInteger('units')->default(0);
            $t->timestamp('warned_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'service', 'period']);
        });
        Schema::create('ra_integration_owners', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->unique();
            $t->string('owner', 10);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ra_integration_owners', 'ra_resell_usage', 'ra_resell_shop_services', 'ra_resell_services', 'ra_platform_accounts'] as $t) Schema::dropIfExists($t);
    }
};
