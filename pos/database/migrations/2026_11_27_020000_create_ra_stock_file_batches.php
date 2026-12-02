<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_stock_file_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('ra_shop_id')->constrained('ra_shops');
            $table->foreignId('ra_branch_id')->constrained('ra_branches');
            $table->foreignId('actor_id')->constrained('users');
            $table->json('rows');
            $table->timestamp('created_at');
            $table->index(['ra_shop_id', 'ra_branch_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_stock_file_batches');
    }
};
