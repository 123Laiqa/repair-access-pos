<?php

namespace App\Http\Controllers;

use App\Services\{RaCustomerLinks, RaRepairPayLinks};
use Illuminate\Http\Request;

/** Customer pages opened from a link: repair tracking, quote approval and pay-by-link. No sign-in. */
class RaPublicRepairLinksController extends Controller
{
    private function page(string $view, array $data, int $status = 200)
    {
        return response()->view($view, $data, $status)->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    private function gone()
    {
        return $this->page('ra.comms.public_gone', [], 404);
    }

    public function track(string $token)
    {
        $link = RaCustomerLinks::resolve($token, 'track');
        return $link ? $this->page('ra.comms.public_track', RaCustomerLinks::page($link)) : $this->gone();
    }

    public function quote(string $token)
    {
        $link = RaCustomerLinks::resolve($token, 'quote');
        if (!$link) return $this->gone();
        return $this->page('ra.comms.public_quote', RaCustomerLinks::page($link) + ['token' => $token, 'linkQuoteId' => (int) $link->ra_repair_quote_version_id]);
    }

    public function decide(Request $r, string $token)
    {
        $link = RaCustomerLinks::resolve($token, 'quote');
        if (!$link) return $this->gone();
        $data = $r->validate(['decision' => 'required|in:approved,rejected', 'note' => 'nullable|string|max:500']);
        $result = RaCustomerLinks::decide($link, $data['decision'], $data['note'] ?? null);
        return $this->page('ra.comms.public_done', ['result' => $result] + RaCustomerLinks::page($link));
    }

    public function pay(string $token)
    {
        $link = RaRepairPayLinks::resolve($token);
        if (!$link) return $this->gone();
        $shop = \DB::table('ra_shops')->where('id', $link->ra_shop_id)->first(['name']);
        return $this->page('ra.comms.public_pay', ['link' => $link, 'shop' => $shop, 'token' => $token, 'methods' => RaRepairPayLinks::extraMethods((int) $link->ra_shop_id)]);
    }

    public function payStart(Request $r, string $token)
    {
        $link = RaRepairPayLinks::resolve($token);
        if (!$link) return $this->gone();
        return redirect()->away(RaRepairPayLinks::start($link, $token, in_array($r->input('method'), ['paypal', 'klarna', 'clearpay'], true) ? $r->input('method') : 'card'));
    }

    public function payDone(string $token)
    {
        $link = RaRepairPayLinks::resolve($token);
        if (!$link) return $this->gone();
        $status = RaRepairPayLinks::confirm($link);
        $shop = \DB::table('ra_shops')->where('id', $link->ra_shop_id)->first(['name']);
        return $this->page('ra.comms.public_pay', ['link' => \DB::table('ra_repair_pay_links')->find($link->id), 'shop' => $shop, 'token' => $token, 'checked' => $status, 'methods' => RaRepairPayLinks::extraMethods((int) $link->ra_shop_id)]);
    }
}
