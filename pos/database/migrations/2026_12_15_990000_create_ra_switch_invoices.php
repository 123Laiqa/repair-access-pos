<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Past invoices and sales brought over from another POS. History only: they never touch ra_sales, the till or VAT reports. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_switch_invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->foreignId('ra_customer_id')->nullable()->constrained('ra_customers')->nullOnDelete();
            $t->string('source_system', 20);
            $t->string('source_id', 120);
            $t->timestamp('issued_at')->nullable();
            $t->bigInteger('total_pence');
            $t->bigInteger('paid_pence')->nullable();
            $t->string('status', 60)->nullable();
            $t->longText('items')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('ra_switch_import_id')->nullable()->constrained('ra_switch_imports')->nullOnDelete();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'source_system', 'source_id'], 'ra_switch_invoices_source_unique');
            $t->index(['ra_shop_id', 'ra_customer_id']);
            $t->index(['ra_shop_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_switch_invoices');
    }
};
