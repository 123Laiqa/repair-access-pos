<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 1210 / 1249: Super Admin price drafts and their applications to one shop's prices. Additive.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_price_drafts', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('label', 120)->nullable();
            $t->string('source', 20);
            $t->longText('rows');
            $t->unsignedInteger('row_count');
            $t->unsignedInteger('stock_rows_ignored')->default(0);
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps();
        });
        Schema::create('ra_price_draft_applications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('draft_id')->constrained('ra_price_drafts');
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('applied_by')->constrained('users');
            $t->char('fingerprint', 64);
            $t->longText('changes');
            $t->unsignedInteger('changed_count');
            $t->timestamps();
            $t->unique(['draft_id', 'ra_shop_id'], 'ra_price_draft_once_per_shop');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_price_draft_applications');
        Schema::dropIfExists('ra_price_drafts');
    }
};
