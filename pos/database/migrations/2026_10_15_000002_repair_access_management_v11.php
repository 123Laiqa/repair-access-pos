<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_branches', function (Blueprint $table) {
            $table->string('email')->nullable();
            $table->text('opening_hours')->nullable();
            $table->softDeletes();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::create('ra_branch_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $table->foreignId('ra_branch_id')->constrained('ra_branches')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unique(['ra_branch_id', 'user_id']);
            $table->index(['ra_shop_id', 'user_id']);
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('ra_branch_user');
        Schema::table('users', fn(Blueprint $table) => $table->dropSoftDeletes());
        Schema::table('ra_branches', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['email', 'opening_hours']);
        });
    }
};
