<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stock requests (docs/specs/stock-requests.md). Additive and reversible:
 * a warehouse flag on branches, request + line tables, and a nullable link
 * from existing stock transfers. All three features start switched off.
 */
return new class extends Migration {
    private const FEATURES = ['stock-requests', 'stock-warehouses', 'stock-requests-peer'];

    public function up(): void
    {
        if (!Schema::hasColumn('ra_branches', 'is_warehouse')) {
            Schema::table('ra_branches', fn (Blueprint $t) => $t->boolean('is_warehouse')->default(false));
        }
        Schema::create('ra_stock_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('request_token', 64);
            $t->string('reference', 24);
            $t->unsignedBigInteger('requesting_branch_id');
            $t->unsignedBigInteger('source_branch_id');
            $t->string('state', 16)->default('requested');
            $t->string('note', 500)->nullable();
            $t->unsignedBigInteger('created_by');
            foreach (['approved', 'dispatched', 'received', 'disputed', 'resolved', 'closed'] as $step) {
                $t->unsignedBigInteger($step.'_by')->nullable();
                $t->timestamp($step.'_at')->nullable();
            }
            $t->string('close_reason', 500)->nullable();
            $t->string('problem_note', 500)->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'request_token'], 'ra_stock_req_token_uq');
            $t->unique(['ra_shop_id', 'reference'], 'ra_stock_req_ref_uq');
            $t->index(['ra_shop_id', 'state'], 'ra_stock_req_state_idx');
            $t->index(['ra_shop_id', 'source_branch_id', 'state'], 'ra_stock_req_source_idx');
            $t->index(['ra_shop_id', 'requesting_branch_id', 'state'], 'ra_stock_req_dest_idx');
        });
        Schema::create('ra_stock_request_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_stock_request_id');
            $t->unsignedBigInteger('ra_product_id');
            $t->unsignedInteger('requested_qty');
            $t->unsignedInteger('approved_qty')->nullable();
            $t->unsignedInteger('received_qty')->nullable();
            $t->unsignedInteger('returned_qty')->nullable();
            $t->unsignedInteger('written_off_qty')->nullable();
            $t->string('approval_reason', 250)->nullable();
            $t->unsignedBigInteger('ra_stock_transfer_id')->nullable();
            $t->timestamps();
            $t->unique(['ra_stock_request_id', 'ra_product_id'], 'ra_stock_req_line_uq');
        });
        if (!Schema::hasColumn('ra_stock_transfers', 'ra_stock_request_id')) {
            Schema::table('ra_stock_transfers', fn (Blueprint $t) => $t->unsignedBigInteger('ra_stock_request_id')->nullable()->index());
        }
        if (Schema::hasTable('ra_feature_entitlements')) {
            foreach (self::FEATURES as $f) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => $f]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->whereIn('feature', self::FEATURES)->delete();
            DB::table('ra_feature_entitlements')->whereIn('feature', self::FEATURES)->delete();
        }
        if (Schema::hasColumn('ra_stock_transfers', 'ra_stock_request_id')) {
            Schema::table('ra_stock_transfers', function (Blueprint $t) { $t->dropIndex(['ra_stock_request_id']); $t->dropColumn('ra_stock_request_id'); });
        }
        Schema::dropIfExists('ra_stock_request_lines');
        Schema::dropIfExists('ra_stock_requests');
        if (Schema::hasColumn('ra_branches', 'is_warehouse')) {
            Schema::table('ra_branches', fn (Blueprint $t) => $t->dropColumn('is_warehouse'));
        }
    }
};
