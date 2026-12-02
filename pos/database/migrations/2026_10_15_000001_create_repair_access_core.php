<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_shops', function(Blueprint $t){$t->id();$t->string('name');$t->string('slug')->unique();$t->string('contact_email');$t->string('phone')->nullable();$t->string('status')->default('pending')->index();$t->text('review_note')->nullable();$t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('reviewed_at')->nullable();$t->timestamps();});
  Schema::table('users',function(Blueprint $t){$t->foreignId('ra_shop_id')->nullable()->after('id')->constrained('ra_shops')->nullOnDelete();$t->string('ra_role')->default('owner')->after('password')->index();$t->string('ra_status')->default('active')->index();});
  Schema::create('ra_branches',function(Blueprint $t){$t->id();$t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();$t->string('name');$t->string('address')->nullable();$t->string('city')->nullable();$t->string('postcode')->nullable();$t->string('phone')->nullable();$t->boolean('is_active')->default(true);$t->timestamps();});
  Schema::create('ra_audit_logs',function(Blueprint $t){$t->id();$t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();$t->foreignId('ra_shop_id')->nullable()->constrained('ra_shops')->nullOnDelete();$t->string('action');$t->json('details')->nullable();$t->timestamps();});
 }
 public function down(): void {Schema::dropIfExists('ra_audit_logs');Schema::dropIfExists('ra_branches');Schema::table('users',function(Blueprint $t){$t->dropForeign(['ra_shop_id']);$t->dropColumn(['ra_shop_id','ra_role','ra_status']);});Schema::dropIfExists('ra_shops');}
};