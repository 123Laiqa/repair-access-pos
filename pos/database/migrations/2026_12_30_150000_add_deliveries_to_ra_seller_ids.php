<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The same private seller record can belong to a trade-in of phones, and can hold the back of the ID. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_seller_ids', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_catalog_buy_intake_id')->nullable()->change();
        });
        if (!Schema::hasColumn('ra_seller_ids', 'ra_phone_batch_id')) Schema::table('ra_seller_ids', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_phone_batch_id')->nullable()->unique('ra_seller_ids_batch_unique');
            $t->string('back_file', 60)->nullable();
            $t->dateTime('back_at')->nullable();
        });
    }

    public function down(): void
    {
        // Without these rows nothing would know which pictures to delete, so the pictures have to go first.
        if (\Illuminate\Support\Facades\DB::table('ra_seller_ids')->whereNotNull('ra_phone_batch_id')->exists()) throw new RuntimeException('Delete the seller records of trade-ins before removing this.');
        Schema::table('ra_seller_ids', function (Blueprint $t) {
            $t->dropUnique('ra_seller_ids_batch_unique');
            $t->dropColumn(['ra_phone_batch_id', 'back_file', 'back_at']);
        });
    }
};
