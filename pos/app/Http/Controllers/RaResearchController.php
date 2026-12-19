<?php

namespace App\Http\Controllers;

use App\Services\RaResearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Super Admin → Research: official Meta and TikTok tools, each admin on their own account. No scraping. */
class RaResearchController extends Controller
{
    public function __construct(private RaResearch $research) {}

    private function admin(Request $r)
    {
        abort_unless(RaResearch::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        return $u;
    }

    public function index(Request $r)
    {
        $u = $this->admin($r);
        $d = $r->validate(['tool' => 'nullable|in:meta_ads,ig_hashtag,ig_account,tiktok_ads', 'q' => 'nullable|string|max:100', 'country' => 'nullable|string|size:2']);
        $tool = $d['tool'] ?? 'meta_ads';
        $q = trim((string) ($d['q'] ?? ''));
        $country = strtoupper($d['country'] ?? 'GB');
        $rows = null;
        if ($q !== '') {
            $rows = match ($tool) {
                'meta_ads' => $this->research->metaAds($u, $q, $country),
                'ig_hashtag' => $this->research->instagramHashtag($u, $q),
                'ig_account' => $this->research->instagramAccount($u, $q),
                'tiktok_ads' => $this->research->tiktokAds($u, $q, $country),
            };
        }
        return view('ra.admin.research', ['tool' => $tool, 'q' => $q, 'country' => $country, 'rows' => $rows,
            'meta' => $this->research->connection($u, 'meta'), 'apps' => ['meta' => RaResearch::app('meta'), 'tiktok' => RaResearch::app('tiktok')],
            'recent' => DB::table('ra_research_log')->where('user_id', $u->id)->orderByDesc('id')->limit(10)->get()]);
    }

    public function saveApp(Request $r, string $provider)
    {
        $u = $this->admin($r);
        $d = $r->validate(['client_id' => 'required|string|max:120', 'client_secret' => 'nullable|string|max:200']);
        $this->research->saveApp($u, $provider, $d['client_id'], $d['client_secret'] ?? null);
        return back()->with('status', RaResearch::PROVIDERS[$provider] . ' app saved.');
    }

    public function connectMeta(Request $r)
    {
        $this->admin($r);
        $state = Str::random(40);
        $r->session()->put('ra_research_state', $state);
        return redirect()->away($this->research->metaLoginUrl(route('ra.admin.research.meta.callback'), $state));
    }

    public function metaCallback(Request $r)
    {
        $u = $this->admin($r);
        $state = (string) $r->session()->pull('ra_research_state', '');
        abort_unless($state !== '' && hash_equals($state, (string) $r->query('state')), 403);
        if (!$r->filled('code')) return redirect()->route('ra.admin.research')->withErrors(['meta' => 'Facebook sign-in was cancelled.']);
        $c = $this->research->metaFinish($u, (string) $r->query('code'), route('ra.admin.research.meta.callback'));
        return redirect()->route('ra.admin.research')->with('status', 'Connected as ' . $c->account_name . ($c->ig_business_id ? ' with an Instagram business account.' : '. No Instagram business account was found on your Pages.'));
    }

    public function disconnect(Request $r, string $provider)
    {
        $u = $this->admin($r);
        $this->research->disconnect($u, $provider);
        return back()->with('status', 'Disconnected.');
    }
}
