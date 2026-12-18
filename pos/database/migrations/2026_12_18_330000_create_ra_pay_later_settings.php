<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Klarna and Clearpay on repair payment links (RA_KLARNA, RA_CLEARPAY): each shop's own merchant account.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_pay_later_settings')) Schema::create('ra_pay_later_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('provider', 12);
            $t->string('account_id', 120);
            $t->text('secret_encrypted');
            $t->boolean('sandbox')->default(true);
            $t->boolean('enabled')->default(false);
            $t->timestamp('checked_at')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_pay_later_settings');
    }
};
