<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if (!Schema::hasTable('ra_public_repair_requests')) Schema::create('ra_public_repair_requests', function(Blueprint $t){
   $t->id(); $t->foreignId('ra_shop_id')->constrained('ra_shops'); $t->foreignId('ra_branch_id')->constrained('ra_branches');
   $t->string('reference',42)->unique(); $t->string('customer_name',160); $t->string('customer_phone',40); $t->string('customer_email',200)->nullable();
   $t->string('device_brand',100);$t->string('device_model',130);$t->text('issue');$t->string('status',25)->default('pending');
   $t->text('staff_notes')->nullable();$t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('reviewed_at')->nullable();$t->timestamps();
   $t->index(['ra_shop_id','ra_branch_id','status']);
  });
  if (!Schema::hasTable('ra_repair_warranty_claims')) Schema::create('ra_repair_warranty_claims', function(Blueprint $t){
   $t->id();$t->foreignId('ra_shop_id')->constrained('ra_shops');$t->foreignId('ra_branch_id')->constrained('ra_branches');
   $t->foreignId('ra_repair_id')->constrained('ra_repairs');$t->string('reference',45)->unique();$t->text('issue');
   $t->string('status',30)->default('submitted');$t->text('staff_notes')->nullable();
   $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('reviewed_at')->nullable();$t->timestamps();
   $t->index(['ra_shop_id','ra_branch_id','status']);
  });
 }
 public function down(): void {Schema::dropIfExists('ra_repair_warranty_claims');Schema::dropIfExists('ra_public_repair_requests');}
};
