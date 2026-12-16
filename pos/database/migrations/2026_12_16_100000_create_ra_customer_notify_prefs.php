<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_customer_notify_prefs')) return;
        Schema::create('ra_customer_notify_prefs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_customer_id');
            $t->boolean('repair_email')->default(true);
            $t->boolean('repair_sms')->default(true);
            $t->boolean('repair_whatsapp')->default(true);
            $t->string('source', 20)->default('staff'); // staff | customer
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'ra_customer_id'], 'ra_cust_notify_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_customer_notify_prefs');
    }
};
