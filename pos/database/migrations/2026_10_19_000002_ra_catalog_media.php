<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('ra_catalog_media',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('ra_shop_id');$t->string('entity_type',30);$t->unsignedBigInteger('entity_id');
   $t->string('path',255);$t->string('alt_text',180)->nullable();$t->timestamps();
   $t->unique(['ra_shop_id','entity_type','entity_id'],'ra_cat_media_unique');
   $t->index(['ra_shop_id','entity_type']);
  });
 }
 public function down():void {Schema::dropIfExists('ra_catalog_media');}
};
