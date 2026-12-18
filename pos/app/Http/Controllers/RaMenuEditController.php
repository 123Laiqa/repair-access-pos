<?php

namespace App\Http\Controllers;

use App\Services\RaFeaturePreferences;
use App\Services\RaMenuPrefs;
use App\Services\RaStarterMenus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** "Edit menu" on the starter sidebar: save the button order, switch a button off, show a hidden one again. Owner only. */
class RaMenuEditController extends Controller
{
    private function owner(Request $r): int
    {
        abort_unless(RaMenuPrefs::canEdit($r->user()), 404);
        return (int) $r->user()->ra_shop_id;
    }

    private function keys(Request $r): array
    {
        return array_column(RaStarterMenus::topItems($r->user(), false), 'key');
    }

    public function order(Request $r)
    {
        $shop = $this->owner($r);
        $d = $r->validate(['keys' => 'required|array|max:40', 'keys.*' => 'string|max:40']);
        $known = $this->keys($r);
        $order = array_values(array_intersect($d['keys'], $known));
        RaMenuPrefs::put($shop, (int) $r->user()->id, ['menu_order' => $order]);
        $this->audit($shop, (int) $r->user()->id, 'menu.reordered', ['order' => $order]);
        return response()->json(['ok' => true]);
    }

    public function off(Request $r, RaFeaturePreferences $prefs)
    {
        $shop = $this->owner($r);
        $key = (string) $r->validate(['key' => 'required|string|max:40'])['key'];
        abort_unless(in_array($key, $this->keys($r), true) && RaMenuPrefs::switchable($key), 422);
        if ($feature = RaMenuPrefs::FEATURE[$key] ?? null) {
            $prefs->apply($shop, (int) $r->user()->id, [$feature => false]);
            $msg = RaMenuPrefs::featureName($key).' is off. Turn it back on in Manage features.';
        } else {
            $p = RaMenuPrefs::get($shop);
            RaMenuPrefs::put($shop, (int) $r->user()->id, ['hidden' => array_merge($p['hidden'], [$key])]);
            $this->audit($shop, (int) $r->user()->id, 'menu.hidden', ['key' => $key]);
            $msg = 'Removed from the menu. Show it again in Manage features.';
        }
        return $r->expectsJson() ? response()->json(['ok' => true, 'message' => $msg]) : back()->with('message', $msg);
    }

    public function show(Request $r)
    {
        $shop = $this->owner($r);
        $key = (string) $r->validate(['key' => 'required|string|max:40'])['key'];
        $p = RaMenuPrefs::get($shop);
        RaMenuPrefs::put($shop, (int) $r->user()->id, ['hidden' => array_values(array_diff($p['hidden'], [$key]))]);
        $this->audit($shop, (int) $r->user()->id, 'menu.shown', ['key' => $key]);
        return back()->with('message', 'Back in the menu.');
    }

    public function reset(Request $r)
    {
        $shop = $this->owner($r);
        RaMenuPrefs::put($shop, (int) $r->user()->id, ['menu_order' => []]);
        $this->audit($shop, (int) $r->user()->id, 'menu.reordered', ['order' => []]);
        return back()->with('message', 'Menu order is back to standard.');
    }

    private function audit(int $shop, int $user, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
