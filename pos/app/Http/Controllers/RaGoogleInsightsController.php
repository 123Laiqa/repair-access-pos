<?php

namespace App\Http\Controllers;

use App\Services\Insights\RaGoogleInsights;
use App\Services\RaGoogleConnect;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/** Website SEO → Search & visitors: Google Analytics and Search Console figures for the shop's own website. */
final class RaGoogleInsightsController extends Controller
{
    private function admin(Request $r): object
    {
        abort_unless(RaGoogleInsights::enabled(), 404);
        return RaSeoSettingsController::admin($r);
    }

    public function index(Request $r, RaGoogleInsights $g)
    {
        $u = $this->admin($r);
        $shop = (int) $u->ra_shop_id;
        $c = RaGoogleInsights::connection($shop);
        $range = array_key_exists((string) $r->query('range'), RaGoogleInsights::RANGES) ? (string) $r->query('range') : 'today';
        $tab = $r->query('tab') === 'countries' ? 'countries' : 'overview';
        $report = null; $choices = null; $error = null;
        if ($c) {
            try {
                if (!$c->ga_property && !$c->sc_site) $choices = $g->choices($c);
                else $report = $g->report($shop, $range);
            } catch (Throwable $e) {
                $error = $e instanceof \RuntimeException ? $e->getMessage() : 'Google could not be reached. Try again shortly.';
            }
            if ($r->query('change')) { try { $choices = $g->choices($c); } catch (Throwable) {} }
        }
        return view('ra.seo.insights', ['c' => $c, 'range' => $range, 'tab' => $tab, 'report' => $report, 'choices' => $choices, 'error' => $error,
            'ranges' => RaGoogleInsights::RANGES, 'owner' => $u->ra_role === 'owner']);
    }

    public function connect(Request $r, RaGoogleInsights $g)
    {
        $u = $this->admin($r);
        abort_unless($u->ra_role === 'owner', 403);
        if (RaGoogleInsights::fake()) {
            $g->connect((int) $u->ra_shop_id, (int) $u->id, null, route('ra.seo.insights.callback'));
            return redirect()->route('ra.seo.insights')->with('message', 'Connected in sample mode. The figures are samples until Repair Access switches on the live Google connection.');
        }
        if (RaGoogleConnect::on()) return RaGoogleConnect::begin($r, 'insights');
        $state = Str::random(40);
        $r->session()->put('ra_google_insights_oauth', ['state' => hash('sha256', $state), 'shop' => (int) $u->ra_shop_id, 'user' => (int) $u->id, 'exp' => now()->addMinutes(15)->timestamp]);
        return redirect()->away($g->authUrl($state, route('ra.seo.insights.callback')));
    }

    public function callback(Request $r, RaGoogleInsights $g)
    {
        $u = $this->admin($r);
        $s = $r->session()->pull('ra_google_insights_oauth');
        $ok = $s && $s['shop'] === (int) $u->ra_shop_id && $s['user'] === (int) $u->id && $s['exp'] > now()->timestamp
            && hash_equals($s['state'], hash('sha256', (string) $r->query('state')));
        if (!$ok) return redirect()->route('ra.seo.insights')->withErrors(['connect' => 'That sign-in link expired. Try connecting again.']);
        if ($r->query('error') || !$r->query('code')) return redirect()->route('ra.seo.insights')->withErrors(['connect' => 'The Google sign-in was cancelled.']);
        try {
            $g->connect((int) $u->ra_shop_id, (int) $u->id, (string) $r->query('code'), route('ra.seo.insights.callback'));
        } catch (Throwable $e) {
            return redirect()->route('ra.seo.insights')->withErrors(['connect' => $e instanceof \RuntimeException ? $e->getMessage() : 'Google could not be reached.']);
        }
        return redirect()->route('ra.seo.insights')->with('message', 'Google connected. Now choose your website below.');
    }

    public function choose(Request $r, RaGoogleInsights $g)
    {
        $u = $this->admin($r);
        abort_unless($u->ra_role === 'owner', 403);
        $d = $r->validate(['property' => 'nullable|string|max:40', 'site' => 'nullable|string|max:255']);
        if (empty($d['property']) && empty($d['site'])) return back()->withErrors(['property' => 'Choose an Analytics property, a Search Console site, or both.']);
        $g->choose((int) $u->ra_shop_id, (int) $u->id, $d['property'] ?? null, $d['site'] ?? null);
        return redirect()->route('ra.seo.insights')->with('message', 'Saved.');
    }

    public function disconnect(Request $r, RaGoogleInsights $g)
    {
        $u = $this->admin($r);
        abort_unless($u->ra_role === 'owner', 403);
        $g->disconnect((int) $u->ra_shop_id, (int) $u->id);
        return redirect()->route('ra.seo.insights')->with('message', 'Google disconnected. The saved sign-in was deleted.');
    }
}
