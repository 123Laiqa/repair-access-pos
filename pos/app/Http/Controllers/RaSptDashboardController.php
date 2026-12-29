<?php

namespace App\Http\Controllers;

use App\Services\Spt\RaSptDashboard;
use Illuminate\Http\Request;

/**
 * POS > App dashboard: SPT Manchester's app admin, page for page. Reads are GET. Changes are POST, need
 * RA_SPT_WRITES_ENABLED, an owner or manager of an allowlisted shop, and go through SPT's own API.
 */
class RaSptDashboardController extends Controller
{
    private const ACTIONS = ['order-status', 'device-approve', 'device-reject', 'verify-approve', 'customer-status', 'customer-discount', 'ticket-reply', 'ticket-status', 'broadcast', 'product-edit', 'price-set', 'prices-set',
        'brand-save', 'brand-delete', 'device-save', 'device-delete', 'model-save', 'model-delete', 'product-save', 'product-delete', 'category-save', 'category-delete', 'reorder'];

    public function __construct(private RaSptDashboard $spt) {}

    private function guard(Request $r): void
    {
        $u = $r->user();
        $practice = RaSptDashboard::use((int) ($u?->ra_shop_id));
        abort_unless($practice || RaSptDashboard::enabled(), 404);
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && in_array($u->ra_role, ['owner', 'manager'], true), 403);
        abort_unless(RaSptDashboard::opens((int) $u->ra_shop_id), 404);
        // Copying, syncing and website designs work on the real service only.
        abort_if($practice && $r->routeIs('ra.spt.copy*', 'ra.spt.sync*', 'ra.spt.website*'), 404);
    }

    private function menu(): array
    {
        // Runs of pages in SPT's own order: [group or '', pages].
        $menu = [];
        foreach (RaSptDashboard::PAGES as $k => $p) {
            $g = $p['group'] ?? '';
            if (!$menu || $menu[count($menu) - 1][0] !== $g) $menu[] = [$g, []];
            $menu[count($menu) - 1][1][] = $p + ['key' => $k];
        }
        return $menu;
    }

    public function show(Request $r, string $section = 'dashboard')
    {
        $this->guard($r);
        $page = $section;
        abort_unless(isset(RaSptDashboard::PAGES[$page]), 404);
        $def = RaSptDashboard::PAGES[$page];
        $in = $r->only(array_merge(['q', 'page', 'per_page', 'from', 'to'], array_keys($def['filters'] ?? [])));
        $result = $this->spt->fetch($page, $in);
        $writes = RaSptDashboard::writesEnabled();
        return view('ra.spt.dashboard', ['page' => $page, 'def' => $def, 'result' => $result, 'menu' => $this->menu(), 'in' => $in,
            'pageNo' => max(1, (int) ($in['page'] ?? 1)), 'perPage' => in_array((int) ($in['per_page'] ?? 10), [10, 25, 50, 100], true) ? (int) ($in['per_page'] ?? 10) : 10,
            'configured' => RaSptDashboard::configured(), 'connected' => RaSptDashboard::connected($page), 'writes' => $writes,
            'priceLists' => $writes && in_array('verify', $def['actions'] ?? [], true) ? $this->spt->priceLists() : [],
            'refs' => $writes && in_array($def['crud'] ?? null, ['device', 'model', 'product'], true) && ($result['ok'] ?? false) ? $this->spt->refs() : ['brands' => [], 'devices' => [], 'models' => []]]);
    }

    /** Copy SPT's catalogue, stock, prices and customers into the POS: preview first, owner approves that exact preview. */
    public function copy(Request $r)
    {
        $this->guard($r);
        $shop = (int) $r->user()->ra_shop_id;
        $plan = app(\App\Services\Spt\RaSptImport::class)->saved($shop);
        return view('ra.spt.copy', ['menu' => $this->menu(), 'page' => 'copy-to-pos', 'plan' => $plan, 'summary' => $plan ? \App\Services\Spt\RaSptImport::summary($plan) : null,
            'last' => \App\Services\Spt\RaSptImport::lastCopy($shop), 'owner' => $r->user()->ra_role === 'owner', 'configured' => RaSptDashboard::configured(), 'writes' => RaSptDashboard::writesEnabled()]);
    }

    public function copyStep(Request $r, string $step)
    {
        $this->guard($r);
        $shop = (int) $r->user()->ra_shop_id;
        $import = app(\App\Services\Spt\RaSptImport::class);
        if ($step === 'preview') {
            try { $import->preview($shop); } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('SPT copy preview failed', ['reason' => mb_substr($e->getMessage(), 0, 80)]);
                return back()->with('spt_error', 'SPT did not send everything, so no preview was made. Try again in a minute.');
            }
            return redirect()->route('ra.spt.copy')->with('spt_ok', 'Preview made. Nothing has been copied yet: check it, then approve.');
        }
        abort_unless($r->user()->ra_role === 'owner', 403);
        if ($r->input('confirm') !== '1') return back()->with('spt_error', 'Tick the box to confirm, then try again.');
        [$ok, $msg] = $step === 'apply'
            ? $import->apply($shop, (int) $r->user()->id, (string) $r->input('sha', ''))
            : $import->undo($shop, (int) $r->user()->id);
        return redirect()->route('ra.spt.copy')->with($ok ? 'spt_ok' : 'spt_error', $msg);
    }

    /** POS <-> SPT sync status, "Sync now" and the products that need a decision. */
    public function sync(Request $r)
    {
        $this->guard($r);
        $shop = (int) $r->user()->ra_shop_id;
        $has = \Illuminate\Support\Facades\Schema::hasTable('ra_spt_sync_state');
        $q = fn () => \Illuminate\Support\Facades\DB::table('ra_spt_sync_state')->where('ra_spt_sync_state.ra_shop_id', $shop);
        return view('ra.spt.sync', ['menu' => $this->menu(), 'page' => 'sync', 'configured' => RaSptDashboard::configured(), 'writes' => RaSptDashboard::writesEnabled(),
            'enabled' => \App\Services\Spt\RaSptSync::enabled(), 'linked' => $has ? $q()->count() : 0, 'last' => $has ? $q()->max('synced_at') : null,
            'review' => $has ? $q()->where('ra_spt_sync_state.status', 'review')->join('ra_products as p', 'p.id', '=', 'ra_spt_sync_state.ra_product_id')->orderBy('p.name')->limit(200)->get(['p.id', 'p.sku', 'p.name', 'ra_spt_sync_state.note']) : collect(),
            'failing' => $has ? $q()->where('ra_spt_sync_state.status', 'ok')->where('ra_spt_sync_state.note', 'like', 'Last try failed%')->join('ra_products as p', 'p.id', '=', 'ra_spt_sync_state.ra_product_id')->limit(100)->get(['p.sku', 'p.name', 'ra_spt_sync_state.note']) : collect(),
            'lastRun' => \Illuminate\Support\Facades\DB::table('ra_audit_logs')->where('ra_shop_id', $shop)->where('action', 'spt.sync')->orderByDesc('id')->first()]);
    }

    public function syncStep(Request $r, string $step)
    {
        $this->guard($r);
        abort_unless(\App\Services\Spt\RaSptSync::enabled(), 404);
        $shop = (int) $r->user()->ra_shop_id;
        $sync = app(\App\Services\Spt\RaSptSync::class);
        if ($step === 'decide') {
            $ok = $sync->decide($shop, (int) $r->input('product_id'), (string) $r->input('keep'), (int) $r->user()->id);
            return back()->with($ok ? 'spt_ok' : 'spt_error', $ok ? 'Saved. The next sync copies those values across.' : 'That product could not be updated. Reload and try again.');
        }
        $c = $sync->run($shop, (int) $r->user()->id);
        if (isset($c['skipped'])) return back()->with('spt_error', 'Sync did not run: '.$c['skipped'].'.');
        return back()->with('spt_ok', sprintf('Sync done: %d products checked, %d updated in SPT, %d updated in the POS, %d prices to SPT, %d prices to the POS%s.',
            $c['checked'], $c['to_spt'], $c['to_pos'], $c['prices_to_spt'], $c['prices_to_pos'], $c['failed'] ? ', '.$c['failed'].' to retry' : ''));
    }

    /** How often each part was opened on SPT's own website. */
    public function partViews(Request $r)
    {
        $this->guard($r);
        abort_unless(\App\Services\Spt\RaSptPartViews::available(), 404);
        $in = array_map(fn ($v) => is_string($v) ? mb_substr($v, 0, 100) : '', $r->only(['q', 'category', 'brand', 'from', 'to', 'sort', 'page']));
        return view('ra.spt.part_views', ['menu' => $this->menu(), 'page' => 'part-views', 'configured' => true, 'in' => $in,
            'v' => app(\App\Services\Spt\RaSptPartViews::class)->page((int) $r->user()->ra_shop_id, $in)]);
    }

    /** Website designs: section switches and "Use this design" (one clear warning; the owner confirms). */
    public function website(Request $r)
    {
        $this->guard($r);
        $shop = (int) $r->user()->ra_shop_id;
        abort_unless(\App\Services\Spt\RaSptWebsite::available(), 404);
        $site = app(\App\Services\Spt\RaSptWebsite::class);
        $site->refresh($shop);
        $use = (string) $r->query('use', '');
        return view('ra.spt.website', ['menu' => $this->menu(), 'page' => 'website', 'configured' => RaSptDashboard::configured(),
            'designs' => \App\Services\Spt\RaSptWebsite::DESIGNS, 'sectionNames' => \App\Services\Spt\RaSptWebsite::SECTIONS,
            'sections' => \App\Services\Spt\RaSptWebsite::sections($shop), 'row' => \App\Services\Spt\RaSptWebsite::row($shop),
            'switchOn' => \App\Services\Spt\RaSptWebsite::switchEnabled(), 'owner' => $r->user()->ra_role === 'owner',
            'use' => isset(\App\Services\Spt\RaSptWebsite::DESIGNS[$use]) ? $use : null]);
    }

    public function websiteStep(Request $r, string $step)
    {
        $this->guard($r);
        abort_unless(\App\Services\Spt\RaSptWebsite::available(), 404);
        $shop = (int) $r->user()->ra_shop_id;
        $site = app(\App\Services\Spt\RaSptWebsite::class);
        if ($step === 'sections') {
            $site->saveSections($shop, (int) $r->user()->id, array_values(array_filter((array) $r->input('on', []), 'is_string')));
            return redirect()->route('ra.spt.website')->with('spt_ok', 'Saved. The website shows the change within about 2 minutes.');
        }
        abort_unless($r->user()->ra_role === 'owner', 403);
        $design = (string) $r->input('design', '');
        if ($r->input('confirm') !== '1') {
            return redirect()->route('ra.spt.website', $step === 'switch' ? ['use' => $design] : [])
                ->with('spt_error', 'Please confirm first, then try again.');
        }
        [$ok, $msg] = $site->request($shop, (int) $r->user()->id, $step, $step === 'switch' ? $design : null);
        return redirect()->route('ra.spt.website')->with($ok ? 'spt_ok' : 'spt_error', $msg);
    }

    public function ticket(Request $r, string $id)
    {
        $this->guard($r);
        abort_unless(preg_match('/^[a-f0-9]{24}$/', $id), 404);
        $result = $this->spt->ticket($id);
        return view('ra.spt.ticket', ['result' => $result, 'menu' => $this->menu(), 'page' => 'support-tickets', 'writes' => RaSptDashboard::writesEnabled(),
            'configured' => RaSptDashboard::configured()]);
    }

    public function change(Request $r, string $action, ?string $id = null)
    {
        $this->guard($r);
        abort_unless(RaSptDashboard::writesEnabled(), 404);
        abort_unless(in_array($action, self::ACTIONS, true), 404);
        $in = array_map(fn ($v) => is_scalar($v) ? (string) $v : null, $r->only(['status', 'user_id', 'reason', 'price_list_id', 'pricing_mode', 'active', 'type', 'value', 'body', 'title', 'message', 'confirm',
            'stock', 'name', 'sku', 'version', 'channel', 'price', 'was']));
        if ($action === 'prices-set') {
            $in = ['price' => (array) $r->input('price', []), 'was' => (array) $r->input('was', [])];
            [$ok, $msg] = $this->spt->setPrices((int) $r->user()->ra_shop_id, (int) $r->user()->id, (string) ($id ?? ''), $in, $r->input('confirm') === '1');
            return back()->with($ok ? 'spt_ok' : 'spt_error', $msg);
        }
        // Steps that reach customers or can't be undone in SPT need a tick to confirm.
        if (RaSptDashboard::needsConfirm($action, $in) && ($in['confirm'] ?? '') !== '1') return back()->with('spt_error', 'Tick the box to confirm, then try again.');
        if (preg_match('/^(brand|device|model|product|category)-(save|delete)$|^reorder$/', $action)) {
            $in = array_map(fn ($v) => is_scalar($v) ? (string) $v : null, $r->only(['name', 'description', 'image', 'active', 'brand', 'device', 'model', 'release_year', 'category', 'sku', 'stock', 'confirm', 'confirm_name', 'kind', 'group']));
            $in['categories'] = array_values(array_filter((array) $r->input('categories', []), 'is_string'));
            $in['ids'] = array_values(array_filter((array) $r->input('ids', []), 'is_string'));
            [$ok, $msg] = $this->spt->change((int) $r->user()->ra_shop_id, (int) $r->user()->id, $action, (string) ($id ?? ''), $in);
            if ($r->expectsJson()) return response()->json(['ok' => $ok, 'message' => $msg], $ok ? 200 : 422);
            return back()->with($ok ? 'spt_ok' : 'spt_error', $msg);
        }
        [$ok, $msg] = $this->spt->change((int) $r->user()->ra_shop_id, (int) $r->user()->id, $action, (string) ($id ?? ''), $in);
        return back()->with($ok ? 'spt_ok' : 'spt_error', $msg);
    }
}
