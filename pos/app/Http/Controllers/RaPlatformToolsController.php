<?php

namespace App\Http\Controllers;

use App\Services\Platform\{RaCustomerMerge, RaEmailReports, RaWebhooks};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\Rule;

/** Competitor gaps batch 5: merge duplicate customers, webhooks, owner API keys and email reports. */
class RaPlatformToolsController extends Controller
{
    /** Same scopes the Super Admin can issue (W128); each key carries one scope. */
    public const API_SCOPES = ['branches:read' => 'Read branches', 'catalogue:read' => 'Read repair prices and products',
        'bookings:read' => 'Read booking status', 'bookings:write' => 'Create bookings'];

    private function staff(Request $r, array $roles): int
    {
        $u = $r->user();
        abort_unless($u && in_array($u->ra_role, $roles, true) && $u->ra_status === 'active' && $u->ra_shop_id, 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $u->ra_shop_id;
    }

    private function mergeShop(Request $r): int { abort_unless(RaCustomerMerge::available(), 403); return $this->staff($r, ['owner', 'manager']); }
    private function ownerShop(Request $r): int
    {
        abort_unless(RaWebhooks::available() || $this->apiKeysOn() || config('ra_platform_tools.integrations_directory'), 403);
        return $this->staff($r, ['owner']);
    }
    /** Key scopes on offer: the fixed ones, plus Zapier when it is switched on (batch 13). */
    private function scopes(): array
    {
        return self::API_SCOPES + (RaZapierApiController::available() ? RaZapierApiController::SCOPES : []);
    }

    private function apiKeysOn(): bool { return (bool) config('ra_platform_tools.api_keys_enabled') && Schema::hasTable('ra_api_clients'); }

    // Merge duplicate customers

    public function duplicates(Request $r)
    {
        $shop = $this->mergeShop($r);
        $recent = DB::table('ra_customer_merges as m')->leftJoin('users as u', 'u.id', '=', 'm.actor_id')->leftJoin('ra_customers as c', 'c.id', '=', 'm.keeper_id')
            ->where('m.ra_shop_id', $shop)->orderByDesc('m.id')->limit(20)->get(['m.*', 'u.name as actor', 'c.name as keeper_name']);
        return view('ra.platform.duplicates', ['groups' => RaCustomerMerge::duplicates($shop), 'recent' => $recent]);
    }

    public function mergePreview(Request $r)
    {
        $shop = $this->mergeShop($r);
        $d = $r->validate(['keep' => 'required|integer|min:1', 'merge' => 'required|integer|min:1']);
        return view('ra.platform.merge', RaCustomerMerge::preview($shop, (int) $d['keep'], (int) $d['merge']));
    }

    public function merge(Request $r)
    {
        $shop = $this->mergeShop($r);
        $d = $r->validate(['keep' => 'required|integer|min:1', 'merge' => 'required|integer|min:1', 'confirm' => 'accepted']);
        RaCustomerMerge::merge($shop, (int) $d['keep'], (int) $d['merge'], (int) $r->user()->id);
        return redirect()->route('ra.customers.duplicates')->with('message', "Customer #{$d['merge']} was merged into #{$d['keep']}.");
    }

    // Webhooks and API keys

    public function integrations(Request $r)
    {
        $shop = $this->ownerShop($r);
        $hooks = RaWebhooks::available();
        return view('ra.platform.integrations', [
            'hooks' => $hooks, 'apiKeys' => $this->apiKeysOn(), 'directory' => config('ra_platform_tools.integrations_directory') ? \App\Support\RaIntegrationsDirectory::groups($shop) : [], 'events' => RaWebhooks::EVENTS, 'scopes' => $this->scopes(),
            'endpoints' => $hooks ? DB::table('ra_webhook_endpoints')->where('ra_shop_id', $shop)->orderByDesc('id')->get() : collect(),
            'deliveries' => $hooks ? DB::table('ra_webhook_deliveries')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(30)->get() : collect(),
            'keys' => $this->apiKeysOn() ? DB::table('ra_api_clients')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(100)->get() : collect(),
        ]);
    }

    private function hookShop(Request $r): int { abort_unless(RaWebhooks::available(), 403); return $this->staff($r, ['owner']); }

    private function secretPage(string $title, array $items)
    {
        return response()->view('ra.platform.secret', ['title' => $title, 'items' => $items], 201)
            ->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache')->header('Referrer-Policy', 'no-referrer');
    }

    public function addEndpoint(Request $r)
    {
        $shop = $this->hookShop($r);
        $d = $r->validate(['url' => 'required|string|max:500|url:https', 'description' => 'nullable|string|max:120',
            'events' => 'required|array|min:1', 'events.*' => ['required', Rule::in(array_keys(RaWebhooks::EVENTS))],
            'include_customer_details' => 'nullable|boolean']);
        if ($p = RaWebhooks::urlProblem($d['url'])) return back()->withInput()->withErrors(['url' => $p]);
        abort_if(DB::table('ra_webhook_endpoints')->where('ra_shop_id', $shop)->count() >= 10, 422, 'A shop can have up to 10 webhook addresses.');
        $made = RaWebhooks::saveEndpoint($shop, $d, (int) $r->user()->id);
        return $this->secretPage('Webhook signing secret', [['label' => $d['url'], 'secret' => $made['secret']]]);
    }

    public function rotate(Request $r, int $endpoint)
    {
        $shop = $this->hookShop($r);
        $url = DB::table('ra_webhook_endpoints')->where('ra_shop_id', $shop)->where('id', $endpoint)->value('url');
        abort_unless($url, 404);
        return $this->secretPage('New webhook signing secret', [['label' => $url, 'secret' => RaWebhooks::rotateSecret($shop, $endpoint, (int) $r->user()->id)]]);
    }

    public function toggle(Request $r, int $endpoint)
    {
        $shop = $this->hookShop($r);
        $on = (bool) DB::table('ra_webhook_endpoints')->where('ra_shop_id', $shop)->where('id', $endpoint)->value('active');
        RaWebhooks::setActive($shop, $endpoint, !$on, (int) $r->user()->id);
        return redirect()->route('ra.integrations')->with('message', $on ? 'Webhook switched off.' : 'Webhook switched on.');
    }

    public function test(Request $r, int $endpoint)
    {
        $d = RaWebhooks::sendTest($this->hookShop($r), $endpoint, (int) $r->user()->id);
        return redirect()->route('ra.integrations')->with('message', $d->status === 'delivered'
            ? 'Test event delivered (the server answered '.$d->last_status_code.').' : 'Test event failed: '.$d->last_error);
    }

    public function deleteEndpoint(Request $r, int $endpoint)
    {
        $r->validate(['confirm' => 'accepted']);
        RaWebhooks::delete($this->hookShop($r), $endpoint, (int) $r->user()->id);
        return redirect()->route('ra.integrations')->with('message', 'Webhook removed.');
    }

    public function retry(Request $r, int $delivery)
    {
        RaWebhooks::retry($this->hookShop($r), $delivery, (int) $r->user()->id);
        return redirect()->route('ra.integrations')->with('message', 'Delivery queued again.');
    }

    public function issueKey(Request $r)
    {
        abort_unless($this->apiKeysOn(), 403);
        $shop = $this->staff($r, ['owner']);
        $d = $r->validate(['name' => 'required|string|max:100', 'scope' => ['required', Rule::in(array_keys($this->scopes()))]]);
        abort_if(DB::table('ra_api_clients')->where('ra_shop_id', $shop)->whereNull('revoked_at')->count() >= 20, 422, 'Revoke an old key first; a shop can have 20 live keys.');
        $token = 'ra122_'.rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
        $id = DB::transaction(function () use ($shop, $d, $token, $r) {
            $id = DB::table('ra_api_clients')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => null, 'name' => trim($d['name']).' ['.$d['scope'].']',
                'token_hash' => hash('sha256', $token), 'scope' => $d['scope'], 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $r->user()->id, 'action' => 'shop_api_key_issued',
                'details' => json_encode(['client_id' => $id, 'scope' => $d['scope'], 'by' => 'owner']), 'created_at' => now(), 'updated_at' => now()]);
            return $id;
        });
        return $this->secretPage('API key', [['label' => 'Key #'.$id.' ('.$this->scopes()[$d['scope']].')', 'secret' => $token]]);
    }

    public function revokeKey(Request $r, int $key)
    {
        abort_unless($this->apiKeysOn(), 403);
        $shop = $this->staff($r, ['owner']);
        $n = DB::table('ra_api_clients')->where('ra_shop_id', $shop)->where('id', $key)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        abort_unless($n, 404);
        // Zaps that used this key stop at once: remove the webhooks Zapier added with it.
        if (\Illuminate\Support\Facades\Schema::hasColumn('ra_webhook_endpoints', 'api_client_id')) {
            $hooks = DB::table('ra_webhook_endpoints')->where('ra_shop_id', $shop)->where('api_client_id', $key)->pluck('id');
            DB::table('ra_webhook_deliveries')->whereIn('endpoint_id', $hooks)->delete();
            DB::table('ra_webhook_endpoints')->whereIn('id', $hooks)->delete();
        }
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $r->user()->id, 'action' => 'shop_api_key_revoked',
            'details' => json_encode(['client_id' => $key, 'by' => 'owner']), 'created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('ra.integrations')->with('message', 'API key revoked.');
    }

    // Email reports

    public function reports(Request $r)
    {
        abort_unless(RaEmailReports::available(), 403);
        $shop = $this->staff($r, ['owner', 'manager']);
        [$start, $end] = RaEmailReports::period('daily');
        $shopName = (string) DB::table('ra_shops')->where('id', $shop)->value('name');
        return view('ra.platform.reports', [
            'mine' => DB::table('ra_email_report_subscriptions')->where('ra_shop_id', $shop)->where('user_id', $r->user()->id)->where('active', true)->pluck('frequency')->all(),
            'frequencies' => RaEmailReports::FREQUENCIES,
            'others' => $r->user()->ra_role === 'owner' ? DB::table('ra_email_report_subscriptions as s')->join('users as u', 'u.id', '=', 's.user_id')
                ->where('s.ra_shop_id', $shop)->where('s.active', true)->where('s.user_id', '!=', $r->user()->id)->get(['u.name', 's.frequency']) : collect(),
            'sample' => RaEmailReports::text($shopName, 'daily', $start, $end, RaEmailReports::build($shop, $start, $end)),
            'email' => $r->user()->email,
        ]);
    }

    public function saveReports(Request $r)
    {
        abort_unless(RaEmailReports::available(), 403);
        $shop = $this->staff($r, ['owner', 'manager']);
        $d = $r->validate(['frequencies' => 'nullable|array', 'frequencies.*' => [Rule::in(array_keys(RaEmailReports::FREQUENCIES))]]);
        foreach (array_keys(RaEmailReports::FREQUENCIES) as $f) RaEmailReports::subscribe($shop, (int) $r->user()->id, $f, in_array($f, $d['frequencies'] ?? [], true));
        return redirect()->route('ra.email-reports')->with('message', 'Email report choices saved.');
    }
}
