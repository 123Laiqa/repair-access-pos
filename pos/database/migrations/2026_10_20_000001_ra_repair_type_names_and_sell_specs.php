<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_repair_type_names',function(Blueprint $t){
   $t->id(); $t->string('name',160)->unique(); $t->unsignedBigInteger('created_by')->nullable(); $t->timestamps();
  });
  Schema::table('ra_sell_valuations',function(Blueprint $t){
   $t->unsignedSmallInteger('memory_gb')->nullable(); $t->string('colour',80)->nullable();
  });
 }
 public function down(): void {
  Schema::table('ra_sell_valuations',function(Blueprint $t){$t->dropColumn(['memory_gb','colour']);});
  Schema::dropIfExists('ra_repair_type_names');
 }
};
