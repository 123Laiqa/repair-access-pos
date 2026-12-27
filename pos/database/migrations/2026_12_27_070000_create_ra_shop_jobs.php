<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The five set jobs: which plans include each one, what each shop switched on, and what each job did.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_shop_job_plans')) Schema::create('ra_shop_job_plans', function (Blueprint $t) {
            $t->string('plan', 40); $t->string('job', 20); $t->boolean('enabled')->default(true); $t->timestamps();
            $t->primary(['plan', 'job']);
        });
        if (!Schema::hasTable('ra_shop_jobs')) Schema::create('ra_shop_jobs', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete(); $t->string('job', 20);
            $t->boolean('enabled')->default(false); $t->timestamp('enabled_at')->nullable(); $t->text('settings')->nullable(); $t->text('state')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable(); $t->timestamps();
            $t->unique(['ra_shop_id', 'job']);
        });
        if (!Schema::hasTable('ra_shop_job_runs')) Schema::create('ra_shop_job_runs', function (Blueprint $t) {
            $t->id(); $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete(); $t->unsignedBigInteger('ra_branch_id')->nullable();
            $t->string('job', 20); $t->string('ref', 60); // one row for each thing a job does, so nothing is ever sent twice
            $t->foreignId('ra_repair_id')->nullable()->constrained('ra_repairs')->cascadeOnDelete(); $t->unsignedBigInteger('ra_customer_id')->nullable()->index('ra_job_run_customer');
            $t->string('status', 12); $t->string('channel', 10)->nullable(); $t->string('reason', 60)->nullable();
            $t->string('subject', 250)->nullable(); $t->text('body')->nullable(); $t->unsignedBigInteger('sent_by')->nullable(); $t->timestamp('sent_at')->nullable(); $t->timestamps();
            $t->unique(['ra_shop_id', 'job', 'ref'], 'ra_job_run_once'); $t->index(['ra_shop_id', 'job', 'status'], 'ra_job_run_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_shop_job_runs'); Schema::dropIfExists('ra_shop_jobs'); Schema::dropIfExists('ra_shop_job_plans');
    }
};
