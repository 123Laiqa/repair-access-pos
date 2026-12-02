<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_repair_quote_versions', function (Blueprint $table) {
            $table->date('valid_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ra_repair_quote_versions', function (Blueprint $table) {
            $table->dropColumn('valid_until');
        });
    }
};
