<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_seller_ids')) Schema::create('ra_seller_ids', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_catalog_buy_intake_id')->unique();
            // What the seller was told, word for word, and how: "told" (staff ticked it) or "signed".
            $t->text('notice_text')->nullable();
            $t->string('notice_how', 8)->nullable();
            $t->dateTime('notice_at')->nullable();
            // Encrypted files in private storage. The names say nothing about the person.
            $t->string('signature_file', 60)->nullable();
            $t->string('id_file', 60)->nullable();
            $t->string('person_file', 60)->nullable();
            $t->dateTime('id_at')->nullable();
            $t->dateTime('person_at')->nullable();
            $t->unsignedBigInteger('added_by')->nullable();
            $t->dateTime('keep_until')->nullable();
            // The phone link from the square code. It can add pictures and never shows one.
            $t->string('link_hash', 64)->nullable()->unique();
            $t->dateTime('link_until')->nullable();
            $t->dateTime('link_seen_at')->nullable();
            $t->unsignedBigInteger('link_by')->nullable();
            $t->dateTime('deleted_at')->nullable();
            $t->string('deleted_why', 120)->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'keep_until'], 'ra_seller_ids_keep_idx');
        });
        if (!Schema::hasTable('ra_seller_id_settings')) Schema::create('ra_seller_id_settings', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->unsignedSmallInteger('months');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        // Without these rows nothing would know which pictures to delete, so the pictures have to go first.
        if (Schema::hasTable('ra_seller_ids') && \Illuminate\Support\Facades\DB::table('ra_seller_ids')->where(fn ($q) => $q->whereNotNull('id_file')->orWhereNotNull('person_file')->orWhereNotNull('signature_file'))->exists())
            throw new RuntimeException('Delete the stored seller pictures before removing this table.');
        Schema::dropIfExists('ra_seller_ids');
        Schema::dropIfExists('ra_seller_id_settings');
    }
};
