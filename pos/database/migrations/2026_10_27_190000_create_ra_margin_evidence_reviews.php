<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('ra_margin_evidence_reviews',function(Blueprint $t) {
  $t->id(); $t->unsignedBigInteger('ra_margin_evidence_id');$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');
  $t->string('previous_status',32);$t->string('new_status',32);$t->text('review_note');$t->unsignedBigInteger('reviewed_by');$t->timestamps();
  $t->index(['ra_shop_id','ra_margin_evidence_id'],'ra_margin_review_shop_item');
 }); }
 public function down(): void { Schema::dropIfExists('ra_margin_evidence_reviews'); }
};
