<?php

namespace App\Http\Controllers;

use App\Services\RaMobileDesk;
use App\Services\RaMobileStaff;
use App\Services\Spt\RaSptDashboard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The full phone app (RA_MOBILE_FULL_APP): what this shop's app looks like, and its Old dashboard on the phone.
 * Same people, same second switch and same steps to confirm as the web page (RaSptDashboardController). JSON, bearer token.
 */
class RaMobileDeskController extends Controller
{
    /** The Old dashboard's steps the approved app has. Adding and removing products, brands and models stays on the web page. */
    private const ACTIONS = ['order-status', 'device-approve', 'device-reject', 'verify-approve', 'customer-status', 'customer-discount', 'ticket-reply', 'ticket-status', 'broadcast', 'price-set'];

    public function __construct(private RaMobileStaff $mobile, private RaMobileDesk $desk) {}

    private function json(array $body, int $status = 200)
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store');
    }

    private function auth(Request $r): array
    {
        abort_unless($this->mobile->enabled() && config('ra_mobile_staff.full_app'), 404);
        [$u, $s] = $this->mobile->authenticate($r->bearerToken());
        if (!$u) return [null, $this->json($s[1], $s[0])];
        Auth::setUser($u);
        return [$u, null];
    }

    private function owner(Request $r): array
    {
        [$u, $error] = $this->auth($r);
        if ($error) return [null, $error];
        if (!RaSptDashboard::opens((int) $u->ra_shop_id)) return [null, $this->json(['error' => 'no_dashboard', 'message' => 'Your shop does not use this page.'], 404)];
        if (!RaMobileDesk::mayOpen($u)) return [null, $this->json(['error' => 'not_in_role', 'message' => 'Only the owner and managers can open this.'], 403)];
        RaSptDashboard::use((int) $u->ra_shop_id); // the made-up practice copy for our own test shop, or the shop's real one
        return [$u, null];
    }

    /** Reads go through here, so a service that does not answer gives one plain message and no details. */
    private function read(callable $get)
    {
        if (!RaSptDashboard::configured()) return $this->json(['error' => 'not_connected', 'message' => 'Your dashboard is not connected yet.'], 503);
        try {
            return $this->json($get());
        } catch (\RuntimeException|\Illuminate\Http\Client\ConnectionException $e) {
            \Illuminate\Support\Facades\Log::warning('Phone dashboard read failed', ['reason' => mb_substr($e->getMessage(), 0, 60)]);
            return $this->json(['error' => 'no_answer', 'message' => 'Your dashboard did not answer just now. Try again in a minute.'], 503);
        }
    }

    public function setup(Request $r)
    {
        [$u, $error] = $this->auth($r);
        return $error ?? $this->json($this->desk->setup($u));
    }

    public function desk(Request $r)
    {
        [$u, $error] = $this->owner($r);
        return $error ?? $this->read(fn () => $this->desk->everything((int) $u->ra_shop_id));
    }

    public function people(Request $r)
    {
        [, $error] = $this->owner($r);
        if ($error) return $error;
        $d = $r->validate(['q' => 'nullable|string|max:80', 'page' => 'nullable|integer|min:1|max:10000', 'show' => 'nullable|in:approved,pending,not_submitted,suspended']);
        return $this->read(fn () => $this->desk->people($d['q'] ?? '', $d['show'] ?? '', (int) ($d['page'] ?? 1)));
    }

    public function prices(Request $r)
    {
        [, $error] = $this->owner($r);
        if ($error) return $error;
        $d = $r->validate(['brand' => 'nullable|string|max:40', 'device' => 'nullable|string|max:40']);
        return $this->read(fn () => $this->desk->prices($d['brand'] ?? '', $d['device'] ?? ''));
    }

    public function ticket(Request $r, string $id)
    {
        [, $error] = $this->owner($r);
        return $error ?? $this->read(fn () => $this->desk->ticket($id) ?? abort(404));
    }

    public function list(Request $r, string $page)
    {
        [, $error] = $this->owner($r);
        if ($error) return $error;
        abort_unless(in_array($page, RaMobileDesk::LISTS, true), 404);
        $d = $r->validate(['q' => 'nullable|string|max:80', 'page' => 'nullable|integer|min:1|max:10000']);
        return $this->read(fn () => $this->desk->rows($page, $d['q'] ?? '', (int) ($d['page'] ?? 1)));
    }

    public function change(Request $r, string $action, ?string $id = null)
    {
        [$u, $error] = $this->owner($r);
        if ($error) return $error;
        abort_unless(in_array($action, self::ACTIONS, true), 404);
        if (!RaSptDashboard::writesEnabled()) return $this->json(['error' => 'changes_off', 'message' => 'Changes from the app are switched off for now.'], 403);
        $in = array_map(fn ($v) => is_scalar($v) ? (is_bool($v) ? ($v ? '1' : '0') : (string) $v) : null, $r->only(['status', 'reason', 'price_list_id', 'pricing_mode', 'active', 'type', 'value', 'body', 'title', 'message', 'channel', 'price', 'was', 'confirm']));
        if (RaSptDashboard::needsConfirm($action, $in) && ($in['confirm'] ?? '') !== '1') return $this->json(['error' => 'confirm', 'message' => 'Please confirm this first.'], 409);
        try {
            if ($action === 'order-status') $in['user_id'] = $this->desk->buyer((string) $id); // from the order itself, never from the phone
        } catch (\Throwable) {
            return $this->json(['error' => 'no_answer', 'message' => 'Your dashboard did not answer, so nothing was changed. Try again in a minute.'], 503);
        }
        [$ok, $msg] = app(RaSptDashboard::class)->change((int) $u->ra_shop_id, (int) $u->id, $action, (string) $id, $in);
        return $this->json($ok ? ['ok' => true, 'message' => 'Saved'] : ['error' => 'not_saved', 'message' => $msg], $ok ? 200 : 422);
    }
}
