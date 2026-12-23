<?php

namespace App\Http\Controllers;

use App\Services\Customers\RaCustomerSources as Sources;
use App\Services\Platform\RaAuditTrail;
use App\Services\RaSearchIndex;
use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Every page on one screen, the "how did they find us" list, and Super Admin's activity log. */
class RaAllPagesController extends Controller
{
    private function shop(Request $r, array $roles): int
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, $roles, true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        abort_unless(RaShopFeatures::allows((int) $u->ra_shop_id, 'all-pages'), 403);
        return (int) $u->ra_shop_id;
    }

    private function admin(Request $r): void
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
    }

    public function pages(Request $r)
    {
        $this->shop($r, ['owner', 'manager', 'cashier', 'technician']);
        return $this->show($r);
    }

    public function adminPages(Request $r)
    {
        $this->admin($r);
        return $this->show($r);
    }

    private function show(Request $r)
    {
        $here = parse_url($r->url(), PHP_URL_PATH);
        $groups = RaSearchIndex::pages($r->user(), $here);
        return view('ra.all-pages.index', ['groups' => $groups, 'count' => $groups->sum(fn ($g) => count($g))]);
    }

    public function sources(Request $r)
    {
        $shop = $this->shop($r, ['owner', 'manager']);
        return view('ra.all-pages.sources', ['rows' => Sources::list($shop)]);
    }

    public function addSource(Request $r)
    {
        $shop = $this->shop($r, ['owner', 'manager']);
        $d = $r->validate(['name' => 'required|string|max:60']);
        Sources::add($shop, trim($d['name']));
        $this->log($r, $shop, 'customer_source.added', ['name' => trim($d['name'])]);
        return redirect()->route('ra.customer-sources')->with('message', 'Answer added.');
    }

    public function saveSource(Request $r, string $key)
    {
        $shop = $this->shop($r, ['owner', 'manager']);
        $d = $r->validate(['name' => 'required|string|max:60', 'show' => 'nullable|boolean']);
        Sources::save($shop, $key, trim($d['name']), !$r->boolean('show'));
        $this->log($r, $shop, 'customer_source.changed', ['source' => $key, 'name' => trim($d['name']), 'shown' => $r->boolean('show')]);
        return redirect()->route('ra.customer-sources')->with('message', 'Saved.');
    }

    private function log(Request $r, int $shop, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $r->user()->id, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function activity(Request $r)
    {
        $this->admin($r);
        $f = $r->validate(['shop' => ['nullable', 'regex:/^(\d{1,18}|platform)$/D'], 'q' => 'nullable|string|max:60', 'person' => 'nullable|string|max:60', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        return view('ra.all-pages.activity', RaAuditTrail::page($f) + ['f' => $f, 'shops' => DB::table('ra_shops')->orderBy('name')->get(['id', 'name'])]);
    }
}
