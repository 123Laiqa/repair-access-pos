<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_cash_branch_locks')) {
            Schema::create('ra_cash_branch_locks', function (Blueprint $table) {
                $table->foreignId('ra_branch_id')->primary()->constrained('ra_branches')->restrictOnDelete();
                $table->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_cash_branch_locks');
    }
};
