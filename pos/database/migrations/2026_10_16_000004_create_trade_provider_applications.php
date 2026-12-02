<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_trade_provider_applications', function(Blueprint $t) {
   $t->id(); $t->foreignId('ra_shop_id')->nullable()->constrained('ra_shops')->nullOnDelete();
   $t->string('application_type',20); // existing_shop | independent_workshop
   $t->string('business_name',160); $t->string('contact_name',120);$t->string('contact_email',190);
   $t->string('contact_phone',40);$t->string('workshop_address',255);$t->string('city',100);$t->string('postcode',15);
   $t->text('specialisms');$t->text('verification_details')->nullable();$t->text('warranty_policy')->nullable();
   $t->string('status',24)->default('pending')->index();
   $t->text('review_note')->nullable();$t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('reviewed_at')->nullable();
   $t->timestamps();$t->index(['ra_shop_id','status']);$t->index(['contact_email','status']);
  });
  Schema::create('ra_trade_provider_profiles',function(Blueprint $t){
   $t->id();$t->foreignId('application_id')->unique()->constrained('ra_trade_provider_applications')->cascadeOnDelete();
   $t->foreignId('ra_shop_id')->nullable()->constrained('ra_shops')->nullOnDelete();
   $t->boolean('is_listed')->default(true);$t->timestamps();
  });
 }
 public function down(): void {Schema::dropIfExists('ra_trade_provider_profiles');Schema::dropIfExists('ra_trade_provider_applications');}
};
