<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('ra_accessory_junk', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('product_id');
            $t->boolean('was_active'); $t->unsignedBigInteger('junked_by');
            $t->timestamp('junked_at'); $t->timestamps();
            $t->unique(['ra_shop_id','product_id'],'ra_accessory_junk_shop_product_unique');
            $t->index('product_id');
        });
    }
    public function down(): void { Schema::dropIfExists('ra_accessory_junk'); }
};
