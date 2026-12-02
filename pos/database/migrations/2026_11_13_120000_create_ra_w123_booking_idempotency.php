<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_w123_booking_idempotency',function(Blueprint $table){
   $table->id();
   $table->unsignedBigInteger('ra_shop_id');
   $table->string('external_booking_id',120);
   $table->char('payload_hash',64);
   $table->unsignedBigInteger('request_id')->nullable();
   $table->timestamps();
   $table->unique(['ra_shop_id','external_booking_id'],'ra_w123_shop_external_unique');
   $table->index('request_id','ra_w123_request_id_index');
   $table->foreign('ra_shop_id')->references('id')->on('ra_shops');
   $table->foreign('request_id')->references('id')->on('ra_public_repair_requests');
  });
 }
 public function down(): void { Schema::dropIfExists('ra_w123_booking_idempotency'); }
};
