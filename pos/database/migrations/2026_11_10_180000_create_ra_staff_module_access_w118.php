<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if (Schema::hasTable('ra_staff_module_access')) return;
        Schema::create('ra_staff_module_access', function(Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ra_shop_id');
            $table->unsignedBigInteger('user_id');
            $table->string('module_key',48);
            $table->boolean('enabled')->default(false);
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
            $table->unique(['user_id','module_key'],'ra_w118_user_module_unique');
            $table->index(['ra_shop_id','module_key','enabled'],'ra_w118_scope');
            $table->foreign('ra_shop_id','ra_w118_shop_fk')->references('id')->on('ra_shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('user_id','ra_w118_user_fk')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('updated_by','ra_w118_actor_fk')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }
    public function down(): void { /* No destructive automatic rollback for real permission records. */ }
};
