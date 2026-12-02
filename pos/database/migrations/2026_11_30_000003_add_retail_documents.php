<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('ra_customers', 'address')) {
            Schema::table('ra_customers', function (Blueprint $table) {
                $table->text('address')->nullable();
            });
        }
        if (!Schema::hasTable('ra_retail_sale_documents')) {
            Schema::create('ra_retail_sale_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
            $table->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();
            $table->foreignId('ra_sale_id')->unique()->constrained('ra_sales')->restrictOnDelete();
            $table->json('snapshot');
            $table->char('snapshot_sha256', 64);
                $table->dateTime('issued_at');
                $table->dateTime('created_at');
            });
        }
        if (!Schema::hasTable('ra_retail_credit_documents')) {
            Schema::create('ra_retail_credit_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
            $table->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();
            $table->foreignId('ra_sale_id')->constrained('ra_sales')->restrictOnDelete();
            $table->foreignId('ra_credit_note_id')->unique()->constrained('ra_credit_notes')->restrictOnDelete();
            $table->string('status', 24);
            $table->json('snapshot');
            $table->char('snapshot_sha256', 64);
                $table->dateTime('issued_at');
                $table->dateTime('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_retail_credit_documents');
        Schema::dropIfExists('ra_retail_sale_documents');
        Schema::table('ra_customers', function (Blueprint $table) {
            $table->dropColumn('address');
        });
    }
};
