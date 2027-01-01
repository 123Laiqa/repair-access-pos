<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaOverviewStock;
use App\Support\RaRoleSidebarFilter;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The simpler Overview: the few jobs this person starts with, repairs that need someone, and everything else under More. Reads only. */
final class RaSimplerOverview
{
    public const DONE = ['completed', 'collected', 'cancelled'];

    /** @return array{tasks: list<array>, counts: list<array>, more: list<array>} */
    public static function for(User $u, array $states, ?int $branch): array
    {
        $on = fn (string $f) => $states[$f]['enabled'] ?? false;
        $counter = in_array($u->ra_role, ['owner', 'manager', 'cashier'], true);
        $boss = in_array($u->ra_role, ['owner', 'manager'], true);
        $mode = Schema::hasColumn('ra_shops', 'business_mode') ? (DB::table('ra_shops')->where('id', $u->ra_shop_id)->value('business_mode') ?: 'retail') : 'retail';
        $stock = RaOverviewStock::actions($u, $states, $branch);
        // Shops with the IMEI scanner: both scan links go first under More; the big tasks stay as they are.
        $scan = array_values(array_filter($stock['out'], fn ($a) => $a['url'] === route('ra.scan-stock.out')));
        if ($scan) $stock['out'] = array_slice($stock['out'], 1);
        $t = fn (string $label, string $url, string $icon, string $note) => compact('label', 'url', 'icon', 'note');
        $tasks = [];
        if ($u->ra_role === 'technician' && $on('retail-repairs')) $tasks[] = $t('My jobs', route('ra.repairs'), 'repair', 'Repairs given to you');
        if ($counter && $mode === 'trade') foreach ($stock['out'] as $i => $a) $tasks[] = $t($a['label'], $a['url'], 'out', $i ? 'Sell from a list' : 'Orders from trade customers');
        elseif ($counter && $on('retail-checkout')) $tasks[] = $t('New sale', route('ra.checkout', ['branch' => $branch]), 'out', 'Scan or find an item and take payment');
        if ($on('retail-repairs')) {
            if ($counter) $tasks[] = $t('Book repair', route('ra.fast_repair', ['branch' => $branch]), 'repair', 'Price, details, confirm');
            if ($counter) $tasks[] = $t('Find repair', route('ra.repairs'), 'find', 'Ticket, customer or device');
        }
        if ($on('retail-stock') && $boss && RaStarterMenus::available()) $tasks[] = $t('Stock', route('ra.starter.section', ['section' => 'stock']), 'in', 'Receive, adjust or transfer');
        elseif ($on('retail-catalogue')) $tasks[] = $t('Find a product', route('ra.products'), 'in', 'Price and stock');

        $more = array_merge($scan, $mode === 'trade' ? [] : array_slice($stock['out'], 1), $stock['in']);
        foreach ([['Find a receipt or return', 'ra.returns.index', $counter && $on('retail-returns')], ['Customers', 'ra.customers', $on('retail-customers')],
            ['Products', 'ra.products', $on('retail-catalogue')], ['Inventory', 'ra.inventory', $boss && $on('retail-stock')], ['Online payments', 'ra.stripe.payments.index', $counter && $on('retail-checkout')],
            ['Branches', 'ra.branches', $boss], ['Staff', 'ra.staff', $u->ra_role === 'owner']] as [$label, $route, $ok]) if ($ok) $more[] = ['label' => $label, 'url' => route($route)];
        // The same role rules as the menu, and one link for each place.
        $seen = array_column($tasks, 'url'); $links = [];
        foreach ($more as $m) {
            if (in_array($m['url'], $seen, true) || trim(RaRoleSidebarFilter::render('<a class="nav-link" href="'.e($m['url']).'">x</a>', $u)) === '') continue;
            $seen[] = $m['url']; $links[] = $m;
        }
        return ['tasks' => $tasks, 'counts' => $on('retail-repairs') && ($counter || $u->ra_role === 'technician') ? self::counts($u) : [], 'more' => $links];
    }

    /** Repairs that need someone, in the branches (and, for a technician, the jobs) this person may see. Each opens the same list. */
    public static function counts(User $u): array
    {
        $q = DB::table('ra_repairs as r')->where('r.ra_shop_id', $u->ra_shop_id)->whereIn('r.ra_branch_id', \App\Support\RaActiveBranch::allowed($u)->pluck('id'));
        if ($u->ra_role === 'technician') $q->where('r.assigned_to', $u->id);
        $out = [];
        foreach (['ready' => 'Ready to collect', 'waiting' => 'Waiting for a part or a yes', 'late' => 'Due today or late'] as $k => $label)
            $out[] = ['label' => $label, 'n' => self::filter(clone $q, $k)->count(), 'url' => route('ra.repairs', ['need' => $k])];
        return $out;
    }

    public static function filter(Builder $q, ?string $need): Builder
    {
        return match ($need) {
            'ready' => $q->where('r.status', 'ready'),
            'waiting' => $q->whereIn('r.status', ['waiting_approval', 'waiting_parts']),
            'late' => $q->whereNotNull('r.due_date')->whereDate('r.due_date', '<=', now('Europe/London')->toDateString())->whereNotIn('r.status', [...self::DONE, 'ready']),
            default => $q,
        };
    }
}
