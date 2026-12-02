<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_category_junk', function(Blueprint $t) {
   $t->id();
   $t->unsignedBigInteger('ra_shop_id');
   $t->unsignedBigInteger('category_id');
   $t->boolean('was_active');
   $t->unsignedBigInteger('junked_by');
   $t->timestamp('junked_at');
   $t->timestamps();
   $t->unique(['ra_shop_id','category_id'],'ra_category_junk_unique');
   $t->foreign('ra_shop_id')->references('id')->on('ra_shops');
   $t->foreign('category_id')->references('id')->on('ra_catalog_categories')->restrictOnDelete();
  });
 }
 public function down(): void { Schema::dropIfExists('ra_category_junk'); }
};
