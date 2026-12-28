<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\RaStaffHours;
use App\Support\RaShopFeatures;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Money the shop spends, by category. A record only: nothing is paid from here and the till is not changed. */
final class RaExpenses
{
    public const START = ['Rent', 'Gas, electric and water', 'Phone, internet and software', 'Shop supplies', 'Advertising', 'Travel and delivery', 'Insurance', 'Bank and card fees', 'Repairs to the shop', 'Other'];
    public const METHODS = ['card' => 'Card', 'bank' => 'Bank transfer', 'cash' => 'Cash', 'direct_debit' => 'Direct Debit', 'other' => 'Other'];

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_expenses') && RaShopFeatures::allows($shop, 'expenses');
    }

    /** The shop's categories; the usual ones are added the first time. */
    public static function categories(int $shop, bool $all = false): Collection
    {
        if (!DB::table('ra_expense_categories')->where('ra_shop_id', $shop)->exists()) {
            DB::table('ra_expense_categories')->insertOrIgnore(array_map(fn ($n) => ['ra_shop_id' => $shop, 'name' => $n, 'active' => true, 'created_at' => now(), 'updated_at' => now()], self::START));
        }
        return DB::table('ra_expense_categories')->where('ra_shop_id', $shop)->when(!$all, fn ($q) => $q->where('active', true))->orderBy('name')->get();
    }

    public static function saveCategory(User $u, ?int $id, string $name, bool $active): void
    {
        $shop = (int) $u->ra_shop_id;
        self::categories($shop);
        $name = trim($name);
        $same = DB::table('ra_expense_categories')->where('ra_shop_id', $shop)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
        if ($same) throw ValidationException::withMessages(['name' => 'You already have a category with this name.']);
        if ($id) {
            abort_unless(DB::table('ra_expense_categories')->where('ra_shop_id', $shop)->where('id', $id)->exists(), 404);
            DB::table('ra_expense_categories')->where('id', $id)->update(['name' => $name, 'active' => $active, 'updated_at' => now()]);
        } else $id = DB::table('ra_expense_categories')->insertGetId(['ra_shop_id' => $shop, 'name' => $name, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        self::audit($u, 'expenses.category_saved', ['category_id' => $id]);
    }

    /** $branches: ids this person may use. Only the owner can record an expense for the whole shop. */
    public static function add(User $u, array $branches, array $d): int
    {
        $shop = (int) $u->ra_shop_id;
        $branch = isset($d['branch_id']) ? (int) $d['branch_id'] : null;
        $entry = null;
        $bad = fn (string $k, string $m) => throw ValidationException::withMessages([$k => $m]);
        if (!empty($d['cash_entry_id'])) {
            $entry = DB::table('ra_cash_entries')->where('ra_shop_id', $shop)->where('type', 'cash_out')->whereIn('ra_branch_id', $branches)->where('id', $d['cash_entry_id'])->first();
            abort_unless($entry, 404);
            $branch = (int) $entry->ra_branch_id;
            $d['total_pence'] = abs((int) $entry->amount_pence);
            $d['method'] = 'cash';
            $d['spent_on'] = RaStaffHours::local((string) $entry->created_at)->toDateString();
        }
        if ($branch === null && $u->ra_role !== 'owner') $bad('branch_id', 'Choose a branch.');
        abort_if($branch !== null && !in_array($branch, $branches, true), 403);
        if (!DB::table('ra_expense_categories')->where('ra_shop_id', $shop)->where('active', true)->where('id', $d['category_id'])->exists()) $bad('category_id', 'Choose a category from the list.');
        if ($d['total_pence'] < 1) $bad('total', 'Enter the amount spent.');
        if ($d['vat_pence'] >= $d['total_pence']) $bad('vat', 'The VAT must be less than the amount.');
        return DB::transaction(function () use ($u, $shop, $branch, $d, $entry, $bad) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $had = DB::table('ra_expenses')->where('ra_shop_id', $shop)->where('request_key', $d['request_key'])->value('id');
            if ($had) return (int) $had; // the same form sent twice
            if ($entry && DB::table('ra_expenses')->where('ra_cash_entry_id', $entry->id)->exists()) $bad('cash_entry_id', 'This cash out is already an expense.');
            $id = DB::table('ra_expenses')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_expense_category_id' => $d['category_id'], 'spent_on' => $d['spent_on'], 'paid_to' => $d['paid_to'],
                'note' => $d['note'] ?? null, 'total_pence' => $d['total_pence'], 'vat_pence' => $d['vat_pence'], 'method' => $d['method'], 'reference' => $d['reference'] ?? null,
                'ra_cash_entry_id' => $entry?->id, 'request_key' => $d['request_key'], 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
            self::audit($u, 'expenses.added', ['expense_id' => $id]);
            return (int) $id;
        }, 3);
    }

    public static function remove(User $u, array $branches, int $id): void
    {
        $e = DB::table('ra_expenses')->where('ra_shop_id', $u->ra_shop_id)->whereNull('removed_at')->where('id', $id)->first();
        abort_unless($e, 404);
        abort_unless($e->ra_branch_id === null ? $u->ra_role === 'owner' : in_array((int) $e->ra_branch_id, $branches, true), 403);
        // The till link is dropped so the same cash out can be entered again correctly.
        DB::table('ra_expenses')->where('id', $id)->update(['removed_at' => now(), 'removed_by' => $u->id, 'ra_cash_entry_id' => null, 'updated_at' => now()]);
        self::audit($u, 'expenses.removed', ['expense_id' => $id]);
    }

    /** Whole-shop costs are left out when only some branches are shown. */
    public static function query(int $shop, string $from, string $to, ?array $branches)
    {
        return DB::table('ra_expenses as e')->join('ra_expense_categories as c', 'c.id', '=', 'e.ra_expense_category_id')->leftJoin('ra_branches as b', 'b.id', '=', 'e.ra_branch_id')
            ->where('e.ra_shop_id', $shop)->whereNull('e.removed_at')->where('e.spent_on', '>=', $from)->where('e.spent_on', '<=', $to)
            ->when($branches !== null, fn ($q) => $q->whereIn('e.ra_branch_id', $branches));
    }

    /** Till cash outs of the last 60 days that aren't expenses yet. */
    public static function cashOuts(int $shop, array $branches): Collection
    {
        return DB::table('ra_cash_entries as x')->join('ra_branches as b', 'b.id', '=', 'x.ra_branch_id')->leftJoin('ra_expenses as e', 'e.ra_cash_entry_id', '=', 'x.id')
            ->where('x.ra_shop_id', $shop)->where('x.type', 'cash_out')->whereIn('x.ra_branch_id', $branches)->whereNull('e.id')->where(fn ($q) => $q->whereNull('x.reference')->orWhere('x.reference', 'not like', 'Account payment #%'))->where('x.created_at', '>=', now()->subDays(60))
            ->orderByDesc('x.id')->limit(20)->get(['x.id', 'x.amount_pence', 'x.reason', 'x.created_at', 'b.name as branch']);
    }

    private static function audit(User $u, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
