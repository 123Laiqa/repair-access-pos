<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_platform_products')) {
            Schema::create('ra_platform_products', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40)->unique();
                $table->string('name', 120);
                $table->string('audience', 10);
                $table->text('description')->nullable();
                $table->unsignedBigInteger('setup_fee_pence')->default(0);
                $table->unsignedBigInteger('annual_fee_pence')->default(0);
                $table->boolean('active')->default(false);
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
            });
            $now = now();
            DB::table('ra_platform_products')->insert([
                ['code' => 'retail_website', 'name' => 'Retail website', 'audience' => 'retail', 'description' => 'Your own shop website: buy, sell, repair bookings and accessories, with your domain.', 'sort' => 1],
                ['code' => 'retail_app', 'name' => 'Retail customer app', 'audience' => 'retail', 'description' => 'Your customers order, book repairs and run "diagnose my phone" checks from the app.', 'sort' => 2],
                ['code' => 'trade_website', 'name' => 'Trade website', 'audience' => 'trade', 'description' => 'Sell to other shops and trade customers with trade prices.', 'sort' => 3],
                ['code' => 'trade_parts_app', 'name' => 'Trade parts app', 'audience' => 'trade', 'description' => 'App for trade providers to sell parts and accessories to shops.', 'sort' => 4],
                ['code' => 'trade_phones_app', 'name' => 'Trade phones app', 'audience' => 'trade', 'description' => 'App for traders selling phones to shops.', 'sort' => 5],
            ]);
            DB::table('ra_platform_products')->update(['created_at' => $now, 'updated_at' => $now]);
        }
        if (!Schema::hasTable('ra_platform_subscriptions')) {
            Schema::create('ra_platform_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ra_shop_id');
                $table->unsignedBigInteger('ra_platform_product_id');
                $table->string('status', 20)->default('pending');
                $table->unsignedBigInteger('setup_fee_pence');
                $table->unsignedBigInteger('annual_fee_pence');
                $table->string('stripe_session_id', 255)->nullable()->unique();
                $table->string('stripe_subscription_id', 255)->nullable()->unique();
                $table->string('stripe_customer_id', 255)->nullable();
                $table->timestamp('current_period_end')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->index(['ra_shop_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_platform_subscriptions');
        Schema::dropIfExists('ra_platform_products');
    }
};
