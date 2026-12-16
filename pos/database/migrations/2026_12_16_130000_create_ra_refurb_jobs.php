<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_refurb_jobs')) Schema::create('ra_refurb_jobs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_serial_unit_id');
            $t->unsignedBigInteger('source_product_id');
            $t->unsignedBigInteger('result_product_id')->nullable();
            $t->string('serial', 120);
            // testing | wiped | grading | done | scrapped
            $t->string('status', 12)->default('testing');
            $t->json('checks')->nullable();          // key => pass | fail | n/a
            $t->string('wipe_method', 60)->nullable();
            $t->string('wipe_reference', 120)->nullable();
            $t->unsignedBigInteger('wiped_by')->nullable();
            $t->timestamp('wiped_at')->nullable();
            $t->string('grade', 2)->nullable();
            $t->text('grade_notes')->nullable();
            $t->unsignedBigInteger('acquisition_pence')->default(0);
            $t->unsignedBigInteger('parts_pence')->default(0);
            $t->unsignedBigInteger('labour_pence')->default(0);
            $t->unsignedBigInteger('qc_by')->nullable();
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('closed_by')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->string('close_reason', 200)->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status'], 'ra_refurb_status_idx');
        });
        if (!Schema::hasTable('ra_refurb_parts')) Schema::create('ra_refurb_parts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_refurb_job_id');
            $t->unsignedBigInteger('ra_product_id');
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_cost_pence');
            $t->unsignedBigInteger('added_by');
            $t->timestamps();
        });
        if (Schema::hasTable('ra_serial_units') && !Schema::hasColumn('ra_serial_units', 'grade')) {
            Schema::table('ra_serial_units', fn (Blueprint $t) => $t->string('grade', 2)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_serial_units', 'grade')) Schema::table('ra_serial_units', fn (Blueprint $t) => $t->dropColumn('grade'));
        Schema::dropIfExists('ra_refurb_parts');
        Schema::dropIfExists('ra_refurb_jobs');
    }
};
