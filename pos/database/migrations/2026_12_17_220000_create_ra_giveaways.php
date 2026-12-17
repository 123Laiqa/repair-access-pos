<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Giveaways: the giveaway, private entries, the random draw's audit and its winners. Additive only. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_giveaways')) {
            Schema::create('ra_giveaways', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
                $t->string('public_token', 40)->unique();
                $t->string('title', 120);
                $t->text('prizes');
                $t->unsignedSmallInteger('local_winners')->default(0);
                $t->unsignedSmallInteger('uk_winners')->default(0);
                $t->string('local_areas', 255)->nullable(); // postcode areas or districts, space separated
                $t->string('eligibility', 600)->nullable();
                $t->unsignedTinyInteger('min_age')->nullable();
                $t->string('pickup_rule', 400)->nullable();
                $t->timestamp('starts_at');
                $t->timestamp('ends_at');
                $t->string('status', 12)->default('draft'); // draft, open, closed, drawn
                $t->text('terms_snapshot')->nullable(); // the terms entrants saw, fixed when it opened
                $t->timestamp('opened_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['ra_shop_id', 'status']);
            });
        }
        if (!Schema::hasTable('ra_giveaway_entries')) {
            Schema::create('ra_giveaway_entries', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_giveaway_id')->constrained('ra_giveaways')->cascadeOnDelete();
                $t->string('name', 80);
                $t->string('email', 190);
                $t->string('postcode', 10);
                $t->string('outward_code', 5);
                $t->boolean('filming_ok')->default(false);
                $t->timestamps();
                $t->unique(['ra_giveaway_id', 'email'], 'ra_giveaway_entry_once');
            });
        }
        if (!Schema::hasTable('ra_giveaway_draws')) {
            Schema::create('ra_giveaway_draws', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_giveaway_id')->unique()->constrained('ra_giveaways')->cascadeOnDelete();
                $t->unsignedBigInteger('drawn_by');
                $t->unsignedInteger('entries_total');
                $t->unsignedInteger('local_pool');
                $t->unsignedInteger('uk_pool');
                $t->string('method', 120);
                $t->string('entries_hash', 64); // sha256 of the sorted entry ids in the draw
                $t->unsignedSmallInteger('unfilled')->default(0);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_giveaway_winners')) {
            Schema::create('ra_giveaway_winners', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_giveaway_id')->constrained('ra_giveaways')->cascadeOnDelete();
                $t->unsignedBigInteger('ra_giveaway_entry_id');
                $t->string('pool', 8); // local or uk
                $t->unsignedSmallInteger('position');
                $t->timestamps();
                $t->unique(['ra_giveaway_id', 'ra_giveaway_entry_id'], 'ra_giveaway_win_once');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_giveaway_winners');
        Schema::dropIfExists('ra_giveaway_draws');
        Schema::dropIfExists('ra_giveaway_entries');
        Schema::dropIfExists('ra_giveaways');
    }
};
