<?php

namespace App\Services\Till;

use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Till care (switch till-care): named tills, note-and-coin counts, screen lock, add-on suggestions and restocking fees. */
final class RaTillCare
{
    /** pence => label */
    public const CASH = [5000 => '£50', 2000 => '£20', 1000 => '£10', 500 => '£5', 200 => '£2', 100 => '£1', 50 => '50p', 20 => '20p', 10 => '10p', 5 => '5p', 2 => '2p', 1 => '1p'];
    public const LOCKS = [0 => 'Never', 1 => '1 minute', 2 => '2 minutes', 5 => '5 minutes', 10 => '10 minutes', 15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour'];
    public const LOCKED = 'ra_screen_locked';
    /** A PIN may only move the till down to these people. Owners and managers always sign in with their password and code. */
    public const PIN_ROLES = ['cashier', 'technician', 'staff'];

    public static function enabled(?int $shop): bool
    {
        return $shop && Schema::hasTable('ra_till_care') && RaShopFeatures::allows($shop, 'till-care');
    }

    public static function settings(int $shop): object
    {
        return DB::table('ra_till_care')->where('ra_shop_id', $shop)->first() ?? (object) ['lock_minutes' => 0, 'restock_bps' => 0, 'suggest' => 0];
    }

    public static function log(int $shop, int $user, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $user, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    // ---- Screen lock ----------------------------------------------------------------------------

    /** Support visits are left alone; they have their own rules. */
    public static function canLock(?User $u): bool
    {
        return $u && $u->ra_shop_id && !$u->ra_support_grant_id && $u->ra_role !== 'super_admin' && self::enabled((int) $u->ra_shop_id);
    }

    /** Where the browser keeps the last time this sign-in was used. A new person gets a new key, so they never start locked. */
    public static function touchKey(): string
    {
        return 'ra-last-touch:'.substr(hash('sha256', session()->getId()), 0, 16);
    }

    // ---- Cash -----------------------------------------------------------------------------------

    public static function tills(int $shop, ?int $branch = null): Collection
    {
        return DB::table('ra_till_names')->where('ra_shop_id', $shop)->where('active', true)->when($branch, fn ($q) => $q->where('ra_branch_id', $branch))->orderBy('name')->get();
    }

    /** Keeps the count behind an opening or closing amount. Call inside the cash transaction. The amount itself is the till's own rule. */
    public static function saveCount(Request $r, int $shop, int $branch, int $session, string $moment, int $total): void
    {
        if (!self::enabled($shop)) return;
        $d = $r->validate(['counts' => 'nullable|array', 'counts.*' => 'nullable|integer|min:0|max:100000', 'till_name_id' => 'nullable|integer']);
        $counts = [];
        foreach ($d['counts'] ?? [] as $coin => $n) {
            if (!isset(self::CASH[$coin])) throw ValidationException::withMessages(['counts' => 'That note or coin is not known.']);
            if ((int) $n > 0) $counts[(int) $coin] = (int) $n;
        }
        $sum = 0;
        foreach ($counts as $coin => $n) $sum += $coin * $n;
        if ($counts && $sum !== $total) throw ValidationException::withMessages(['counts' => 'The notes and coins add up to £'.number_format($sum / 100, 2).', but the amount is £'.number_format($total / 100, 2).'.']);
        $till = null;
        if ($moment === 'open' && !empty($d['till_name_id'])) {
            $till = self::tills($shop, $branch)->firstWhere('id', (int) $d['till_name_id']);
            if (!$till) throw ValidationException::withMessages(['till_name_id' => 'Choose a till at this branch.']);
        }
        if (!$counts && !$till) return;
        DB::table('ra_cash_counts')->insert(['ra_shop_id' => $shop, 'ra_cash_session_id' => $session, 'moment' => $moment, 'ra_till_name_id' => $till?->id, 'till_name' => $till?->name,
            'counts' => $counts ? json_encode($counts) : null, 'total_pence' => $total, 'user_id' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** moment => row, with counts as an array. */
    public static function counts(int $shop, int $session): Collection
    {
        if (!Schema::hasTable('ra_cash_counts')) return collect();
        return DB::table('ra_cash_counts')->where('ra_shop_id', $shop)->where('ra_cash_session_id', $session)->get()->keyBy('moment')->each(fn ($c) => $c->counts = json_decode((string) $c->counts, true) ?: []);
    }

    /** session id => till name */
    public static function names(int $shop, iterable $sessions): Collection
    {
        if (!Schema::hasTable('ra_cash_counts')) return collect();
        return DB::table('ra_cash_counts')->where('ra_shop_id', $shop)->where('moment', 'open')->whereNotNull('till_name')->whereIn('ra_cash_session_id', collect($sessions)->all())->pluck('till_name', 'ra_cash_session_id');
    }

    // ---- Suggestions ----------------------------------------------------------------------------

    /** The first in-stock suggestion for this basket, or null. Nothing already in the basket is offered. */
    public static function suggest(int $shop, int $branch, array $ids): ?object
    {
        $s = self::settings($shop);
        if (!$s->suggest || !$ids) return null;
        $products = array_values(array_filter($ids, fn ($i) => $i > 0));
        $cats = $products ? DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $products)->whereNotNull('category')->pluck('category')->map(fn ($c) => mb_strtolower(trim($c)))->unique()->all() : [];
        $extras = array_map('abs', array_values(array_filter($ids, fn ($i) => $i < 0)));
        $repair = $extras && Schema::hasTable('ra_till_extras') && DB::table('ra_till_extras')->where('ra_shop_id', $shop)->whereIn('id', $extras)->where('kind', 'repair')->exists();
        $rows = DB::table('ra_till_suggestions as g')->join('ra_products as p', 'p.id', '=', 'g.offer_product_id')->join('ra_stocks as k', fn ($j) => $j->on('k.ra_product_id', '=', 'p.id')->where('k.ra_branch_id', $branch))
            ->where('g.ra_shop_id', $shop)->where('g.active', true)->where('p.ra_shop_id', $shop)->where('p.is_active', true)->where('p.serialized', false)->where('k.quantity', '>', 0)->whereNotIn('p.id', $products ?: [0])
            ->orderBy('g.id')->get(['g.id', 'g.when_kind', 'g.when_product_id', 'g.when_category', 'g.message', 'p.id as product_id', 'p.name', 'p.sku', 'p.price_pence']);
        return $rows->first(fn ($g) => match ($g->when_kind) {
            'product' => in_array((int) $g->when_product_id, $products, true),
            'category' => in_array(mb_strtolower(trim((string) $g->when_category)), $cats, true),
            default => $repair,
        });
    }

    // ---- Restocking fee -------------------------------------------------------------------------

    /** return id => fee in pence. Kept even when the switch is off, so an agreed fee never turns back into money owed. */
    public static function fees(int $shop, iterable $returns): Collection
    {
        if (!Schema::hasTable('ra_restocking_fees')) return collect();
        return DB::table('ra_restocking_fees')->where('ra_shop_id', $shop)->whereIn('ra_sale_return_id', collect($returns)->all())->pluck('fee_pence', 'ra_sale_return_id')->map(fn ($p) => (int) $p);
    }
}
