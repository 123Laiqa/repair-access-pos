<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_customer_support_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('storefront_account_id');
            $t->string('request_key', 36);
            $t->string('subject', 180);
            $t->string('priority', 12)->default('normal');
            $t->string('status', 20)->default('open');
            $t->string('related_reference', 40)->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'storefront_account_id', 'request_key'], 'ra_customer_support_idempotency_unique');
            $t->index(['ra_shop_id', 'ra_branch_id', 'status', 'id'], 'ra_customer_support_shop_branch_idx');
            $t->index(['storefront_account_id', 'id'], 'ra_customer_support_account_idx');
        });
        Schema::create('ra_customer_support_messages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_customer_support_ticket_id');
            $t->string('author_type', 12);
            $t->unsignedBigInteger('author_id');
            $t->string('request_key', 36);
            $t->text('body');
            $t->timestamps();
            $t->unique(['ra_customer_support_ticket_id', 'author_type', 'author_id', 'request_key'], 'ra_customer_support_message_idempotency');
            $t->index(['ra_customer_support_ticket_id', 'id'], 'ra_customer_support_messages_order_idx');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('ra_customer_support_messages');
        Schema::dropIfExists('ra_customer_support_tickets');
    }
};
