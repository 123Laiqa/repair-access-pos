<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_branch_repair_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $table->foreignId('ra_branch_id')->constrained('ra_branches')->cascadeOnDelete();
            $table->string('scope', 12);
            $table->unsignedBigInteger('target_id');
            $table->boolean('disabled')->default(false);
            $table->unsignedInteger('price_pence')->nullable();
            $table->timestamps();
            $table->unique(['ra_shop_id', 'ra_branch_id', 'scope', 'target_id'], 'ra_branch_repair_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_branch_repair_rules');
    }
};
