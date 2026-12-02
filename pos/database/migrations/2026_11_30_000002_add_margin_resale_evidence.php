<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_margin_evidence', function (Blueprint $table) {
            $table->unsignedBigInteger('resale_source_evidence_id')->nullable();
            $table->unsignedBigInteger('resale_return_line_id')->nullable();
            $table->unique('resale_source_evidence_id', 'ra_margin_resale_source_unique');
            $table->unique('resale_return_line_id', 'ra_margin_resale_return_unique');
            $table->foreign('resale_source_evidence_id', 'ra_margin_resale_source_fk')
                ->references('id')->on('ra_margin_evidence')->restrictOnDelete();
            $table->foreign('resale_return_line_id', 'ra_margin_resale_return_fk')
                ->references('id')->on('ra_sale_return_lines')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ra_margin_evidence', function (Blueprint $table) {
            $table->dropForeign('ra_margin_resale_source_fk');
            $table->dropForeign('ra_margin_resale_return_fk');
            $table->dropUnique('ra_margin_resale_source_unique');
            $table->dropUnique('ra_margin_resale_return_unique');
            $table->dropColumn(['resale_source_evidence_id', 'resale_return_line_id']);
        });
    }
};
