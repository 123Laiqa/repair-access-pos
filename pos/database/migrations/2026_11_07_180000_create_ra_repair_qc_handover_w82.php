<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('ra_repair_qc_checks', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id'); $t->unsignedBigInteger('recorded_by');
            $t->string('result',12); $t->json('checks'); $t->text('notes'); $t->timestamps();
            $t->index(['ra_shop_id','ra_repair_id','id'],'ra_w82_qc_ticket');
            $t->foreign('ra_shop_id','w821_qc_shop_fk')->references('id')->on('ra_shops')->restrictOnDelete();
            $t->foreign('ra_branch_id','w821_qc_branch_fk')->references('id')->on('ra_branches')->restrictOnDelete();
            $t->foreign('ra_repair_id','w821_qc_repair_fk')->references('id')->on('ra_repairs')->restrictOnDelete();
            $t->foreign('recorded_by','w821_qc_user_fk')->references('id')->on('users')->restrictOnDelete();
        });
        Schema::create('ra_repair_qc_approvals', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id')->unique(); $t->unsignedBigInteger('ra_repair_qc_check_id');
            $t->unsignedBigInteger('approved_by'); $t->text('notes')->nullable(); $t->timestamps();
            $t->index(['ra_shop_id','ra_branch_id'],'ra_w82_approval_scope');
            $t->foreign('ra_shop_id','w821_ap_shop_fk')->references('id')->on('ra_shops')->restrictOnDelete();
            $t->foreign('ra_branch_id','w821_ap_branch_fk')->references('id')->on('ra_branches')->restrictOnDelete();
            $t->foreign('ra_repair_id','w821_ap_repair_fk')->references('id')->on('ra_repairs')->restrictOnDelete();
            $t->foreign('ra_repair_qc_check_id','w821_ap_check_fk')->references('id')->on('ra_repair_qc_checks')->restrictOnDelete();
            $t->foreign('approved_by','w821_ap_user_fk')->references('id')->on('users')->restrictOnDelete();
        });
        Schema::create('ra_repair_handovers', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id')->unique(); $t->unsignedBigInteger('ra_repair_qc_approval_id');
            $t->unsignedBigInteger('handed_over_by'); $t->string('receiver_name',160);
            $t->string('method',25); $t->text('notes')->nullable(); $t->timestamps();
            $t->index(['ra_shop_id','ra_branch_id'],'ra_w82_handover_scope');
            $t->foreign('ra_shop_id','w821_ho_shop_fk')->references('id')->on('ra_shops')->restrictOnDelete();
            $t->foreign('ra_branch_id','w821_ho_branch_fk')->references('id')->on('ra_branches')->restrictOnDelete();
            $t->foreign('ra_repair_id','w821_ho_repair_fk')->references('id')->on('ra_repairs')->restrictOnDelete();
            $t->foreign('ra_repair_qc_approval_id','w821_ho_approval_fk')->references('id')->on('ra_repair_qc_approvals')->restrictOnDelete();
            $t->foreign('handed_over_by','w821_ho_user_fk')->references('id')->on('users')->restrictOnDelete();
        });
    }
    public function down(): void {
        Schema::dropIfExists('ra_repair_handovers');
        Schema::dropIfExists('ra_repair_qc_approvals');
        Schema::dropIfExists('ra_repair_qc_checks');
    }
};
