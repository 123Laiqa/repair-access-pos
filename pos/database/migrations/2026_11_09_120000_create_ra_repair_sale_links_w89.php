<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_repair_sale_links', function (Blueprint $t) {
   $t->id();
   $t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
   $t->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();
   $t->foreignId('ra_repair_id')->unique()->constrained('ra_repairs')->restrictOnDelete();
   $t->foreignId('ra_sale_id')->unique()->constrained('ra_sales')->restrictOnDelete();
   $t->foreignId('linked_by')->constrained('users')->restrictOnDelete();
   $t->string('evidence_reference',160);
   $t->text('reason');
   $t->timestamps();
   $t->index(['ra_shop_id','ra_branch_id']);
  });
 }
 public function down(): void {Schema::dropIfExists('ra_repair_sale_links');}
};
