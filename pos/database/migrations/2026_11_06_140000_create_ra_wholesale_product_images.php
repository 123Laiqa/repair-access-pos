<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::create('ra_wholesale_product_images', function(Blueprint $t){
        $t->id();$t->unsignedBigInteger('product_id')->index();$t->unsignedBigInteger('supplier_shop_id')->index();
        $t->string('storage_name',100);$t->string('mime',30);$t->unsignedInteger('width');$t->unsignedInteger('height');
        $t->string('status',20)->default('pending')->index();$t->unsignedBigInteger('submitted_by');
        $t->unsignedBigInteger('reviewed_by')->nullable();$t->string('review_note',800)->nullable();$t->timestamp('reviewed_at')->nullable();$t->timestamps();
        $t->index(['product_id','status']);
    }); }
    public function down(): void {Schema::dropIfExists('ra_wholesale_product_images');}
};
