<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The last screens phone traders were missing: a mobile and a full address on an account, accessories on a delivery and in a trade-in,
 * a drawer count without a till, when each break was, and a seller's ID taken before the trade-in is saved. Additive.
 */
return new class extends Migration
{
    private const ADDRESS = ['mobile' => 60, 'address_1' => 500, 'address_2' => 160, 'city' => 80, 'postcode' => 16, 'country' => 60];

    public function up(): void
    {
        foreach (self::ADDRESS as $c => $n) if (!Schema::hasColumn('ra_trade_accounts', $c)) Schema::table('ra_trade_accounts', fn (Blueprint $t) => $t->string($c, $n)->nullable());
        if (!Schema::hasColumn('ra_phone_batches', 'other_count')) Schema::table('ra_phone_batches', fn (Blueprint $t) => $t->unsignedInteger('other_count')->nullable()); // accessories in the delivery
        if (!Schema::hasColumn('ra_phone_batches', 'trade_in')) {
            Schema::table('ra_phone_batches', fn (Blueprint $t) => $t->boolean('trade_in')->default(false));
            DB::table('ra_phone_batches')->where('note', 'Trade-in')->update(['trade_in' => true]);
        }
        if (!Schema::hasTable('ra_phone_batch_items')) Schema::create('ra_phone_batch_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_phone_batch_id')->index('ra_phone_batch_items_batch_idx');
            $t->unsignedBigInteger('ra_product_id');
            $t->string('name', 180);
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('each_pence');
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_staff_shift_breaks')) Schema::create('ra_staff_shift_breaks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_staff_shift_id')->index('ra_staff_shift_breaks_shift_idx');
            $t->dateTime('started_at');
            $t->dateTime('ended_at');
            $t->timestamps();
        });
        if (Schema::hasTable('ra_seller_ids') && !Schema::hasColumn('ra_seller_ids', 'pending_key')) Schema::table('ra_seller_ids', function (Blueprint $t) {
            // Set while the trade-in it belongs to has not been saved yet.
            $t->char('pending_key', 36)->nullable()->unique('ra_seller_ids_pending_unique');
            $t->unsignedBigInteger('pending_by')->nullable();
        });
        // A return with money in more than one way, or with some of it kept back.
        foreach (['cash_pence', 'card_pence', 'bank_pence', 'kept_pence'] as $c) if (!Schema::hasColumn('ra_phone_returns', $c)) Schema::table('ra_phone_returns', fn (Blueprint $t) => $t->unsignedBigInteger($c)->nullable());
        // Last, because its presence says that all of the above is there.
        if (!Schema::hasTable('ra_day_counts')) Schema::create('ra_day_counts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->date('day');
            $t->bigInteger('counted_pence');
            $t->bigInteger('expected_pence');
            $t->unsignedBigInteger('envelope_pence')->nullable();
            $t->string('note', 600)->nullable();
            $t->text('counts')->nullable();
            $t->char('request_key', 36);
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'request_key'], 'ra_day_counts_key_unique');
            $t->index(['ra_shop_id', 'ra_branch_id', 'day'], 'ra_day_counts_day_idx');
        });
    }

    public function down(): void
    {
        // Without these rows nothing would know which pictures to delete, so the pictures have to go first.
        if (Schema::hasColumn('ra_seller_ids', 'pending_key')) {
            if (DB::table('ra_seller_ids')->whereNotNull('pending_key')->exists()) throw new RuntimeException('Delete the seller pictures of unfinished trade-ins before removing this.');
            Schema::table('ra_seller_ids', function (Blueprint $t) {
                $t->dropUnique('ra_seller_ids_pending_unique');
                $t->dropColumn(['pending_key', 'pending_by']);
            });
        }
        foreach (['ra_day_counts', 'ra_staff_shift_breaks', 'ra_phone_batch_items'] as $n) Schema::dropIfExists($n);
        foreach (['cash_pence', 'card_pence', 'bank_pence', 'kept_pence'] as $c) if (Schema::hasColumn('ra_phone_returns', $c)) Schema::table('ra_phone_returns', fn (Blueprint $t) => $t->dropColumn($c));
        foreach (['other_count', 'trade_in'] as $c) if (Schema::hasColumn('ra_phone_batches', $c)) Schema::table('ra_phone_batches', fn (Blueprint $t) => $t->dropColumn($c));
        foreach (array_keys(self::ADDRESS) as $c) if (Schema::hasColumn('ra_trade_accounts', $c)) Schema::table('ra_trade_accounts', fn (Blueprint $t) => $t->dropColumn($c));
    }
};
