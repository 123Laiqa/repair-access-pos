<?php

namespace App\Services\Customers;

use App\Models\User;
use App\Services\RaCheckoutDrafts;
use App\Services\Till\RaTillExtras;
use App\Support\RaShopFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Repeat bills (switch repeat-bills, needs till extras). On each due day a ready basket is saved for the till. Nobody is charged
 * and nothing is sent: staff take the payment as usual, or put it on the customer's account.
 */
final class RaRepeatBills
{
    public const EVERY = ['week' => 'Every week', 'month' => 'Every month', 'quarter' => 'Every 3 months', 'year' => 'Every year'];

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_repeat_bills') && RaShopFeatures::allows($shop, 'repeat-bills');
    }

    /** Counted from the first date, so a bill on the 31st goes back to the 31st after a short month. */
    public static function date(string $start, string $every, int $n): string
    {
        $d = CarbonImmutable::parse($start);
        return (match ($every) { 'week' => $d->addWeeks($n), 'month' => $d->addMonthsNoOverflow($n), 'quarter' => $d->addMonthsNoOverflow($n * 3), 'year' => $d->addYearsNoOverflow($n) })->toDateString();
    }

    /** Make the baskets that are due. Safe to run again: one basket per bill and date. */
    public static function run(string $today): int
    {
        if (!Schema::hasTable('ra_repeat_bills')) return 0;
        $made = 0;
        foreach (DB::table('ra_repeat_bills')->where('active', true)->where('next_on', '<=', $today)->orderBy('id')->pluck('id') as $id) {
            try { $made += DB::transaction(fn () => self::make((int) $id, $today)); }
            catch (\Throwable $e) { report($e); } // one bad bill must not stop the others
        }
        return $made;
    }

    private static function make(int $id, string $today): int
    {
        $b = DB::table('ra_repeat_bills')->where('id', $id)->lockForUpdate()->first();
        if (!$b || !$b->active || !self::enabled((int) $b->ra_shop_id)) return 0;
        $user = User::where('ra_shop_id', $b->ra_shop_id)->where('id', $b->created_by)->where('ra_status', 'active')->first() ?? User::where('ra_shop_id', $b->ra_shop_id)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first();
        if (!$user || !DB::table('ra_branches')->where('id', $b->ra_branch_id)->where('is_active', true)->exists()) return 0;
        $made = 0; $n = (int) $b->made; $next = (string) $b->next_on;
        while ($next <= $today && $made < 12 && (!$b->ends_on || $next <= (string) $b->ends_on)) {
            if (DB::table('ra_repeat_bill_runs')->insertOrIgnore(['ra_repeat_bill_id' => $id, 'due_on' => $next, 'created_at' => now(), 'updated_at' => now()])) {
                $rows = [];
                foreach (json_decode($b->items, true) as $i) {
                    $x = RaTillExtras::add((int) $b->ra_shop_id, (int) $b->ra_branch_id, (int) $user->id, 'quick', $i['name'], (int) $i['price_pence'], 0, (int) $i['vat_bps'], ['repeat_bill' => $id]);
                    $rows[] = ['product_id' => -(int) $x->id, 'quantity' => (int) $i['quantity']];
                }
                $draft = app(RaCheckoutDrafts::class)->save($user, (int) $b->ra_shop_id, (int) $b->ra_branch_id, $rows, (int) $b->ra_customer_id, $b->name.' · due '.CarbonImmutable::parse($next)->format('j M Y'), null);
                DB::table('ra_repeat_bill_runs')->where('ra_repeat_bill_id', $id)->where('due_on', $next)->update(['ra_checkout_draft_id' => $draft]);
                $made++;
            }
            $next = self::date((string) $b->starts_on, $b->every, ++$n);
        }
        DB::table('ra_repeat_bills')->where('id', $id)->update(['made' => $n, 'next_on' => $next, 'active' => !($b->ends_on && $next > (string) $b->ends_on), 'updated_at' => now()]);
        return $made;
    }

    /** What happened to a due bill. */
    public static function state(object $run): string
    {
        return match ($run->status ?? null) { 'posted' => 'done', 'open' => 'due', default => 'skipped' };
    }
}
