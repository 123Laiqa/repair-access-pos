<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if (Schema::hasTable('ra_wholesale_supplier_applications')) return;
  Schema::create('ra_wholesale_supplier_applications',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('ra_shop_id')->unique();$t->unsignedBigInteger('submitted_by');
   $t->string('business_name',180);$t->string('business_registration',90)->nullable();
   $t->string('contact_email',180);$t->string('phone',60)->nullable();
   $t->string('products_offered',800);$t->string('status',24)->default('pending');
   $t->text('review_note')->nullable();$t->unsignedBigInteger('reviewed_by')->nullable();
   $t->timestamp('reviewed_at')->nullable();$t->timestamps();$t->index(['status','created_at']);
  });
 }
 public function down(): void { Schema::dropIfExists('ra_wholesale_supplier_applications'); }
};
