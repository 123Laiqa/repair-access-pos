<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_shop_quote_offers')) {
            Schema::create('ra_shop_quote_offers', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
                $t->foreignId('device_id')->constrained('ra_catalog_devices')->restrictOnDelete();
                $t->string('service', 160);
                $t->string('service_key', 160);
                $t->boolean('published')->default(false);
                $t->string('origin',16)->default('import');
                $t->boolean('web_quote_override')->default(false);
                $t->timestamps();
                $t->unique(['ra_shop_id', 'device_id', 'service_key'], 'sqo_shop_device_service');
            });
        }
        if (!Schema::hasTable('ra_shop_quote_requests')) {
            Schema::create('ra_shop_quote_requests', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
                $t->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();
                $t->foreignId('offer_id')->constrained('ra_shop_quote_offers')->restrictOnDelete();
                $t->uuid('request_key');
                $t->string('customer_name', 120);
                $t->string('customer_email', 254);
                $t->string('model', 150);
                $t->string('brand', 100);
                $t->string('service', 160);
                $t->text('message')->nullable();
                $t->timestamps();
                $t->unique(['ra_shop_id', 'request_key'], 'sqr_shop_request');
            });
        }
        if (!Schema::hasTable('ra_repair_web_hidden_models')) {
            Schema::create('ra_repair_web_hidden_models', function (Blueprint $t) {
                $t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
                $t->foreignId('device_id')->constrained('ra_catalog_devices')->cascadeOnDelete();
                $t->primary(['ra_shop_id', 'device_id'], 'rwhm_shop_device');
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain customer quotation history during application rollback.');
    }
};
