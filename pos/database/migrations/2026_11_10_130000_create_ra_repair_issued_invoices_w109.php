<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('ra_repair_issued_invoices',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_repair_id');$t->unsignedBigInteger('ra_customer_id');
   $t->unsignedBigInteger('ra_repair_invoice_draft_id');$t->unsignedBigInteger('ra_repair_charge_authorization_id');$t->unsignedBigInteger('issued_by');
   $t->unsignedBigInteger('invoice_sequence');$t->string('invoice_number',40);$t->unsignedBigInteger('gross_pence');$t->unsignedBigInteger('net_pence');$t->unsignedBigInteger('vat_pence');
   $t->string('vat_treatment',32);$t->string('vat_registration_number',32)->nullable();$t->string('tax_reason',240)->nullable();$t->char('currency',3)->default('GBP');
   $t->string('customer_name_snapshot',160);$t->string('repair_description_snapshot',240);$t->string('status',16)->default('issued');$t->timestamp('issued_at');$t->timestamps();
   $t->unique('ra_repair_id','ra_w109_one_invoice_per_repair');$t->unique('ra_repair_invoice_draft_id','ra_w109_one_invoice_per_draft');
   $t->unique(['ra_shop_id','invoice_sequence'],'ra_w109_shop_seq_unique');$t->unique(['ra_shop_id','invoice_number'],'ra_w109_shop_num_unique');
   $t->index(['ra_shop_id','ra_branch_id','issued_at'],'ra_w109_issued_scope');
   $t->foreign('ra_shop_id','ra_w109_shop_fk')->references('id')->on('ra_shops')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_branch_id','ra_w109_branch_fk')->references('id')->on('ra_branches')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_id','ra_w109_repair_fk')->references('id')->on('ra_repairs')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_customer_id','ra_w109_customer_fk')->references('id')->on('ra_customers')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_invoice_draft_id','ra_w109_draft_fk')->references('id')->on('ra_repair_invoice_drafts')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_charge_authorization_id','ra_w109_auth_fk')->references('id')->on('ra_repair_charge_authorizations')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('issued_by','ra_w109_actor_fk')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
  });
 }
 public function down():void {Schema::dropIfExists('ra_repair_issued_invoices');}
};
