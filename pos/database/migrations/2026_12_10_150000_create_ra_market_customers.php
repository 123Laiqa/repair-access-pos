<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Q-CAP-3: one customer sign-in across marketplace shops. The marketplace keeps only the verified email.
// Each shop's own customer record (ra_storefront_accounts) is created the first time the customer orders
// from that shop, so a shop never learns about the customer's activity elsewhere. Additive; rollback drops it.
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_market_customers')) Schema::create('ra_market_customers', function (Blueprint $t) {
            $t->id();
            $t->string('email', 200)->unique();
            $t->dateTime('verified_at');
            $t->dateTime('last_signed_in_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_market_customers');
    }
};
