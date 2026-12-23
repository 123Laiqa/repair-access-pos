<?php

namespace App\Services\Customers;

use App\Services\RaCustomerRecords;
use App\Services\RaPriceLists;
use App\Support\RaShopFeatures;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Customer groups (switch customer-groups). A group's discounts are an ordinary price list, so the till, quotes and receipts
 * price a group the same way as any other list. VAT is never changed by a group.
 */
final class RaCustomerGroups
{
    /** Filters that need no extra setup: key => label. */
    public const CONTACT = ['phone' => 'Has a phone number', 'email' => 'Has an email', 'none' => 'No phone or email'];
    public const BOUGHT = ['30' => 'In the last 30 days', '90' => 'In the last 90 days', 'quiet' => 'Not for 6 months', 'never' => 'Never'];

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_customer_groups') && RaShopFeatures::allows($shop, 'customer-groups');
    }

    public static function all(int $shop, bool $activeOnly = true): Collection
    {
        return DB::table('ra_customer_groups')->where('ra_shop_id', $shop)->when($activeOnly, fn ($q) => $q->where('active', true))->orderBy('name')->get();
    }

    /** The customer's live group, or null. */
    public static function of(int $shop, ?int $customer): ?object
    {
        if (!$customer || !self::enabled($shop)) return null;
        return DB::table('ra_customer_groups as g')->join('ra_customers as c', 'c.ra_customer_group_id', '=', 'g.id')->where('c.id', $customer)->where('c.ra_shop_id', $shop)
            ->where('g.ra_shop_id', $shop)->where('g.active', true)->first(['g.*']);
    }

    /** Who owes for a sale on account: the group's bill payer, or the customer. */
    public static function payer(int $shop, int $customer): int
    {
        $to = (int) (self::of($shop, $customer)->bill_to_customer_id ?? 0);
        return $to && DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $to)->exists() ? $to : $customer;
    }

    /** Create or change a group. $d: name, prices (none|discount|list), percent, category[] => percent, price_list_id, terms_days, limit_pence, bill_to_customer_id, active. */
    public static function save(int $shop, ?int $id, array $d, int $actor): int
    {
        return DB::transaction(function () use ($shop, $id, $d, $actor) {
            $was = $id ? DB::table('ra_customer_groups')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first() : null;
            abort_if($id && !$was, 404);
            $name = trim($d['name']);
            if (DB::table('ra_customer_groups')->where('ra_shop_id', $shop)->where('name', $name)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) throw ValidationException::withMessages(['name' => 'You already have a group with this name.']);
            $payer = (int) ($d['bill_to_customer_id'] ?? 0) ?: null;
            if ($payer && !DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $payer)->exists()) throw ValidationException::withMessages(['bill_to_customer_id' => 'Choose a customer of this shop.']);
            $active = (bool) ($d['active'] ?? true);
            $list = null; $own = false;
            if ($d['prices'] === 'list') {
                $list = RaPriceLists::find($shop, (int) ($d['price_list_id'] ?? 0))?->id;
                if (!$list) throw ValidationException::withMessages(['price_list_id' => 'Choose an active price list.']);
            } elseif ($d['prices'] === 'discount') {
                $bps = fn ($v) => -(int) round((float) $v * 100);
                $by = array_map($bps, array_filter($d['category'] ?? [], fn ($v) => $v !== null && $v !== ''));
                $row = ['name' => self::listName($shop, $name, $was && $was->own_list ? (int) $was->price_list_id : null), 'basis' => 'retail', 'adjust_bps' => $bps($d['percent'] ?? 0), 'rounding' => 'none', 'by_category' => $by ? json_encode($by) : null, 'active' => $active, 'updated_at' => now()];
                if ($was && $was->own_list && $was->price_list_id) DB::table('ra_price_lists')->where('id', $list = $was->price_list_id)->update($row);
                else $list = DB::table('ra_price_lists')->insertGetId($row + ['ra_shop_id' => $shop, 'created_by' => $actor, 'created_at' => now()]);
                $own = true;
            }
            // A list this group made and no longer uses is switched off, never deleted: past receipts name it.
            if ($was && $was->own_list && $was->price_list_id && !$own) DB::table('ra_price_lists')->where('id', $was->price_list_id)->update(['active' => false, 'updated_at' => now()]);
            $row = ['name' => $name, 'price_list_id' => $list, 'own_list' => $own, 'terms_days' => ($d['terms_days'] ?? null) ?: null, 'limit_pence' => $d['limit_pence'] ?? null,
                'bill_to_customer_id' => $payer, 'active' => $active, 'updated_at' => now()];
            if ($id) DB::table('ra_customer_groups')->where('id', $id)->update($row);
            else $id = DB::table('ra_customer_groups')->insertGetId($row + ['ra_shop_id' => $shop, 'created_at' => now()]);
            self::audit($shop, $actor, 'customer_group.saved', ['group_id' => $id] + array_diff_key($row, ['updated_at' => 1]));
            return (int) $id;
        });
    }

    private static function listName(int $shop, string $group, ?int $mine): string
    {
        $base = mb_substr('Group: '.$group, 0, 74);
        for ($n = 1, $name = $base; DB::table('ra_price_lists')->where('ra_shop_id', $shop)->where('name', $name)->when($mine, fn ($q) => $q->where('id', '!=', $mine))->exists(); $name = $base.' '.$n) $n++;
        return $name;
    }

    /** Put customers in a group, or take them out with null. */
    public static function assign(int $shop, array $customers, ?int $group, int $actor): int
    {
        if ($group && !DB::table('ra_customer_groups')->where('ra_shop_id', $shop)->where('id', $group)->where('active', true)->exists()) throw ValidationException::withMessages(['group' => 'Choose one of your groups.']);
        $n = 0;
        foreach (array_chunk($customers, 500) as $ids) $n += DB::table('ra_customers')->where('ra_shop_id', $shop)->whereIn('id', $ids)
            ->where(fn ($q) => $group ? $q->whereNull('ra_customer_group_id')->orWhere('ra_customer_group_id', '!=', $group) : $q->whereNotNull('ra_customer_group_id'))->update(['ra_customer_group_id' => $group, 'updated_at' => now()]);
        self::audit($shop, $actor, 'customer_group.assigned', ['group_id' => $group, 'customers' => $n, 'first_ids' => array_slice($customers, 0, 20)]);
        return $n;
    }

    // ---- Customer list ----------------------------------------------------------------------------

    public static function rules(): array
    {
        return ['group' => ['nullable', 'regex:/^(\d{1,18}|none)$/'], 'source' => 'nullable|string|max:40', 'contact' => 'nullable|in:'.implode(',', array_keys(self::CONTACT)),
            'bought' => 'nullable|in:'.implode(',', array_keys(self::BOUGHT)), 'added_from' => 'nullable|date_format:Y-m-d', 'added_to' => 'nullable|date_format:Y-m-d'];
    }

    public static function filter(Builder $q, int $shop, array $f): Builder
    {
        $has = fn ($c) => fn ($w) => $w->whereNotNull($c)->where($c, '!=', '');
        $sold = fn ($since = null) => fn ($s) => $s->selectRaw('1')->from('ra_sales as fs')->whereColumn('fs.ra_customer_id', 'ra_customers.id')->where('fs.ra_shop_id', $shop)->where('fs.status', 'completed')
            ->when($since, fn ($x) => $x->where('fs.created_at', '>=', now()->subDays($since)));
        if (($f['group'] ?? null) === 'none') $q->whereNull('ra_customers.ra_customer_group_id');
        elseif (!empty($f['group'])) $q->where('ra_customers.ra_customer_group_id', (int) $f['group']);
        if (!empty($f['source']) && RaCustomerRecords::sourcesAvailable()) $f['source'] === 'unknown' ? $q->whereNull('ra_customers.first_source') : $q->where('ra_customers.first_source', $f['source']);
        match ($f['contact'] ?? null) {
            'phone' => $q->where($has('ra_customers.phone')), 'email' => $q->where($has('ra_customers.email')),
            'none' => $q->where(fn ($w) => $w->whereNull('ra_customers.phone')->orWhere('ra_customers.phone', ''))->where(fn ($w) => $w->whereNull('ra_customers.email')->orWhere('ra_customers.email', '')),
            default => null,
        };
        match ((string) ($f['bought'] ?? '')) {
            '30' => $q->whereExists($sold(30)), '90' => $q->whereExists($sold(90)), 'quiet' => $q->whereExists($sold())->whereNotExists($sold(182)), 'never' => $q->whereNotExists($sold()),
            default => null,
        };
        if (!empty($f['added_from'])) $q->where('ra_customers.created_at', '>=', $f['added_from']);
        if (!empty($f['added_to'])) $q->where('ra_customers.created_at', '<', \Carbon\Carbon::parse($f['added_to'])->addDay()->toDateString());
        return $q;
    }

    public static function audit(int $shop, int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
