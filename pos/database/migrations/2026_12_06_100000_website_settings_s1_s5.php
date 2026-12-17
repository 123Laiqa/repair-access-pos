<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S1–S5: site identity, branch profiles/main branch/hours, payment method switches, per-workflow services,
 * named charges, distance bands and postcode tariffs. Additive and reversible; existing data is preserved.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->addColumn('ra_shops', 'main_branch_id', fn (Blueprint $t) => $t->unsignedBigInteger('main_branch_id')->nullable());
        $this->addColumn('ra_shops', 'logo_path', fn (Blueprint $t) => $t->string('logo_path', 255)->nullable());
        $this->addColumn('ra_shops', 'favicon_path', fn (Blueprint $t) => $t->string('favicon_path', 255)->nullable());
        $this->addColumn('ra_shops', 'website_url', fn (Blueprint $t) => $t->string('website_url', 255)->nullable());
        $this->addColumn('ra_shops', 'whatsapp_url', fn (Blueprint $t) => $t->string('whatsapp_url', 255)->nullable());
        $this->addColumn('ra_shops', 'repair_time_minutes', fn (Blueprint $t) => $t->unsignedInteger('repair_time_minutes')->nullable());
        $this->addColumn('ra_shops', 'warranty_text', fn (Blueprint $t) => $t->string('warranty_text', 255)->nullable());
        $this->addColumn('ra_shops', 'review_banner_enabled', fn (Blueprint $t) => $t->boolean('review_banner_enabled')->default(false));
        $this->addColumn('ra_shops', 'review_rating', fn (Blueprint $t) => $t->decimal('review_rating', 2, 1)->nullable());
        $this->addColumn('ra_shops', 'review_count', fn (Blueprint $t) => $t->unsignedInteger('review_count')->nullable());
        $this->addColumn('ra_shops', 'review_url', fn (Blueprint $t) => $t->string('review_url', 255)->nullable());
        $this->addColumn('ra_shops', 'distance_fee_mode', fn (Blueprint $t) => $t->string('distance_fee_mode', 10)->default('replace'));

        $this->addColumn('ra_branches', 'address_line2', fn (Blueprint $t) => $t->string('address_line2', 255)->nullable());
        $this->addColumn('ra_branches', 'mobile', fn (Blueprint $t) => $t->string('mobile', 40)->nullable());
        $this->addColumn('ra_branches', 'landline', fn (Blueprint $t) => $t->string('landline', 40)->nullable());
        $this->addColumn('ra_branches', 'latitude', fn (Blueprint $t) => $t->decimal('latitude', 9, 6)->nullable());
        $this->addColumn('ra_branches', 'longitude', fn (Blueprint $t) => $t->decimal('longitude', 9, 6)->nullable());
        $this->addColumn('ra_branches', 'about_html', fn (Blueprint $t) => $t->text('about_html')->nullable());
        $this->addColumn('ra_branches', 'map_embed_src', fn (Blueprint $t) => $t->string('map_embed_src', 500)->nullable());
        $this->addColumn('ra_branches', 'map_profile_url', fn (Blueprint $t) => $t->string('map_profile_url', 255)->nullable());
        $this->addColumn('ra_branches', 'image_path', fn (Blueprint $t) => $t->string('image_path', 255)->nullable());
        $this->addColumn('ra_branches', 'hours_structured', fn (Blueprint $t) => $t->boolean('hours_structured')->default(false));
        $this->addColumn('ra_branches', 'slot_minutes', fn (Blueprint $t) => $t->unsignedSmallInteger('slot_minutes')->default(30));
        $this->addColumn('ra_branches', 'slot_capacity', fn (Blueprint $t) => $t->unsignedSmallInteger('slot_capacity')->default(1));

        if (!Schema::hasTable('ra_branch_hours')) Schema::create('ra_branch_hours', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedTinyInteger('weekday'); // 1 = Monday … 7 = Sunday (ISO)
            $t->boolean('closed')->default(false);
            $t->string('opens', 5)->nullable();  // HH:MM
            $t->string('closes', 5)->nullable();
            $t->timestamps();
            $t->unique(['ra_branch_id', 'weekday']);
        });

        if (!Schema::hasTable('ra_shop_social_links')) Schema::create('ra_shop_social_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('channel', 20); // facebook, instagram, linkedin, twitter, tiktok, snapchat, google_map
            $t->string('url', 255)->nullable();
            $t->boolean('visible')->default(true);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'channel']);
        });

        if (!Schema::hasTable('ra_booking_recipients')) Schema::create('ra_booking_recipients', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id')->nullable(); // null = shop-wide; set = branch override
            $t->string('email', 190);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'ra_branch_id', 'email']);
        });

        if (!Schema::hasTable('ra_payment_method_settings')) Schema::create('ra_payment_method_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('mode', 10)->default('test'); // test | live
            $t->string('method', 20);                // card, google_pay, apple_pay, paypal, klarna, pay_at_store
            $t->boolean('enabled')->default(false);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'mode', 'method']);
        });

        if (!Schema::hasTable('ra_workflow_payment_methods')) Schema::create('ra_workflow_payment_methods', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('workflow', 12); // buy, sell, repair
            $t->string('method', 20);
            $t->boolean('allowed')->default(false);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'workflow', 'method']);
        });

        $this->addColumn('ra_stripe_settings', 'klarna_secret_key_encrypted', fn (Blueprint $t) => $t->text('klarna_secret_key_encrypted')->nullable());

        if (!Schema::hasTable('ra_workflow_service_methods')) Schema::create('ra_workflow_service_methods', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('workflow', 12); // sell, buy, repair, accessories, gift
            $t->string('method', 20);   // in_store, postal, collection, on_site
            $t->boolean('enabled')->default(false);
            $t->boolean('charge_enabled')->default(true);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'workflow', 'method']);
        });

        if (!Schema::hasTable('ra_service_charges')) Schema::create('ra_service_charges', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('charge_key', 40); // postal_repair, collection_repair, in_store_repair, sell_by_post, sell_collection, buy_by_post, accessory_postage
            $t->string('label', 120);
            $t->unsignedInteger('price_pence')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'charge_key']);
        });

        if (!Schema::hasTable('ra_distance_bands')) Schema::create('ra_distance_bands', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('booking_type', 24); // collect_my_device | fix_at_my_address
            $t->decimal('min_miles', 7, 2);  // inclusive
            $t->decimal('max_miles', 7, 2);  // exclusive, except the last band which is inclusive
            $t->unsignedInteger('price_pence');
            $t->timestamps();
            $t->index(['ra_shop_id', 'booking_type']);
        });

        if (!Schema::hasTable('ra_postcode_tariffs')) Schema::create('ra_postcode_tariffs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('booking_type', 24);
            $t->string('postcode_prefix', 8); // area (BB), district (BB11) or sector (BB11 1)
            $t->unsignedInteger('price_pence');
            $t->timestamps();
            // Explicit name: the generated one is 66 characters, over the MySQL/MariaDB limit of 64 (16 Dec 2026).
            $t->unique(['ra_shop_id', 'booking_type', 'postcode_prefix'], 'ra_postcode_tariffs_shop_type_prefix_unique');
        });

        $this->addColumn('ra_public_repair_requests', 'appointment_at', fn (Blueprint $t) => $t->timestamp('appointment_at')->nullable());
        $this->addColumn('ra_public_repair_requests', 'service_method', fn (Blueprint $t) => $t->string('service_method', 24)->nullable());
        $this->addColumn('ra_public_repair_requests', 'payment_method', fn (Blueprint $t) => $t->string('payment_method', 20)->nullable());
        $this->addColumn('ra_public_repair_requests', 'payment_state', fn (Blueprint $t) => $t->string('payment_state', 12)->nullable());
        $this->addColumn('ra_public_repair_requests', 'fee_pence', fn (Blueprint $t) => $t->unsignedInteger('fee_pence')->nullable());
        $this->addColumn('ra_public_repair_requests', 'fee_snapshot', fn (Blueprint $t) => $t->json('fee_snapshot')->nullable());

        // Existing shops: the oldest active branch becomes main (or the most common domain default branch).
        foreach (DB::table('ra_shops')->pluck('id') as $shopId) {
            $domainMain = DB::table('ra_storefront_domains')->where('ra_shop_id', $shopId)->whereNotNull('default_branch_id')
                ->select('default_branch_id', DB::raw('count(*) as n'))->groupBy('default_branch_id')->orderByDesc('n')->value('default_branch_id');
            $valid = $domainMain && DB::table('ra_branches')->where('id', $domainMain)->where('ra_shop_id', $shopId)->where('is_active', 1)->whereNull('deleted_at')->exists();
            $main = $valid ? $domainMain : DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('is_active', 1)->whereNull('deleted_at')->orderBy('id')->value('id');
            if ($main) DB::table('ra_shops')->where('id', $shopId)->update(['main_branch_id' => $main]);
        }
        // Existing card-enabled Stripe shops keep card payments on; everything else starts off.
        foreach (DB::table('ra_stripe_settings')->where('enabled', 1)->get(['ra_shop_id', 'mode']) as $s) {
            DB::table('ra_payment_method_settings')->insertOrIgnore(['ra_shop_id' => $s->ra_shop_id, 'mode' => $s->mode, 'method' => 'card', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Guarded add so a partially applied run (MySQL DDL is not transactional) can be re-run safely. */
    private function addColumn(string $table, string $column, \Closure $define): void
    {
        if (!Schema::hasColumn($table, $column)) Schema::table($table, $define);
    }

    public function down(): void
    {
        Schema::table('ra_public_repair_requests', fn (Blueprint $t) => $t->dropColumn(['appointment_at', 'service_method', 'payment_method', 'payment_state', 'fee_pence', 'fee_snapshot']));
        foreach (['ra_postcode_tariffs', 'ra_distance_bands', 'ra_service_charges', 'ra_workflow_service_methods', 'ra_workflow_payment_methods', 'ra_payment_method_settings', 'ra_booking_recipients', 'ra_shop_social_links', 'ra_branch_hours'] as $t) Schema::dropIfExists($t);
        Schema::table('ra_stripe_settings', fn (Blueprint $t) => $t->dropColumn('klarna_secret_key_encrypted'));
        Schema::table('ra_branches', fn (Blueprint $t) => $t->dropColumn(['address_line2', 'mobile', 'landline', 'latitude', 'longitude', 'about_html', 'map_embed_src', 'map_profile_url', 'image_path', 'hours_structured', 'slot_minutes', 'slot_capacity']));
        Schema::table('ra_shops', fn (Blueprint $t) => $t->dropColumn(['main_branch_id', 'logo_path', 'favicon_path', 'website_url', 'whatsapp_url', 'repair_time_minutes', 'warranty_text', 'review_banner_enabled', 'review_rating', 'review_count', 'review_url', 'distance_fee_mode']));
    }
};
