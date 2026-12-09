<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Shop-branded POS addresses (pos.example.co.uk) whose cPanel only forwards to this server.
    public function up(): void
    {
        if (Schema::hasTable('ra_frontend_sites')) return;
        Schema::create('ra_frontend_sites', function (Blueprint $table) {
            $table->id();
            $table->string('host', 190)->unique();
            $table->string('slug', 190)->unique();
            $table->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $table->unsignedBigInteger('default_branch_id')->nullable();
            $table->text('secret'); // encrypted with APP_KEY
            $table->string('status', 20)->default('active'); // active | disabled
            $table->boolean('storefront_enabled')->default(false);
            $table->unsignedInteger('assets_version')->default(1);
            $table->string('notes', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_frontend_sites');
    }
};
