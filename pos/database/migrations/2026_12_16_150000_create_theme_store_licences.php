<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Theme Store (approved brief 16 Dec 2026): website licences, theme prices, paid checkout with design holds,
// idempotent payment events, subdomain install and main-domain go-live. Additive.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_theme_claims') && !Schema::hasColumn('ra_theme_claims', 'status')) {
            Schema::table('ra_theme_claims', function (Blueprint $t) {
                $t->string('status', 8)->default('sold');            // held (during checkout) | sold
                $t->unsignedBigInteger('ra_theme_order_id')->nullable();
                $t->timestamp('hold_expires_at')->nullable();
            });
            // A shop may hold a new design while it still owns its current one (switching), so the shop column is no longer unique.
            Schema::table('ra_theme_claims', function (Blueprint $t) {
                $t->dropUnique(['ra_shop_id']);
                $t->index('ra_shop_id');
            });
        }
        if (!Schema::hasTable('ra_theme_prices')) Schema::create('ra_theme_prices', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60)->unique();
            $t->unsignedInteger('price_pence')->default(0);       // 0 = standard (free) design
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_website_licences')) Schema::create('ra_website_licences', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();      // exactly one licence per shop
            $t->string('source', 10);                            // payment | grant
            $t->unsignedBigInteger('ra_theme_order_id')->nullable();
            $t->unsignedInteger('amount_pence')->default(0);
            $t->unsignedBigInteger('granted_by')->nullable();
            $t->string('note', 300)->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_theme_orders')) Schema::create('ra_theme_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('theme_slug', 60);
            $t->string('version', 20);
            $t->unsignedInteger('licence_pence')->default(0);
            $t->unsignedInteger('theme_pence')->default(0);
            $t->unsignedInteger('total_pence')->default(0);
            $t->string('kind', 10);                               // first | switch
            // pending | paid | failed | expired | needs_refund
            $t->string('status', 14)->default('pending');
            $t->string('provider', 20)->nullable();
            $t->string('provider_ref', 120)->nullable()->unique();
            $t->timestamp('hold_expires_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->index(['ra_shop_id', 'status'], 'ra_theme_orders_shop_idx');
        });
        if (!Schema::hasTable('ra_theme_payment_events')) Schema::create('ra_theme_payment_events', function (Blueprint $t) {
            $t->id();
            $t->string('provider_event_id', 120)->unique();       // a repeated event is ignored
            $t->unsignedBigInteger('ra_theme_order_id')->nullable();
            $t->string('type', 20);
            $t->string('outcome', 30);
            $t->timestamps();
        });
        if (Schema::hasTable('ra_theme_sites') && !Schema::hasColumn('ra_theme_sites', 'installed_at')) {
            Schema::table('ra_theme_sites', function (Blueprint $t) {
                $t->unsignedBigInteger('frontend_site_id')->nullable();
                $t->timestamp('installed_at')->nullable();
                $t->string('verify_token', 64)->nullable();
                $t->string('live_domain', 253)->nullable();
                $t->timestamp('live_at')->nullable();
                $t->string('previous_theme', 90)->nullable();        // "slug@version", or "standard"
                $t->json('last_checks')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_theme_sites', 'installed_at')) Schema::table('ra_theme_sites', fn (Blueprint $t) => $t->dropColumn(
            ['frontend_site_id', 'installed_at', 'verify_token', 'live_domain', 'live_at', 'previous_theme', 'last_checks']));
        foreach (['ra_theme_payment_events', 'ra_theme_orders', 'ra_website_licences', 'ra_theme_prices'] as $t) Schema::dropIfExists($t);
        if (Schema::hasColumn('ra_theme_claims', 'status')) {
            // Held (unpaid) designs are released; the original one-design-per-shop rule comes back.
            \Illuminate\Support\Facades\DB::table('ra_theme_claims')->where('status', 'held')->delete();
            Schema::table('ra_theme_claims', function (Blueprint $t) {
                $t->dropIndex(['ra_shop_id']);
                $t->dropColumn(['status', 'ra_theme_order_id', 'hold_expires_at']);
            });
            Schema::table('ra_theme_claims', fn (Blueprint $t) => $t->unique('ra_shop_id'));
        }
    }
};
