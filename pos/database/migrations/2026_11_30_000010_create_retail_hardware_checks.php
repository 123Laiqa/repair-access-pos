<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_hardware_checks')) return;
        Schema::create('ra_hardware_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
            $table->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('check_key');
            $table->char('request_hash', 64);
            $table->string('check_type', 32);
            $table->string('device_model', 160);
            $table->string('connection', 160);
            $table->string('result', 12);
            $table->text('details');
            $table->dateTime('created_at');
            $table->unique(['ra_shop_id', 'check_key'], 'ra_hardware_check_shop_key_unique');
            $table->index(['ra_shop_id', 'ra_branch_id', 'check_type', 'id'], 'ra_hardware_check_branch_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_hardware_checks');
    }
};
