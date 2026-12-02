<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('ra_customer_devices',function(Blueprint $t){
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
            $t->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();
            $t->foreignId('ra_customer_id')->constrained('ra_customers')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->string('device_brand',100);
            $t->string('device_model',130);
            $t->string('imei_serial',120)->nullable();
            $t->text('notes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['ra_shop_id','imei_serial'],'ra_w101_shop_serial_unique');
            $t->index(['ra_shop_id','ra_branch_id','ra_customer_id'],'ra_w101_scope_customer_idx');
        });
    }
    public function down(): void { Schema::dropIfExists('ra_customer_devices'); }
};
