<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_repair_quote_email_dispatches', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id');
            $t->unsignedBigInteger('ra_repair_quote_version_id');
            $t->string('recipient_email', 255);
            $t->longText('snapshot_json');
            $t->char('snapshot_sha256', 64);
            $t->string('status', 30);
            $t->unsignedBigInteger('sent_by');
            $t->string('transport_message_id', 255)->nullable();
            $t->timestamp('sending_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_repair_id'], 'ra_quote_mail_repair_idx');
            $t->index(['ra_shop_id', 'ra_repair_quote_version_id', 'status'], 'ra_quote_mail_version_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_repair_quote_email_dispatches');
    }
};
