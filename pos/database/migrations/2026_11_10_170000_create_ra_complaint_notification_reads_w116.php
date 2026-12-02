<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_complaint_notification_reads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ra_customer_complaint_event_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('read_at');
            $table->unique(['ra_customer_complaint_event_id','user_id'],'ra_w116_event_user_unique');
            $table->index(['user_id','read_at'],'ra_w116_user_read');
            $table->foreign('ra_customer_complaint_event_id','ra_w116_event_fk')
                ->references('id')->on('ra_customer_complaint_events')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('user_id','ra_w116_user_fk')
                ->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }
    public function down(): void
    {
        // Production audit preservation: never remove read receipts via automatic rollback.
        throw new RuntimeException('W116 notification read audit is append-only; manual reviewed recovery required.');
    }
};
