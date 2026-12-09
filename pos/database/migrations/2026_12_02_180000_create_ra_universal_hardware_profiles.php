<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (Schema::hasTable('ra_universal_hardware_profiles')) return;
        Schema::create('ra_universal_hardware_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('receipt_paper', 12)->default('80mm');
            $t->string('receipt_transport', 20)->default('browser');
            $t->string('receipt_connection', 20)->default('usb');
            $t->string('receipt_model', 120)->nullable();
            $t->string('label_connection', 20)->default('usb');
            $t->string('label_model', 120)->nullable();
            $t->string('scanner_connection', 20)->default('usb_hid');
            $t->string('scanner_model', 120)->nullable();
            $t->string('scanner_suffix', 12)->default('enter');
            $t->string('scanner_format', 20)->default('auto');
            $t->string('drawer_mode', 24)->default('manual');
            $t->string('drawer_model', 120)->nullable();
            $t->string('workstation_os', 16)->default('windows');
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('updated_by');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'ra_branch_id'], 'ra_hw_profile_shop_branch_unique');
            $t->index('ra_branch_id');
        });
    }
    public function down(): void { Schema::dropIfExists('ra_universal_hardware_profiles'); }
};
