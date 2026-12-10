<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Storefront landing-page content per channel, public text for repair methods, public labels and
 * optional map points on the EXISTING coverage tariffs, and repair payment terms. Additive and reversible.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_website_home_content')) Schema::create('ra_website_home_content', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('channel', 12); // repair | buy | sell | accessories
            $t->json('slides')->nullable();
            $t->json('sections')->nullable();
            $t->json('section_order')->nullable();
            $t->unsignedInteger('revision')->default(0);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'channel']);
        });
        if (!Schema::hasTable('ra_repair_method_public')) Schema::create('ra_repair_method_public', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('method', 20); // in_store | postal | collection | on_site (ra_workflow_service_methods keys)
            $t->string('public_title', 80)->nullable();
            $t->string('public_description', 240)->nullable();
            $t->string('public_eta', 80)->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'method']);
        });
        foreach (['ra_postcode_tariffs', 'ra_town_tariffs'] as $table) {
            if (!Schema::hasTable($table)) continue;
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (!Schema::hasColumn($table, 'area_name')) $t->string('area_name', 80)->nullable();
                if ($table === 'ra_postcode_tariffs' && !Schema::hasColumn($table, 'town_name')) $t->string('town_name', 80)->nullable();
                if (!Schema::hasColumn($table, 'latitude')) $t->decimal('latitude', 9, 6)->nullable();
                if (!Schema::hasColumn($table, 'longitude')) $t->decimal('longitude', 9, 6)->nullable();
            });
        }
        if (!Schema::hasTable('ra_website_payment_terms')) Schema::create('ra_website_payment_terms', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('workflow', 12);
            $t->string('method', 20);
            $t->boolean('enabled')->default(false);
            $t->string('plan', 20)->default('pay_in_3');
            $t->unsignedTinyInteger('installments')->nullable();
            $t->string('public_title', 80)->nullable();
            $t->string('public_description', 240)->nullable();
            $t->string('eligibility_text', 300)->nullable();
            $t->unsignedInteger('min_pence')->default(0);
            $t->unsignedInteger('max_pence')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'workflow', 'method']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_website_payment_terms');
        foreach (['ra_postcode_tariffs', 'ra_town_tariffs'] as $table) {
            if (!Schema::hasTable($table)) continue;
            $cols = array_values(array_filter(['area_name', 'town_name', 'latitude', 'longitude'], fn ($c) => Schema::hasColumn($table, $c)));
            if ($cols) Schema::table($table, fn (Blueprint $t) => $t->dropColumn($cols));
        }
        Schema::dropIfExists('ra_repair_method_public');
        Schema::dropIfExists('ra_website_home_content');
    }
};
