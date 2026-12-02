<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('ra_trade_provider_coverage')) {
            Schema::create('ra_trade_provider_coverage', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('application_id')->unique('ra_tpc_application_uq');
                $table->text('postcode_prefixes')->nullable();
                $table->text('coverage_notes')->nullable();
                $table->text('trade_terms')->nullable();
                $table->timestamps();
            });
        }
    }
    public function down(): void { Schema::dropIfExists('ra_trade_provider_coverage'); }
};
