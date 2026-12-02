<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if (!Schema::hasTable('ra_api_clients')) {
   Schema::create('ra_api_clients', function(Blueprint $t) {
    $t->id();
    $t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
    $t->foreignId('ra_branch_id')->nullable()->constrained('ra_branches')->restrictOnDelete();
    $t->string('name',120);
    $t->char('token_hash',64)->unique();
    $t->string('scope',64)->default('branches:read');
    $t->timestamp('revoked_at')->nullable();
    $t->timestamp('last_used_at')->nullable();
    $t->timestamps();
    $t->index(['ra_shop_id','revoked_at'],'ra_api_clients_shop_revoked_idx');
   });
  }
 }
 public function down(): void { /* Deliberately irreversible: preserve API key audit evidence. */ }
};
