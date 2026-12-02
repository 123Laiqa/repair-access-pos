<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('ra_customer_complaints', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('assigned_to')->nullable();
            $t->string('reference', 64);
            $t->string('customer_name', 160);
            $t->string('subject', 200);
            $t->string('category', 30);
            $t->string('priority', 16)->default('normal');
            $t->string('status', 28)->default('open');
            $t->text('description');
            $t->timestamp('first_responded_at')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamp('escalated_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id','reference'], 'ra_w111_reference_unique');
            $t->index(['ra_shop_id','ra_branch_id','status'], 'ra_w111_scope_status');
            $t->foreign('ra_shop_id','ra_w111_case_shop_fk')->references('id')->on('ra_shops')->restrictOnDelete();
            $t->foreign('ra_branch_id','ra_w111_case_branch_fk')->references('id')->on('ra_branches')->restrictOnDelete();
            $t->foreign('created_by','ra_w111_case_creator_fk')->references('id')->on('users')->restrictOnDelete();
            $t->foreign('assigned_to','ra_w111_case_assignee_fk')->references('id')->on('users')->restrictOnDelete();
        });
        Schema::create('ra_customer_complaint_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_customer_complaint_id');
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('actor_id');
            $t->string('event_type', 24);
            $t->string('from_status', 28)->nullable();
            $t->string('to_status', 28);
            $t->text('message');
            $t->boolean('platform_private')->default(false);
            $t->timestamp('created_at')->useCurrent();
            $t->index(['ra_customer_complaint_id','id'], 'ra_w111_case_event_history');
            $t->foreign('ra_customer_complaint_id','ra_w111_event_case_fk')->references('id')->on('ra_customer_complaints')->restrictOnDelete();
            $t->foreign('ra_shop_id','ra_w111_event_shop_fk')->references('id')->on('ra_shops')->restrictOnDelete();
            $t->foreign('actor_id','ra_w111_event_actor_fk')->references('id')->on('users')->restrictOnDelete();
        });
    }
    public function down(): void {
        throw new RuntimeException('W111 complaint audit data is intentionally non-destructive; use a reviewed recovery plan.');
    }
};
