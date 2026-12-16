<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Theme Store follow-up (owner, 16 Dec): Standard and Premium sections, Stripe payment reference for refunds, gallery
// publishing roles (Soft Access developer publishes; CRM agent drafts and checks only) and publication history. Additive.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_theme_prices') && !Schema::hasColumn('ra_theme_prices', 'tier')) {
            Schema::table('ra_theme_prices', fn (Blueprint $t) => $t->string('tier', 10)->nullable());   // standard | premium; null = manifest default
        }
        if (Schema::hasTable('ra_theme_orders') && !Schema::hasColumn('ra_theme_orders', 'payment_ref')) {
            Schema::table('ra_theme_orders', function (Blueprint $t) {
                $t->string('payment_ref', 120)->nullable();       // Stripe payment intent, for a refund
                $t->string('checkout_url', 600)->nullable();      // reopened on a repeat click
                $t->string('refund_ref', 120)->nullable();
                $t->timestamp('refunded_at')->nullable();
            });
        }
        if (!Schema::hasTable('ra_theme_gallery_roles')) Schema::create('ra_theme_gallery_roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->unique();
            $t->string('role', 10);                               // publisher | drafter
            $t->unsignedBigInteger('granted_by');
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_theme_publications')) Schema::create('ra_theme_publications', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60);
            $t->string('version', 20)->nullable();
            $t->string('action', 20);                             // published | unpublished | updated | draft_saved | checked
            $t->unsignedBigInteger('actor_id');
            $t->string('actor_role', 20);
            $t->json('details')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['slug', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_theme_publications');
        Schema::dropIfExists('ra_theme_gallery_roles');
        if (Schema::hasColumn('ra_theme_orders', 'payment_ref')) Schema::table('ra_theme_orders', fn (Blueprint $t) => $t->dropColumn(['payment_ref', 'checkout_url', 'refund_ref', 'refunded_at']));
        if (Schema::hasColumn('ra_theme_prices', 'tier')) Schema::table('ra_theme_prices', fn (Blueprint $t) => $t->dropColumn('tier'));
    }
};
