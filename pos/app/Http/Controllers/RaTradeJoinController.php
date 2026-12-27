<?php

namespace App\Http\Controllers;

use App\Services\Grow\{Grow, TradeJoin as T};
use App\Support\RaDedicatedStorefront;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Trade sign-ups: the form on the shop's own website, and the list in that shop's POS. */
final class RaTradeJoinController extends Controller
{
    private function staff(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && Grow::shop('trade', (int) $u->ra_shop_id), 404);
        abort_unless(Grow::for('trade', $u), 403);
        return $u;
    }

    public function index(Request $r)
    {
        $shop = (int) $this->staff($r)->ra_shop_id;
        $hosts = RaSeoSettingsController::hosts($shop);
        return view('ra.grow.trade', ['s' => T::settings($shop), 'link' => $hosts ? 'https://'.$hosts[0].T::PATH : null,
            'list' => DB::table('ra_trade_signups')->where('ra_shop_id', $shop)->orderByRaw("case status when 'new' then 0 when 'talking' then 1 else 2 end")->orderByDesc('id')->limit(200)->get()]);
    }

    public function settings(Request $r)
    {
        $u = $this->staff($r);
        $d = $r->validate(['on' => 'nullable|boolean', 'url' => 'nullable|string|max:255', 'intro' => 'nullable|string|max:300']);
        T::save($u, $d);
        return redirect()->route('ra.trade-signups')->with('message', !empty($d['on']) ? 'Saved. Your website now shows a Trade customers link.' : 'Saved. Your website shows no trade link.');
    }

    public function decide(Request $r, int $id)
    {
        $u = $this->staff($r);
        $d = $r->validate(['status' => ['required', Rule::in(array_keys(T::STATUS))], 'note' => 'nullable|string|max:500']);
        T::decide($u, $id, $d['status'], $d['note'] ?? null);
        return redirect()->route('ra.trade-signups')->with('message', 'Saved. Nothing was sent to them.');
    }

    // ---- The shop's website ----

    private function shop(Request $r): int
    {
        abort_unless($r->attributes->get(RaDedicatedStorefront::CUSTOMER) === true, 404);
        $shop = RaDedicatedStorefront::shopId($r);
        abort_unless(T::link($shop) === T::PATH, 404);
        return $shop;
    }

    private function page(int $shop, bool $sent, array $in = [], array $bad = [])
    {
        return response()->view('ra.grow.trade_form', ['shop' => (string) DB::table('ra_shops')->where('id', $shop)->value('name'), 'intro' => T::settings($shop)->intro, 'sent' => $sent, 'in' => $in, 'bad' => $bad], $bad ? 422 : 200)
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex')->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    }

    public function form(Request $r)
    {
        return $this->page($this->shop($r), false);
    }

    public function join(Request $r)
    {
        $shop = $this->shop($r);
        if (filled($r->input('website'))) return $this->page($shop, true); // a box people never see
        $v = validator($r->all(), ['company' => 'required|string|min:2|max:160', 'contact' => 'required|string|min:2|max:100', 'email' => 'required|email|max:190', 'phone' => 'required|string|min:7|max:40',
            'address' => 'nullable|string|max:300', 'company_number' => 'nullable|string|max:20', 'vat_number' => 'nullable|string|max:32', 'wants' => 'nullable|array|max:10', 'wants.*' => 'string|max:20',
            'brands' => 'nullable|string|max:200', 'spend' => ['nullable', Rule::in(T::SPEND)], 'get' => ['nullable', Rule::in(T::GET)], 'more' => 'nullable|string|max:1000', 'agree' => 'accepted'],
            ['agree.accepted' => 'Tick the last box so the shop can contact you.'], ['company' => 'business name', 'contact' => 'your name', 'phone' => 'phone number']);
        if ($v->fails()) return $this->page($shop, false, $r->only(['company', 'contact', 'email', 'phone', 'address', 'company_number', 'vat_number', 'wants', 'brands', 'spend', 'get', 'more']), $v->errors()->all());
        T::join($shop, $v->validated());
        return $this->page($shop, true);
    }
}
