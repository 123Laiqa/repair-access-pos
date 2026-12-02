<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_repair_quote_versions', function(Blueprint $t){
   $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id'); $t->unsignedBigInteger('ra_repair_id');
   $t->unsignedInteger('version'); $t->unsignedBigInteger('amount_pence'); $t->text('description');
   $t->string('status',30)->default('awaiting_decision'); $t->unsignedBigInteger('created_by');
   $t->unsignedBigInteger('decided_by')->nullable(); $t->string('decision_source',30)->nullable(); $t->text('decision_note')->nullable();
   $t->timestamp('decided_at')->nullable(); $t->timestamps();
   $t->unique(['ra_repair_id','version'],'ra_quote_repair_version_unique');
   $t->index(['ra_shop_id','ra_branch_id','ra_repair_id'],'ra_quote_scope_idx');
  });
 }
 public function down(): void { Schema::dropIfExists('ra_repair_quote_versions'); }
};
