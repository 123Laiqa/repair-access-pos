<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        foreach (['ra_sell_valuations','ra_catalog_repair_types','ra_repair_services'] as $table) {
            if (!Schema::hasColumn($table,'category_id')) {
                Schema::table($table, function (Blueprint $t) { $t->unsignedBigInteger('category_id')->nullable()->index(); });
            }
        }
    }
    public function down(): void {
        // Do not roll back this migration in production: populated category references would be lost.
        foreach (['ra_sell_valuations','ra_catalog_repair_types','ra_repair_services'] as $table) {
            if (Schema::hasColumn($table,'category_id')) {
                Schema::table($table, function (Blueprint $t) { $t->dropColumn('category_id'); });
            }
        }
    }
};
