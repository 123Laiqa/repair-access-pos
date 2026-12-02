<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_tax_settings',function(Blueprint $table){
   $table->id();
   $table->unsignedBigInteger('ra_shop_id')->unique();
   $table->string('vat_registration_status',24)->default('pending_review');
   $table->string('vat_number',32)->nullable();
   $table->decimal('default_vat_rate',5,2)->default(20);
   $table->boolean('margin_scheme_enabled')->default(false);
   $table->text('notes')->nullable();
   $table->timestamps();
  });
 }
 public function down(): void { Schema::dropIfExists('ra_tax_settings'); }
};
