<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_sell_key_reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ra_shop_id')->index();
            $table->unsignedBigInteger('actor_id');
            $table->char('token', 64)->unique();
            $table->char('digest', 64);
            $table->longText('backup');
            $table->timestamp('created_at');
            $table->timestamp('reverted_at')->nullable();
            $table->unsignedBigInteger('reverted_by')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('ra_sell_key_reviews')->exists()) {
            throw new RuntimeException('Preserve the owner review journal.');
        }
        Schema::dropIfExists('ra_sell_key_reviews');
    }
};
