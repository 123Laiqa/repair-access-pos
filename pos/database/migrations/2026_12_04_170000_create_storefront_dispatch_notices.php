<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_storefront_dispatch_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained('ra_sales');
            $t->string('tracking', 150);
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('request_id')->unique()->constrained('ra_storefront_requests');
            $t->string('recipient', 254);
            $t->string('subject');
            $t->text('body');
            $t->string('status', 20)->default('pending');
            $t->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('ra_storefront_dispatch_notices'); }
};
