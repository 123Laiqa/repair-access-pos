<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_support_reply_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_shop_id')->constrained('ra_shops');
            $table->foreignId('message_id')->unique()->constrained('ra_customer_support_messages');
            $table->unsignedBigInteger('ticket_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('recipient', 254);
            $table->string('subject');
            $table->text('body');
            $table->string('status', 20)->default('pending');
            $table->timestamps();
            $table->index(['ra_shop_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_support_reply_notices');
    }
};
