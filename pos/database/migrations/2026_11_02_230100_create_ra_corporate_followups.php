<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_corporate_followups', function (Blueprint $t) {
   $t->id(); $t->unsignedBigInteger('shop_id'); $t->unsignedBigInteger('batch_id');
   $t->unsignedBigInteger('device_id')->nullable(); $t->unsignedBigInteger('created_by');
   $t->unsignedBigInteger('completed_by')->nullable(); $t->string('subject',160);
   $t->text('note')->nullable(); $t->date('due_on')->nullable();
   $t->string('status',16)->default('open'); $t->timestamp('completed_at')->nullable();
   $t->timestamps(); $t->index(['shop_id','status','due_on']);
   $t->index(['shop_id','batch_id']);
  });
 }
 public function down(): void { throw new \RuntimeException('Manual rollback required: follow-up history must be preserved.'); }
};
