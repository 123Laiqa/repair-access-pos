<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_repair_handovers')) {
            return;
        }
        Schema::table('ra_repair_handovers', function (Blueprint $table) {
            if (!Schema::hasColumn('ra_repair_handovers', 'payment_basis')) {
                $table->string('payment_basis', 20)->nullable()->after('method');
            }
            if (!Schema::hasColumn('ra_repair_handovers', 'ra_sale_id')) {
                $table->unsignedBigInteger('ra_sale_id')->nullable()->after('payment_basis');
            }
            if (!Schema::hasColumn('ra_repair_handovers', 'amount_due_pence')) {
                $table->unsignedBigInteger('amount_due_pence')->default(0)->after('ra_sale_id');
            }
            if (!Schema::hasColumn('ra_repair_handovers', 'identity_checked')) {
                $table->boolean('identity_checked')->default(false)->after('amount_due_pence');
            }
        });
        // Quality check is optional: a handover may be recorded without a QC approval.
        Schema::table('ra_repair_handovers', function (Blueprint $table) {
            $table->unsignedBigInteger('ra_repair_qc_approval_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('ra_repair_handovers')) {
            return;
        }
        Schema::table('ra_repair_handovers', function (Blueprint $table) {
            foreach (['payment_basis', 'ra_sale_id', 'amount_due_pence', 'identity_checked'] as $column) {
                if (Schema::hasColumn('ra_repair_handovers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
