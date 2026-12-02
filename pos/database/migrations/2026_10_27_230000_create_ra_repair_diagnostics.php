<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('ra_repair_diagnostics',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_repair_id');$t->unsignedBigInteger('created_by');$t->string('condition',20);$t->text('diagnosis');$t->json('checklist');$t->timestamps();$t->index(['ra_shop_id','ra_branch_id','ra_repair_id'],'ra_diag_scope');});}
 public function down():void {Schema::dropIfExists('ra_repair_diagnostics');}
};
