<?php

namespace App\Http\Controllers;

use App\Services\RaPlatformAccounts;
use App\Services\RaResell;
use App\Support\RaIntegrationOwners;
use App\Support\RaRetailMoney;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Super Admin > Accounts and resell, and the shop's "Repair Access services" page. */
final class RaPlatformAccountsController extends Controller
{
    private function superAdmin(Request $r): int
    {
        abort_unless(RaPlatformAccounts::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        return (int) $u->id;
    }

    private function shopManager(Request $r, bool $manage = false): int
    {
        abort_unless(RaResell::shopFacing(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed()
            && in_array($u->ra_role, $manage ? ['owner'] : ['owner', 'manager'], true), 403);
        return (int) $u->ra_shop_id;
    }

    public function index(Request $r)
    {
        $this->superAdmin($r);
        $slots = RaPlatformAccounts::overview();
        $overrides = RaIntegrationOwners::overrides();
        $owners = collect(RaIntegrationOwners::names())->map(fn ($group, $name) => ['name' => $name, 'group' => $group,
            'owner' => RaIntegrationOwners::owner($name, $overrides)]);
        return response()->view('ra.admin.platform-accounts', ['priority' => array_filter($slots, fn ($s) => $s['priority'] < 20),
            'video' => array_filter($slots, fn ($s) => ($s['group'] ?? '') === 'video'),
            'others' => array_filter($slots, fn ($s) => $s['priority'] >= 20 && empty($s['group'])), 'resell' => RaResell::settings(), 'usage' => RaResell::usage(),
            'owners' => $owners, 'resellOn' => (bool) config('ra_platform_accounts.resell_enabled')])->header('Cache-Control', 'no-store, private');
    }

    public function save(Request $r, string $slot)
    {
        $actor = $this->superAdmin($r);
        RaPlatformAccounts::save($slot, $r->except('_token'), $actor);
        return redirect()->route('ra.admin.platform-accounts')->with('status', (RaPlatformAccounts::SLOTS[$slot]['name'] ?? $slot).' saved.');
    }

    public function forget(Request $r, string $slot)
    {
        $actor = $this->superAdmin($r);
        RaPlatformAccounts::forget($slot, $actor);
        return redirect()->route('ra.admin.platform-accounts')->with('status', 'Keys removed.');
    }

    public function saveService(Request $r, string $service)
    {
        $actor = $this->superAdmin($r);
        RaRetailMoney::penceInput($r, 'price_pence', 'price');
        $data = $r->validate(['price_pence' => 'required|integer|min:0|max:1000000', 'default_cap' => 'required|integer|min:0|max:10000000']);
        $data['enabled'] = $r->boolean('enabled');
        $data['terms_confirmed'] = $r->boolean('terms_confirmed');
        RaResell::saveService($service, $data, $actor);
        return redirect()->route('ra.admin.platform-accounts')->with('status', RaResell::SERVICES[$service]['name'].' saved.');
    }

    public function owner(Request $r)
    {
        $actor = $this->superAdmin($r);
        $data = $r->validate(['name' => 'required|string|max:80', 'owner' => 'required|in:shop,platform']);
        abort_unless(array_key_exists($data['name'], RaIntegrationOwners::names()), 404);
        RaIntegrationOwners::set($data['name'], $data['owner'], $actor);
        return redirect()->route('ra.admin.platform-accounts')->with('status', $data['name'].': '.RaIntegrationOwners::LABELS[$data['owner']].'.');
    }

    public function shopIndex(Request $r)
    {
        $shop = $this->shopManager($r);
        return view('ra.services.index', ['services' => RaResell::forShop($shop), 'canManage' => $r->user()->ra_role === 'owner']);
    }

    public function shopToggle(Request $r, string $service)
    {
        $shop = $this->shopManager($r, true);
        $data = $r->validate(['cap' => 'nullable|integer|min:0|max:10000000']);
        $s = RaResell::forShop($shop)[$service] ?? null;
        abort_unless($s, 404);
        $cap = isset($data['cap']) ? min((int) $data['cap'], $s['default_cap']) : null;
        RaResell::setShop($shop, $service, $r->boolean('enabled'), (int) $r->user()->id, $cap, $r->exists('cap'));
        DB::table('ra_audit_logs')->insert(['actor_id' => $r->user()->id, 'ra_shop_id' => $shop, 'action' => 'resell.shop_toggle',
            'details' => json_encode(['service' => $service, 'enabled' => $r->boolean('enabled'), 'cap' => $cap]), 'created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('ra.services')->with('message', $s['name'].($r->boolean('enabled') ? ' is on.' : ' is off.'));
    }
}
