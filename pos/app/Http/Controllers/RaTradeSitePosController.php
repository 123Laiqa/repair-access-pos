<?php

namespace App\Http\Controllers;

use App\Services\RaWebsiteLive;
use App\Services\TradeSite\{Buyers, Orders, TradeSite};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The POS side of a shop's trade website: who signed up, what they ordered, and the owner's way in to the website's settings. */
final class RaTradeSitePosController extends RaPhoneTradeController
{
    private function mine(Request $r): object
    {
        [$shop, $branches] = $this->who($r);
        $site = TradeSite::forStock($shop) ?? abort(404);
        abort_unless($branches->contains('id', (int) $site->ra_branch_id), 403);
        return $site;
    }

    public function index(Request $r)
    {
        $site = $this->mine($r);
        $buyers = DB::table('ra_trade_site_buyers')->where('ra_trade_site_id', $site->id)->orderByRaw("CASE status WHEN 'waiting' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")->orderByDesc('id')->limit(300)->get();
        return view('ra.phones.trade-website', ['site' => $site, 'buyers' => $buyers, 'known' => $buyers->where('status', 'waiting')->mapWithKeys(fn ($b) => [$b->id => Buyers::known($site, $b)]), 'orders' => Orders::all($site), 'url' => TradeSite::webUrl($site), 'domain' => RaWebsiteLive::domain((int) $site->web_shop_id),
            'left' => $buyers->where('status', 'approved')->where('on_account', 1)->mapWithKeys(fn ($b) => [$b->id => Orders::creditLeft($site, $b)]), 'emails' => Buyers::emails($site)]);
    }

    public function buyer(Request $r, int $id)
    {
        $site = $this->mine($r);
        $d = $r->validate(['do' => 'required|in:approve,declined,suspended,link', 'min' => 'nullable|string|max:20', 'limit' => 'nullable|string|max:20', 'on_account' => 'nullable|boolean', 'customer' => 'nullable|integer']);
        $me = (int) $r->user()->id;
        if ($d['do'] === 'link') return back()->with('trade_link', ['id' => $id, 'url' => Buyers::link($site, $me, $id)]);
        if ($d['do'] === 'approve') { $was = Buyers::find($site, $id)->status; $b = Buyers::approve($site, $me, $id, $d); return back()->with('message', $was === 'approved' ? 'Saved.' : $b->business.' is approved. Their prices are on.'); }
        Buyers::decide($site, $me, $id, $d['do']);
        return back()->with('message', $d['do'] === 'suspended' ? 'Suspended. Prices are hidden from them again.' : 'Turned down. They see no prices.');
    }

    public function order(Request $r, int $id)
    {
        $site = $this->mine($r);
        $d = $r->validate(['do' => 'required|in:packing,sent,paid,unpaid', 'tracking' => 'nullable|string|max:120']);
        Orders::step($site, (int) $r->user()->id, $id, $d['do'], $d['tracking'] ?? null);
        return back()->with('message', 'Saved.');
    }

    /** Opens the website with its owner signed in. */
    public function open(Request $r)
    {
        $u = $r->user();
        $site = TradeSite::forStock((int) $u->ra_shop_id) ?? TradeSite::forWeb((int) $u->ra_shop_id) ?? abort(404);
        abort_unless(TradeSite::owns($site, $u), 403, 'Only the owner can change the trade website.');
        $url = TradeSite::webUrl($site) ?? abort(404);
        DB::table('ra_trade_site_tickets')->where('until', '<', now()->subDay())->delete();
        $t = Str::random(48);
        DB::table('ra_trade_site_tickets')->insert(['ra_trade_site_id' => $site->id, 'user_id' => $u->id, 'hash' => hash('sha256', $t), 'until' => now()->addMinutes(2)]);
        $to = in_array($r->query('to'), ['shop', 'settings'], true) ? '&to='.$r->query('to') : '';
        return redirect()->away($url.'/owner?t='.$t.$to)->header('Referrer-Policy', 'no-referrer');
    }
}
