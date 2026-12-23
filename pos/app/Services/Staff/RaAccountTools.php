<?php

namespace App\Services\Staff;

use App\Models\User;
use App\Services\RaFirstSetup;
use App\Services\Reports\RaShopReports;
use App\Support\RaRoleSidebarFilter;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** Account menu shortcuts, app grid, setup progress, own profile and commission, and the shop's rules for sign-in and repair deposits. */
final class RaAccountTools
{
    public const EXTRA_ROLES = ['cashier' => 'Cashiers', 'technician' => 'Technicians'];

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_two_step_rules') && RaShopFeatures::allows($shop, 'account-tools');
    }

    public static function on(?User $u): bool
    {
        return $u && $u->ra_shop_id && !$u->ra_support_grant_id && $u->ra_role !== 'super_admin' && $u->ra_status === 'active' && self::enabled((int) $u->ra_shop_id);
    }

    /** Pages this person can really open: route => [label, icon]. */
    private static function open(User $u, array $pages): array
    {
        $out = [];
        foreach ($pages as [$label, $icon, $route, $hash]) {
            if (!Route::has($route)) continue;
            $url = route($route).$hash;
            if (trim(RaRoleSidebarFilter::render('<a class="nav-link" href="'.e($url).'">x</a>', $u)) !== '') $out[] = ['label' => $label, 'icon' => $icon, 'url' => $url];
        }
        return $out;
    }

    public static function apps(User $u): array
    {
        return self::open($u, [['Checkout', '£', 'ra.checkout', ''], ['Repairs', '◇', 'ra.repairs', ''], ['Customers', '☺', 'ra.customers', ''], ['Products', '▤', 'ra.products', ''], ['Inventory', '▣', 'ra.inventory', ''],
            ['Purchase orders', '⇩', 'ra.po.index', ''], ['Reports', '▥', 'ra.reports', ''], ['Till money', '⊙', 'ra.financial', ''], ['Marketing', '✺', 'ra.marketing', ''], ['Website', '⌘', 'ra.website.hub', ''], ['Staff', '♧', 'ra.staff', '']]);
    }

    /** Money shortcuts for the account menu. The financial page also serves cashiers, whom the sidebar does not send there. */
    public static function shortcuts(User $u): array
    {
        $shop = (int) $u->ra_shop_id; $out = [];
        if (in_array($u->ra_role, ['owner', 'manager', 'cashier'], true) && RaShopFeatures::allows($shop, 'retail-till') && !RaStaffRoles::blocks($u, '/pos/financial')) $out['Open or close till, cash in and out'] = route('ra.financial').'#ra-financial-actions';
        if (in_array($u->ra_role, ['owner', 'manager'], true) && RaShopReports::enabled($shop) && !RaStaffRoles::blocks($u, '/pos/reports')) $out['Transaction log'] = route('ra.reports.view', 'transactions');
        if (RaShopFeatures::allows($shop, 'staff-commissions')) $out['My commission'] = route('ra.my.commission');
        return $out;
    }

    /** Setup progress for owners; null once everything is done. Kept for a minute so pages stay quick. */
    public static function setup(User $u): ?array
    {
        if ($u->ra_role !== 'owner') return null;
        $steps = Cache::remember('ra-setup-ring:'.$u->ra_shop_id, 60, fn () => RaFirstSetup::steps((int) $u->ra_shop_id));
        $done = count(array_filter($steps, fn ($s) => $s['state'] === 'Complete'));
        return !$steps || $done === count($steps) ? null : ['steps' => $steps, 'done' => $done, 'all' => count($steps)];
    }

    // ---- Two-step sign-in ------------------------------------------------------------------------

    /** Adds roles only. Owners and managers must always use it, and the rule stays in force if the switch is turned off. */
    public static function twoStepRole(User $u): bool
    {
        if (!isset(self::EXTRA_ROLES[$u->ra_role]) || !$u->ra_shop_id) return false;
        $seen = request()->attributes->get('ra_two_step_roles', []);
        $seen[$u->ra_shop_id] ??= Schema::hasTable('ra_two_step_rules') ? DB::table('ra_two_step_rules')->where('ra_shop_id', $u->ra_shop_id)->pluck('role')->all() : [];
        request()->attributes->set('ra_two_step_roles', $seen);
        return in_array($u->ra_role, $seen[$u->ra_shop_id], true);
    }

    public static function saveTwoStep(User $owner, array $roles): void
    {
        $shop = (int) $owner->ra_shop_id; $roles = array_values(array_intersect(array_keys(self::EXTRA_ROLES), $roles));
        DB::transaction(function () use ($owner, $shop, $roles) {
            $old = DB::table('ra_two_step_rules')->where('ra_shop_id', $shop)->lockForUpdate()->pluck('role')->sort()->values()->all();
            DB::table('ra_two_step_rules')->where('ra_shop_id', $shop)->whereNotIn('role', $roles ?: ['-'])->delete();
            foreach ($roles as $r) DB::table('ra_two_step_rules')->insertOrIgnore(['ra_shop_id' => $shop, 'role' => $r, 'created_by' => $owner->id, 'created_at' => now()]);
            self::log($owner, 'two_step_rule.saved', ['from' => $old, 'to' => $roles]);
        }, 3);
        request()->attributes->remove('ra_two_step_roles');
    }

    // ---- Repair deposit --------------------------------------------------------------------------

    public static function depositRule(int $shop): ?object
    {
        return self::enabled($shop) ? DB::table('ra_repair_deposits')->where('ra_shop_id', $shop)->first() : null;
    }

    /** Pence to ask for when the device is handed in: never more than what is left to pay. 0 means no deposit. */
    public static function deposit(int $shop, int $quote, int $due): int
    {
        $rule = $quote > 0 ? self::depositRule($shop) : null;
        return $rule ? max(0, min($due, $rule->kind === 'percent' ? intdiv($quote * (int) $rule->amount, 10000) : (int) $rule->amount)) : 0;
    }

    public static function saveDeposit(User $owner, string $kind, int $amount): void
    {
        $shop = (int) $owner->ra_shop_id;
        if ($amount < 1) DB::table('ra_repair_deposits')->where('ra_shop_id', $shop)->delete();
        else DB::table('ra_repair_deposits')->updateOrInsert(['ra_shop_id' => $shop], ['kind' => $kind, 'amount' => $amount, 'updated_by' => $owner->id, 'updated_at' => now()]);
        self::log($owner, 'repair_deposit.saved', $amount < 1 ? ['off' => true] : ['kind' => $kind, 'amount' => $amount]);
    }

    public static function log(User $u, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
