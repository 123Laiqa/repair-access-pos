<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  if(!Schema::hasTable('ra_trade_cases'))Schema::create('ra_trade_cases',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('job_id')->index();$t->string('type',24);$t->string('status',24)->default('open');$t->string('subject',180);$t->text('description');$t->unsignedBigInteger('opened_by');$t->unsignedBigInteger('updated_by')->nullable();$t->dateTime('resolved_at')->nullable();$t->timestamps();
  });
  if(!Schema::hasTable('ra_trade_case_events'))Schema::create('ra_trade_case_events',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('case_id')->index();$t->unsignedBigInteger('actor_id');$t->string('action',40);$t->string('from_status',24)->nullable();$t->string('to_status',24);$t->text('note')->nullable();$t->timestamps();
  });
 }
 public function down():void {throw new \RuntimeException('Trade case history requires reviewed manual rollback.');}
};
