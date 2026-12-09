<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Warranty claims keep the repair's coverage as it was when the claim was made,
// and can be assigned to a member of the branch's staff. Nullable: older claims stay valid.
return new class extends Migration
{
    private const COLUMNS = ['warranty_days', 'warranty_starts_on', 'warranty_ends_on', 'coverage_basis', 'within_warranty', 'assigned_to', 'assigned_by', 'assigned_at'];

    public function up(): void
    {
        Schema::table('ra_repair_warranty_claims', function (Blueprint $t) {
            if (!Schema::hasColumn('ra_repair_warranty_claims', 'warranty_days')) $t->unsignedSmallInteger('warranty_days')->nullable();
            if (!Schema::hasColumn('ra_repair_warranty_claims', 'warranty_starts_on')) $t->date('warranty_starts_on')->nullable();
            if (!Schema::hasColumn('ra_repair_warranty_claims', 'warranty_ends_on')) $t->date('warranty_ends_on')->nullable();
            if (!Schema::hasColumn('ra_repair_warranty_claims', 'coverage_basis')) $t->string('coverage_basis', 20)->nullable(); // collected, completed
            if (!Schema::hasColumn('ra_repair_warranty_claims', 'within_warranty')) $t->boolean('within_warranty')->nullable();
            if (!Schema::hasColumn('ra_repair_warranty_claims', 'assigned_to')) $t->unsignedBigInteger('assigned_to')->nullable();
            if (!Schema::hasColumn('ra_repair_warranty_claims', 'assigned_by')) $t->unsignedBigInteger('assigned_by')->nullable();
            if (!Schema::hasColumn('ra_repair_warranty_claims', 'assigned_at')) $t->timestamp('assigned_at')->nullable();
        });
    }

    public function down(): void
    {
        $drop = array_values(array_filter(self::COLUMNS, fn ($c) => Schema::hasColumn('ra_repair_warranty_claims', $c)));
        if ($drop) Schema::table('ra_repair_warranty_claims', fn (Blueprint $t) => $t->dropColumn($drop));
    }
};
