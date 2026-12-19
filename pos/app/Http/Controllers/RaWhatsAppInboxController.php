<?php

namespace App\Http\Controllers;

use App\Services\WhatsApp\RaWhatsAppNumbers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The shop's WhatsApp: connect its own number (owner) and answer customers' replies (owner, manager, cashier). */
class RaWhatsAppInboxController extends Controller
{
    private function shop(Request $r, array $roles = ['owner', 'manager', 'cashier']): int
    {
        abort_unless(RaWhatsAppNumbers::enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, $roles, true), 403);
        return (int) $u->ra_shop_id;
    }

    public function index(Request $r)
    {
        $shop = $this->shop($r);
        return view('ra.whatsapp.inbox', ['number' => RaWhatsAppNumbers::number($shop), 'threads' => RaWhatsAppNumbers::threads($shop),
            'usage' => RaWhatsAppNumbers::usage($shop), 'signup' => RaWhatsAppNumbers::signupConfig(), 'isOwner' => $r->user()->ra_role === 'owner']);
    }

    public function thread(Request $r, string $phone)
    {
        $shop = $this->shop($r);
        abort_unless(preg_match('/^\+\d{8,15}$/', $phone), 404);
        $messages = DB::table('ra_whatsapp_messages')->where('ra_shop_id', $shop)->where('phone_e164', $phone)->orderBy('id')->limit(500)->get();
        abort_if($messages->isEmpty(), 404);
        DB::table('ra_whatsapp_messages')->where('ra_shop_id', $shop)->where('phone_e164', $phone)->where('direction', 'in')->whereNull('read_at')->update(['read_at' => now()]);
        $lastIn = $messages->where('direction', 'in')->max('created_at');
        $customer = $messages->pluck('ra_customer_id')->filter()->last();
        return view('ra.whatsapp.thread', ['phone' => $phone, 'messages' => $messages, 'usage' => RaWhatsAppNumbers::usage($shop),
            'canReply' => $lastIn && now()->subHours(24)->lessThan($lastIn) && RaWhatsAppNumbers::number($shop),
            'name' => $customer ? DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customer)->value('name') : null]);
    }

    public function reply(Request $r, string $phone)
    {
        $shop = $this->shop($r);
        abort_unless(preg_match('/^\+\d{8,15}$/', $phone), 404);
        $d = $r->validate(['body' => 'required|string|max:4096']);
        $m = RaWhatsAppNumbers::reply($shop, (int) $r->user()->id, $phone, $d['body']);
        return redirect()->route('ra.whatsapp.thread', $phone)->with($m->status === 'sent' ? 'status' : 'error', $m->status === 'sent' ? 'Reply sent.' : 'WhatsApp did not send the reply: '.$m->error);
    }

    public function connect(Request $r)
    {
        $shop = $this->shop($r, ['owner']);
        $d = $r->validate(['code' => 'required|string|max:1000', 'waba_id' => 'required|string|max:40', 'phone_number_id' => 'required|string|max:40']);
        RaWhatsAppNumbers::connect($shop, (int) $r->user()->id, $d['code'], $d['waba_id'], $d['phone_number_id']);
        return redirect()->route('ra.whatsapp')->with('status', 'Your WhatsApp number is connected.');
    }

    public function disconnect(Request $r)
    {
        $shop = $this->shop($r, ['owner']);
        RaWhatsAppNumbers::disconnect($shop, (int) $r->user()->id);
        return redirect()->route('ra.whatsapp')->with('status', 'Your WhatsApp number is disconnected. Repair updates use Repair Access\'s number again.');
    }
}
