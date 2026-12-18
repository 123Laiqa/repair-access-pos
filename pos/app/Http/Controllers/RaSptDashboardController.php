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
    private const ACTIONS = ['order-status', 'device-approve', 'device-reject', 'verify-approve', 'customer-status', 'customer-discount', 'ticket-reply', 'ticket-status', 'broadcast', 'product-edit', 'price-set'];

    public function __construct(private RaSptDashboard $spt) {}

    private function guard(Request $r): void
    {
        abort_unless(RaSptDashboard::enabled(), 404);
        $u = $r->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && in_array($u->ra_role, ['owner', 'manager'], true), 403);
        abort_unless(in_array((int) $u->ra_shop_id, config('ra_spt.shop_ids', []), true), 404);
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

    public function show(Request $r, string $page = 'dashboard')
    {
        $this->guard($r);
        abort_unless(isset(RaSptDashboard::PAGES[$page]), 404);
        $def = RaSptDashboard::PAGES[$page];
        $in = $r->only(array_merge(['q', 'page', 'per_page', 'from', 'to'], array_keys($def['filters'] ?? [])));
        $result = $this->spt->fetch($page, $in);
        $writes = RaSptDashboard::writesEnabled();
        return view('ra.spt.dashboard', ['page' => $page, 'def' => $def, 'result' => $result, 'menu' => $this->menu(), 'in' => $in,
            'pageNo' => max(1, (int) ($in['page'] ?? 1)), 'perPage' => in_array((int) ($in['per_page'] ?? 10), [10, 25, 50, 100], true) ? (int) ($in['per_page'] ?? 10) : 10,
            'configured' => RaSptDashboard::configured(), 'connected' => RaSptDashboard::connected($page), 'writes' => $writes,
            'priceLists' => $writes && in_array('verify', $def['actions'] ?? [], true) ? $this->spt->priceLists() : []]);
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
        // Steps that reach customers or can't be undone in SPT need a tick to confirm.
        $needsConfirm = ($action === 'order-status' && ($in['status'] ?? '') === 'cancelled') || $action === 'broadcast'
            || ($action === 'customer-status' && ($in['active'] ?? '') === '0') || $action === 'device-reject'
            || ($action === 'price-set' && ($in['channel'] ?? '') === 'app'); // SPT tells app users when App prices change

        if ($needsConfirm && ($in['confirm'] ?? '') !== '1') return back()->with('spt_error', 'Tick the box to confirm, then try again.');
        [$ok, $msg] = $this->spt->change((int) $r->user()->ra_shop_id, (int) $r->user()->id, $action, (string) ($id ?? ''), $in);
        return back()->with($ok ? 'spt_ok' : 'spt_error', $msg);
    }
}
