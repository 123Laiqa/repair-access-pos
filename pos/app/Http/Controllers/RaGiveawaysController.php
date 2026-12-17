<?php

namespace App\Http\Controllers;

use App\Services\RaGiveaways as G;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Giveaways manager for the shop owner, and the public entry page (17 Dec brief, item 10). */
class RaGiveawaysController extends Controller
{
    private function owner(Request $r): int
    {
        abort_unless(G::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active' && $u->ra_shop_id, 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $u->ra_shop_id;
    }

    private function rules(): array
    {
        $max = (int) config('ra_giveaways.max_winners', 50);
        return ['title' => 'required|string|max:120', 'prizes' => 'required|string|max:2000',
            'local_winners' => "required|integer|min:0|max:$max", 'uk_winners' => "required|integer|min:0|max:$max",
            'local_areas' => 'nullable|string|max:255', 'eligibility' => 'nullable|string|max:600', 'min_age' => 'nullable|integer|min:13|max:25',
            'pickup_rule' => 'nullable|string|max:400', 'starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at'];
    }

    private function shopName(int $shop): string
    {
        return (string) DB::table('ra_shops')->where('id', $shop)->value('name');
    }

    public function index(Request $r)
    {
        $shop = $this->owner($r);
        return view('ra.giveaways.index', ['giveaways' => G::forShop($shop), 'suggestedArea' => G::suggestedArea($shop)]);
    }

    public function store(Request $r)
    {
        $shop = $this->owner($r);
        $id = G::save($shop, null, $r->validate($this->rules()), (int) $r->user()->id);
        return redirect()->route('ra.giveaways.show', $id)->with('message', 'Giveaway saved as a draft. Check the terms below, then open it for entries when you are ready.');
    }

    public function show(Request $r, int $giveaway)
    {
        $shop = $this->owner($r);
        $g = G::find($shop, $giveaway);
        return view('ra.giveaways.show', ['g' => $g, 'terms' => $g->terms_snapshot ?: G::terms($g, $this->shopName($shop)), 'counts' => G::counts($g),
            'draw' => DB::table('ra_giveaway_draws')->where('ra_giveaway_id', $g->id)->first(), 'winners' => G::winners($g),
            'publicUrl' => \App\Support\RaPortalHosts::customerLinkUrl('giveaway/'.$g->public_token, route('ra.giveaways.public', $g->public_token))]);
    }

    public function update(Request $r, int $giveaway)
    {
        $shop = $this->owner($r);
        G::save($shop, $giveaway, $r->validate($this->rules()), (int) $r->user()->id);
        return redirect()->route('ra.giveaways.show', $giveaway)->with('message', 'Draft updated.');
    }

    public function open(Request $r, int $giveaway)
    {
        $shop = $this->owner($r);
        G::open($shop, $giveaway, $this->shopName($shop));
        return redirect()->route('ra.giveaways.show', $giveaway)->with('message', 'Open for entries. Share the entry page link yourself when you are ready; nothing has been posted for you.');
    }

    public function close(Request $r, int $giveaway)
    {
        G::close($this->owner($r), $giveaway);
        return redirect()->route('ra.giveaways.show', $giveaway)->with('message', 'Closed. No more entries are taken.');
    }

    public function draw(Request $r, int $giveaway)
    {
        $shop = $this->owner($r);
        $r->validate(['confirm' => 'accepted']);
        G::draw($shop, $giveaway, (int) $r->user()->id);
        return redirect()->route('ra.giveaways.show', $giveaway)->with('message', 'Winners drawn. Nobody has been contacted yet.');
    }

    public function clearEntries(Request $r, int $giveaway)
    {
        $shop = $this->owner($r);
        $r->validate(['confirm' => 'accepted']);
        $n = G::clearEntries($shop, $giveaway);
        return redirect()->route('ra.giveaways.show', $giveaway)->with('message', "Removed {$n} entries that did not win.");
    }

    public function publicPage(string $token)
    {
        abort_unless(G::available(), 404);
        $g = G::byToken($token);
        abort_unless($g, 404);
        return response()->view('ra.giveaways.public', ['g' => $g, 'shopName' => $this->shopName((int) $g->ra_shop_id), 'entered' => session('ra_giveaway_entered') === $g->id])
            ->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function enter(Request $r, string $token)
    {
        abort_unless(G::available(), 404);
        $g = G::byToken($token);
        abort_unless($g && $g->status === 'open', 404);
        if (filled($r->input('website'))) return redirect()->route('ra.giveaways.public', $token); // simple bot trap
        $rules = ['name' => 'required|string|min:2|max:80', 'email' => 'required|email|max:190', 'postcode' => 'required|string|max:10',
            'agree_terms' => 'accepted', 'filming_ok' => 'nullable|boolean'];
        if ($g->min_age) $rules['age_ok'] = 'accepted';
        G::enter($g, $r->validate($rules));
        // Same answer whether or not that email had already entered, so the page reveals nobody's entry.
        return redirect()->route('ra.giveaways.public', $token)->with('ra_giveaway_entered', $g->id);
    }
}
