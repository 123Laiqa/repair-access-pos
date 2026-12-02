<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if(!Schema::hasTable('ra_counter_preferences')) Schema::create('ra_counter_preferences',function(Blueprint $table){
            $table->id();
            $table->foreignId('ra_shop_id')->unique()->constrained('ra_shops')->cascadeOnDelete();
            $table->foreignId('default_branch_id')->nullable()->constrained('ra_branches')->nullOnDelete();
            $table->boolean('show_imei')->default(true);
            $table->boolean('show_notes')->default(true);
            $table->boolean('show_technician')->default(true);
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('ra_counter_preferences'); }
};
