<?php

namespace App\Http\Controllers;

use App\Services\Insights\RaGoogleInsights;
use App\Services\RaGbpApi;
use App\Services\RaGoogleConnect as G;
use App\Services\RaGoogleDrive;
use App\Services\RaMarketing;
use App\Services\Marketing\AdsShopLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Integrations → Connect with Google. Owner connects; managers can see what is connected. */
final class RaGoogleConnectController extends Controller
{
    private function user(Request $r, bool $owner = false): object
    {
        abort_unless(G::on(), 404);
        $u = RaSeoSettingsController::admin($r);
        abort_if((bool) $u->ra_support_grant_id, 403);
        abort_if($owner && $u->ra_role !== 'owner', 403, 'Only the shop owner can connect Google.');
        return $u;
    }

    public function index(Request $r)
    {
        $u = $this->user($r);
        $shop = (int) $u->ra_shop_id;
        $status = G::status($shop);
        $accounts = null;
        $staged = AdsShopLink::on((int) $u->ra_shop_id);
        $pending = $staged && $u->ra_role === 'owner' ? AdsShopLink::pending($r) : null;
        if (!AdsShopLink::canView($u)) $status['ads'] = ['connected' => false, 'detail' => null, 'problem' => null];
        if ($pending && $r->query('choose') === 'ads') $accounts = $pending['accounts'];
        if (!$staged && $r->query('choose') === 'ads' && $u->ra_role === 'owner' && $status['ads']['connected'] && G::ready('ads')) {
            try {
                $accounts = RaMarketing::adsClient()->accounts($this->ads($shop));
            } catch (Throwable $e) {
                $r->session()->now('google_problem', $this->say($e));
            }
        }
        return view('ra.google-connect.index', ['status' => $status, 'ready' => collect(G::SERVICES)->mapWithKeys(fn ($s) => [$s => G::ready($s)])->all(),
            'isOwner' => $u->ra_role === 'owner', 'accounts' => $accounts, 'current' => !$staged && $accounts ? $this->ads($shop)->account_id : null,
            'stagedAds' => $staged, 'adsPending' => $pending !== null,
            'adsRequest' => $staged && $u->ra_role === 'owner' ? DB::table('ra_ads_agency_requests')->where('ra_shop_id', $shop)->where('status', 'pending')->first() : null,
            'adsVerified' => $staged && ($this->ads($shop)->ads_auth_context ?? null) === 'direct']);
    }

    public function start(Request $r, string $service)
    {
        $this->user($r, true);
        if ($service === 'ads') $r->session()->forget(AdsShopLink::SESSION);
        return G::begin($r, $service, $service === 'drive' ? ['folder' => 'Repair Access POS'] : []);
    }

    /** The one address Google returns to. Needs no sign-in: it only passes the one-time code to the POS address that asked. */
    public function central(Request $r)
    {
        abort_unless(G::on(), 404);
        $host = G::hostFromState($r->query('state'));
        $headers = ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer'];
        if (!$host) return response('This Google sign-in link has expired. Go back to your POS and press Connect again.', 400, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
        $code = $r->query('code');
        $q = ['state' => $r->query('state')] + (is_string($code) && $code !== '' && strlen($code) <= 2048 ? ['code' => $code] : ['error' => 'cancelled']);
        return redirect()->away('https://'.$host.'/pos/google/return?'.http_build_query($q))->withHeaders($headers);
    }

    /** Back on the shop's own POS address: the person who pressed Connect finishes it in the same session. */
    public function finish(Request $r)
    {
        $u = $this->user($r, true);
        $s = G::claim($r);
        if (!$s) return $this->fail('That Google sign-in expired or did not match. Press Connect again.');
        $code = $r->query('code');
        if (!is_string($code) || $code === '') return $this->fail('Google sign-in was cancelled. Nothing was connected.');
        $shop = (int) $u->ra_shop_id;
        $to = G::callbackUrl();
        try {
            switch ($s['service']) {
                case 'drive':
                    $c = app(RaGoogleDrive::class)->finish($u, $code, $to, (string) ($s['folder'] ?? 'Repair Access POS'));
                    return $this->done('Google Drive connected'.($c->account_email ? ' as '.$c->account_email : '').'. Your folder and sheets are ready.');
                case 'insights':
                    return $this->finishInsights($shop, (int) $u->id, $code, $to);
                case 'business':
                    RaGbpApi::connect($shop, (int) $u->id, $code, $to);
                    $this->audit($u, 'gbp.connected');
                    return redirect()->route('ra.seo.google')->with('message', 'Connected to Google. Link each branch to its Google location.');
                default:
                    if (AdsShopLink::on((int) $u->ra_shop_id)) {
                        AdsShopLink::beginSelection($r, $code, $to);
                        return redirect()->route('ra.google-connect', ['choose' => 'ads'])->with('status', 'Choose the advertiser for this shop. No account has changed yet.');
                    }
                    abort_if((RaMarketing::connections($shop)->get('google_ads')->ads_auth_context ?? null) === 'direct', 409);
                    $a = RaMarketing::adsClient()->exchange($code, $to);
                    RaMarketing::storeConnections($shop, (int) $u->id, 'google_ads', ['google_ads' => $a]);
                    RaMarketing::syncAds($shop);
                    if (count($a['accounts'] ?? []) > 1) return redirect()->route('ra.google-connect', ['choose' => 'ads'])->with('status', 'Google Ads connected. You have more than one Ads account, so choose the right one below.');
                    return $this->done($a['account_name'].' connected.');
            }
        } catch (Throwable $e) {
            return $this->fail($this->say($e));
        }
    }

    private function finishInsights(int $shop, int $user, string $code, string $to)
    {
        $g = app(RaGoogleInsights::class);
        $g->connect($shop, $user, $code, $to);
        try {
            // One website and one property: nothing to choose, so finish it for them.
            $c = $g->choices(RaGoogleInsights::connection($shop));
            if (count($c['properties']) <= 1 && count($c['sites']) <= 1 && ($c['properties'] || $c['sites'])) {
                $g->choose($shop, $user, $c['properties'][0]['id'] ?? null, $c['sites'][0]['id'] ?? null);
                return $this->done('Google Analytics and Search Console connected.');
            }
        } catch (Throwable $e) {
            report($e); // the sign-in is saved; the owner picks the website on the next page
        }
        return redirect()->route('ra.seo.insights')->with('message', 'Google connected. Now choose your website below.');
    }

    public function chooseAds(Request $r)
    {
        $u = $this->user($r, true);
        $d = $r->validate(['account' => ['required', 'regex:/^\d{10}$/D']]);
        $shop = (int) $u->ra_shop_id;
        if (AdsShopLink::on((int) $u->ra_shop_id)) {
            abort_unless(G::ready('ads'), 409);
            $r->validate(['request_agency' => 'sometimes|accepted']);
            AdsShopLink::select($r, $d['account'], $r->boolean('request_agency'));
            return $this->done('Advertiser verified and connected. Any requested team access waits for human review.');
        }
        abort_if(($this->ads($shop)->ads_auth_context ?? null) === 'direct', 409);
        abort_unless(G::ready('ads') && ($c = $this->ads($shop)), 409, 'Connect Google Ads first.');
        try {
            $ok = in_array($d['account'], RaMarketing::adsClient()->accounts($c), true); // re-read, so a crafted form cannot pick another account
        } catch (Throwable $e) {
            return $this->fail($this->say($e));
        }
        abort_unless($ok, 422, 'Choose an account from the list.');
        DB::table('ra_marketing_connections')->where('id', $c->id)->update(['account_id' => $d['account'], 'account_name' => RaMarketing::adsAccountName($d['account']), 'last_error' => null, 'updated_at' => now()]);
        $this->audit($u, 'marketing.ads_account_chosen');
        RaMarketing::syncAds($shop);
        return $this->done(RaMarketing::adsAccountName($d['account']).' is now used for your figures.');
    }

    public function withdrawAgency(Request $r)
    {
        $u = $this->user($r, true);
        abort_unless(AdsShopLink::on((int) $u->ra_shop_id), 404);
        AdsShopLink::withdraw((int) $u->ra_shop_id, (int) $u->id);
        return $this->done('Pending team access request withdrawn. No Google permissions have changed.');
    }

    private function ads(int $shop): ?object
    {
        return DB::table('ra_marketing_connections')->where('ra_shop_id', $shop)->where('platform', 'google_ads')->where('status', 'active')->first();
    }

    private function done(string $m) { return redirect()->route('ra.google-connect')->with('status', $m); }

    private function fail(string $m) { return redirect()->route('ra.google-connect')->with('google_problem', $m); }

    /** Our own messages are shown; anything unexpected is reported and shown in general words. */
    private function say(Throwable $e): string
    {
        if (get_class($e) === \RuntimeException::class) return $e->getMessage();
        report($e);
        return 'Google could not be reached. Try again shortly.';
    }

    private function audit(object $u, string $action): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => $action, 'details' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    }
}
