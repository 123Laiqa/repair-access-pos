<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('ra_repair_notification_reads',function(Blueprint $table){
            $table->id();
            $table->unsignedBigInteger('ra_shop_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('ra_repair_event_id');
            $table->timestamp('read_at');
            $table->timestamps();
            $table->unique(['user_id','ra_repair_event_id'],'ra_rep_notif_user_event_unique');
            $table->index(['ra_shop_id','user_id'],'ra_rep_notif_shop_user');
        });
    }
    public function down(): void { Schema::dropIfExists('ra_repair_notification_reads'); }
};
