<?php

namespace App\Http\Controllers;

use App\Services\RaResearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Research: official Meta and TikTok tools. Super Admin at /admin/research; shops at /pos/research with their own keys and accounts. No scraping. */
class RaResearchController extends Controller
{
    public function __construct(private RaResearch $research) {}

    private function rn(Request $r): string
    {
        return $r->is('admin/*', 'admin') ? 'ra.admin.research' : 'ra.research';
    }

    /** Super Admin uses the admin pages only; shop owners and managers use the shop pages only. */
    private function admin(Request $r, bool $manage = false)
    {
        abort_unless(RaResearch::available(), 404);
        $u = $r->user();
        $adminPage = $this->rn($r) === 'ra.admin.research';
        abort_unless($u && RaResearch::canUse($u) && ($u->ra_role === 'super_admin') === $adminPage, 403);
        abort_if($manage && !RaResearch::canManage($u), 403);
        view()->share('rn', $this->rn($r));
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
            'meta' => $this->research->connection($u, 'meta'), 'apps' => ['meta' => RaResearch::app('meta', RaResearch::shopOf($u)), 'tiktok' => RaResearch::app('tiktok', RaResearch::shopOf($u))],
            'shopScope' => RaResearch::shopOf($u) !== null, 'canManage' => RaResearch::canManage($u),
            'callback' => route($this->rn($r).'.meta.callback'),
            'recent' => DB::table('ra_research_log')->where('user_id', $u->id)->where(fn ($q) => RaResearch::shopOf($u) === null ? $q->whereNull('ra_shop_id') : $q->where('ra_shop_id', RaResearch::shopOf($u)))->orderByDesc('id')->limit(10)->get()]);
    }

    public function saveApp(Request $r, string $provider)
    {
        $u = $this->admin($r, true);
        $d = $r->validate(['client_id' => 'required|string|max:120', 'client_secret' => 'nullable|string|max:200']);
        $this->research->saveApp($u, $provider, $d['client_id'], $d['client_secret'] ?? null);
        return back()->with('status', RaResearch::PROVIDERS[$provider] . ' app saved.');
    }

    public function connectMeta(Request $r)
    {
        $u = $this->admin($r, true);
        $state = Str::random(40);
        $r->session()->put('ra_research_state', $state);
        return redirect()->away($this->research->metaLoginUrl($u, route($this->rn($r).'.meta.callback'), $state));
    }

    public function metaCallback(Request $r)
    {
        $u = $this->admin($r, true);
        $state = (string) $r->session()->pull('ra_research_state', '');
        abort_unless($state !== '' && hash_equals($state, (string) $r->query('state')), 403);
        if (!$r->filled('code')) return redirect()->route($this->rn($r))->withErrors(['meta' => 'Facebook sign-in was cancelled.']);
        $c = $this->research->metaFinish($u, (string) $r->query('code'), route($this->rn($r).'.meta.callback'));
        return redirect()->route($this->rn($r))->with('status', 'Connected as ' . $c->account_name . ($c->ig_business_id ? ' with an Instagram business account.' : '. No Instagram business account was found on your Pages.'));
    }

    public function disconnect(Request $r, string $provider)
    {
        $u = $this->admin($r, true);
        $this->research->disconnect($u, $provider);
        return back()->with('status', 'Disconnected.');
    }
}
