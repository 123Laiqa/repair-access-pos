<?php

namespace App\Http\Controllers;

use App\Services\RaCustomerRecords;
use App\Services\WhatsApp\RaWhatsAppPromos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp offers (RA_WHATSAPP_PROMOS, off). Owners and managers draft; only the owner approves a send.
 * The public stop page lets a customer stop offers on one channel without signing in.
 */
class RaWhatsAppPromosController extends Controller
{
    private function shop(Request $r, array $roles = ['owner', 'manager']): int
    {
        abort_unless(RaWhatsAppPromos::enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, $roles, true), 403);
        return (int) $u->ra_shop_id;
    }

    private function giveaways(int $shop)
    {
        return Schema::hasTable('ra_giveaways') ? DB::table('ra_giveaways')->where('ra_shop_id', $shop)->where('status', 'open')->orderByDesc('id')->get(['id', 'title']) : collect();
    }

    public function index(Request $r)
    {
        $shop = $this->shop($r);
        return view('ra.whatsapp.promos', ['promos' => RaWhatsAppPromos::forShop($shop), 'audience' => count(RaWhatsAppPromos::audience($shop)),
            'giveaways' => $this->giveaways($shop), 'kinds' => RaWhatsAppPromos::KINDS]);
    }

    public function store(Request $r)
    {
        $shop = $this->shop($r);
        $id = RaWhatsAppPromos::save($shop, (int) $r->user()->id, $r->only(['kind', 'title', 'offer', 'discount_code', 'ra_giveaway_id']));
        return redirect()->route('ra.whatsapp.promos.show', $id)->with('status', 'Draft saved. The owner approves it before anything is sent.');
    }

    public function show(Request $r, int $promo)
    {
        $shop = $this->shop($r);
        $p = RaWhatsAppPromos::find($shop, $promo);
        $recipients = DB::table('ra_whatsapp_promo_recipients as x')->leftJoin('ra_customers as c', 'c.id', '=', 'x.ra_customer_id')
            ->where('x.ra_whatsapp_promo_id', $p->id)->orderBy('x.id')->limit(500)->get(['x.*', 'c.name']);
        return view('ra.whatsapp.promo', ['p' => $p, 'preview' => RaWhatsAppPromos::preview($shop, $p), 'recipients' => $recipients,
            'isOwner' => $r->user()->ra_role === 'owner', 'giveaways' => $this->giveaways($shop), 'kinds' => RaWhatsAppPromos::KINDS]);
    }

    public function update(Request $r, int $promo)
    {
        $shop = $this->shop($r);
        RaWhatsAppPromos::save($shop, (int) $r->user()->id, $r->only(['kind', 'title', 'offer', 'discount_code', 'ra_giveaway_id']), $promo);
        return back()->with('status', 'Draft updated.');
    }

    public function approve(Request $r, int $promo)
    {
        $shop = $this->shop($r, ['owner']);
        $r->validate(['hash' => 'required|string|size:64', 'confirm' => 'accepted'], ['confirm.accepted' => 'Tick the box to confirm you approve this send.']);
        $p = RaWhatsAppPromos::approve($shop, (int) $r->user()->id, $promo, (string) $r->input('hash'));
        return back()->with('status', "Approved. Sending to {$p->audience} customers who agreed to WhatsApp offers.");
    }

    public function cancel(Request $r, int $promo)
    {
        $shop = $this->shop($r);
        RaWhatsAppPromos::cancel($shop, (int) $r->user()->id, $promo);
        return back()->with('status', 'Promotion cancelled. Nothing more will be sent.');
    }

    /** Public stop link from a marketing message. GET shows a button; POST records the withdrawal. */
    public function stop(Request $r, int $customer, string $channel, string $sig)
    {
        $c = DB::table('ra_customers')->where('id', $customer)->first(['id', 'ra_shop_id']);
        $field = RaCustomerRecords::SHORT[$channel] ?? null;
        abort_unless($c && $field && hash_equals(RaCustomerRecords::stopSig((int) $c->ra_shop_id, $customer, $channel), $sig), 404);
        $shopName = (string) DB::table('ra_shops')->where('id', $c->ra_shop_id)->value('name');
        $done = false;
        if ($r->isMethod('post')) {
            app(RaCustomerRecords::class)->withdrawMarketing((int) $c->ra_shop_id, $customer, $field, 'stop_link');
            $done = true;
        }
        return response()->view('ra.whatsapp.stop', ['shopName' => $shopName, 'label' => ['whatsapp' => 'WhatsApp', 'sms' => 'text', 'email' => 'email'][$channel], 'done' => $done])
            ->header('Cache-Control', 'no-store, private');
    }
}
