<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Super Admin research tools: platform app keys, each admin's own account connection, and a search log. Additive.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_research_apps')) {
            Schema::create('ra_research_apps', function (Blueprint $t) {
                $t->id();
                $t->string('provider', 10)->unique();
                $t->string('client_id', 120);
                $t->text('client_secret_encrypted');
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_research_connections')) {
            Schema::create('ra_research_connections', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->string('provider', 10);
                $t->string('account_name', 120)->nullable();
                $t->string('ig_business_id', 40)->nullable();
                $t->text('token_encrypted');
                $t->dateTime('expires_at')->nullable();
                $t->timestamps();
                $t->unique(['user_id', 'provider']);
            });
        }
        if (!Schema::hasTable('ra_research_log')) {
            Schema::create('ra_research_log', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->string('tool', 20);
                $t->string('query', 200);
                $t->unsignedInteger('results')->default(0);
                $t->dateTime('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['ra_research_log', 'ra_research_connections', 'ra_research_apps'] as $t) Schema::dropIfExists($t);
    }
};
