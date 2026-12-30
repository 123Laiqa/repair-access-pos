<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Screenshots a shop sends Eva of a bank payment, and the name of the person in the CRM who answered it. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_bank_transfer_pictures')) Schema::create('ra_bank_transfer_pictures', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('payment_id')->index('ra_bank_picture_payment');
            $t->string('file', 60); // encrypted, in private storage
            $t->unsignedBigInteger('added_by')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        if (!Schema::hasColumn('ra_bank_transfer_events', 'actor_name')) Schema::table('ra_bank_transfer_events', fn (Blueprint $t) => $t->string('actor_name', 120)->nullable());
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_bank_transfer_pictures');
        if (Schema::hasColumn('ra_bank_transfer_events', 'actor_name')) Schema::table('ra_bank_transfer_events', fn (Blueprint $t) => $t->dropColumn('actor_name'));
    }
};
