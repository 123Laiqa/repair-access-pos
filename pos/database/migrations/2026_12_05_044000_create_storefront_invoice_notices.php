<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_storefront_invoice_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_shop_id')->constrained('ra_shops');
            $table->foreignId('request_id')->unique()->constrained('ra_storefront_requests');
            $table->foreignId('sale_id')->unique()->constrained('ra_sales');
            $table->char('document_sha256', 64);
            $table->string('recipient', 254);
            $table->string('subject');
            $table->text('body');
            $table->string('status', 20)->default('pending');
            $table->timestamps();
            $table->index(['ra_shop_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_storefront_invoice_notices');
    }
};
