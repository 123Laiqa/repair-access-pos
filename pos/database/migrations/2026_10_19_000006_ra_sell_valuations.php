<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
 public function up(): void {
  Schema::create('ra_sell_valuations', function(Blueprint $t) {
   $t->id();
   $t->unsignedBigInteger('ra_shop_id');
   $t->unsignedBigInteger('device_id');
   $t->unsignedSmallInteger('storage_gb')->nullable();
   $t->string('grade',40)->default('Good');
   $t->string('condition',80)->default('Fully working');
   $t->unsignedBigInteger('offer_pence');
   $t->text('notes')->nullable();
   $t->boolean('active')->default(true);
   $t->timestamp('junked_at')->nullable();
   $t->unsignedBigInteger('junked_by')->nullable();
   $t->boolean('was_active')->nullable();
   $t->timestamps();
   $t->index(['ra_shop_id','junked_at','active'],'ra_sell_shop_status_idx');
   $t->index(['ra_shop_id','device_id'],'ra_sell_shop_device_idx');
   $t->foreign('device_id','ra_sell_device_fk')->references('id')->on('ra_catalog_devices')->restrictOnDelete();
  });
 }
 public function down(): void { Schema::dropIfExists('ra_sell_valuations'); }
};
