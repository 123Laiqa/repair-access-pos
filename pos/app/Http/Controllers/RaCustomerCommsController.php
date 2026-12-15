<?php

namespace App\Http\Controllers;

use App\Services\{RaCustomerErasure, RaCustomerLinks, RaRepairPayLinks, RaSms};
use App\Support\RaRepairEvidenceAccess as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB};

/** Staff screens for customer links, SMS updates, pay-by-link and customer erasure (competitor gaps batch 1). */
class RaCustomerCommsController extends Controller
{
    private function owner(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active' && $u->ra_shop_id, 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    public function repair(Request $r, int $id)
    {
        $repair = Access::repair($r, $id);
        $customer = DB::table('ra_customers')->where('id', $repair->ra_customer_id)->first();
        $pref = RaSms::available() ? DB::table('ra_sms_preferences')->where('ra_repair_id', $repair->id)->first() : null;
        $payLinks = RaRepairPayLinks::available() ? DB::table('ra_repair_pay_links')->where('ra_repair_id', $repair->id)
            ->where('ra_shop_id', $repair->ra_shop_id)->orderByDesc('id')->limit(20)->get()
            ->map(function ($l) { $l->url = in_array($l->status, ['open', 'paying'], true) ? route('ra.public.pay', Crypt::decryptString($l->token_encrypted)) : null; return $l; })
            : collect();
        $sms = RaSms::available() ? DB::table('ra_sms_outbox')->where('ra_repair_id', $repair->id)->orderByDesc('id')->limit(10)->get() : collect();
        return view('ra.comms.repair', [
            'repair' => $repair, 'customer' => $customer, 'pref' => $pref, 'payLinks' => $payLinks, 'sms' => $sms,
            'linksOn' => RaCustomerLinks::available(), 'smsOn' => RaSms::available(), 'payOn' => RaRepairPayLinks::available(),
            'trackUrl' => RaCustomerLinks::available() ? RaCustomerLinks::trackingUrl($repair, $r->user()->id) : null,
            'smsPhone' => RaSms::e164($customer->phone ?? null), 'smsSettings' => RaSms::available() ? RaSms::settings((int) $repair->ra_shop_id) : null,
        ]);
    }

    public function quoteLink(Request $r, int $id)
    {
        $repair = Access::repair($r, $id);
        $url = RaCustomerLinks::quoteUrl($repair, $r->user()->id);
        return back()->with('quote_url', $url)->with('message', 'Quote approval link ready. Send it to the customer.');
    }

    public function revokeTrack(Request $r, int $id)
    {
        $repair = Access::repair($r, $id);
        abort_unless(in_array($r->user()->ra_role, ['owner', 'manager'], true), 403);
        RaCustomerLinks::revoke($repair, 'track');
        return back()->with('message', 'The old tracking link no longer works. A new one is shown below.');
    }

    public function smsConsent(Request $r, int $id)
    {
        $repair = Access::repair($r, $id);
        abort_unless(RaSms::available(), 403, 'SMS is switched off.');
        $data = $r->validate(['enabled' => 'required|boolean', 'consent' => 'required_if:enabled,1|accepted_if:enabled,1']);
        $customer = DB::table('ra_customers')->where('id', $repair->ra_customer_id)->where('ra_shop_id', $repair->ra_shop_id)->first();
        $phone = RaSms::e164($customer->phone ?? null);
        abort_if($data['enabled'] && !$phone, 422, 'Add a valid mobile number to the customer first.');
        DB::transaction(function () use ($repair, $customer, $phone, $data, $r) {
            $latest = (int) DB::table('ra_repair_events')->where('ra_repair_id', $repair->id)->max('id');
            $existing = DB::table('ra_sms_preferences')->where('ra_repair_id', $repair->id)->lockForUpdate()->first();
            $values = ['ra_shop_id' => $repair->ra_shop_id, 'ra_branch_id' => $repair->ra_branch_id, 'ra_customer_id' => $customer->id,
                'phone_e164' => $phone, 'enabled' => (bool) $data['enabled'], 'updated_by' => $r->user()->id, 'updated_at' => now()];
            // Only changes after consent are texted.
            if (!$existing) DB::table('ra_sms_preferences')->insert($values + ['ra_repair_id' => $repair->id, 'last_event_id' => $latest, 'created_at' => now()]);
            else DB::table('ra_sms_preferences')->where('id', $existing->id)->update($values + (!$existing->enabled && $data['enabled'] ? ['last_event_id' => $latest] : []));
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $repair->ra_shop_id, 'actor_id' => $r->user()->id, 'action' => 'repair.sms_consent',
                'details' => json_encode(['repair_id' => $repair->id, 'enabled' => (bool) $data['enabled']]), 'created_at' => now(), 'updated_at' => now()]);
        }, 3);
        return back()->with('message', $data['enabled'] ? 'The customer will get a text when this repair’s status changes.' : 'Text updates stopped for this repair.');
    }

    public function payLink(Request $r, int $id)
    {
        $repair = Access::repair($r, $id);
        $data = $r->validate(['purpose' => 'required|in:deposit,balance', 'amount' => 'required|numeric|min:1|max:10000', 'description' => 'nullable|string|max:200']);
        $url = RaRepairPayLinks::create($repair, $data['purpose'], (int) round($data['amount'] * 100), (string) ($data['description'] ?? ''), $r->user()->id);
        return back()->with('pay_url', $url)->with('message', 'Payment link ready. Send it to the customer.');
    }

    public function payCancel(Request $r, int $id, int $link)
    {
        $repair = Access::repair($r, $id);
        RaRepairPayLinks::cancel($repair, $link, $r->user()->id);
        return back()->with('message', 'Payment link cancelled.');
    }

    public function payCheck(Request $r, int $id, int $link)
    {
        $repair = Access::repair($r, $id);
        $row = DB::table('ra_repair_pay_links')->where('id', $link)->where('ra_repair_id', $repair->id)->where('ra_shop_id', $repair->ra_shop_id)->first();
        abort_unless($row, 404);
        $status = RaRepairPayLinks::confirm($row);
        return back()->with('message', match ($status) {
            'paid' => 'Paid.', 'review' => 'The amount paid doesn’t match the link. Check the payment account before handing over.',
            default => 'Not paid yet.' });
    }

    public function smsSettings(Request $r)
    {
        $u = $this->owner($r);
        abort_unless(RaSms::available(), 403, 'SMS is switched off.');
        $shop = (int) $u->ra_shop_id;
        if ($r->isMethod('post')) {
            $wa = \App\Services\WhatsApp\RaWhatsApp::available();
            $data = $r->validate(['enabled' => 'required|boolean', 'repair_updates' => 'required|boolean', 'include_tracking_link' => 'required|boolean']
                + ($wa ? ['channel' => 'required|in:sms,whatsapp', 'whatsapp_fallback_sms' => 'required|boolean'] : []));
            DB::table('ra_sms_settings')->updateOrInsert(['ra_shop_id' => $shop], $data + ['updated_by' => $u->id, 'updated_at' => now(), 'created_at' => now()]);
            return back()->with('message', 'Text message settings saved.');
        }
        return view('ra.comms.sms', ['settings' => RaSms::settings($shop), 'balance' => RaSms::balance($shop),
            'ledger' => DB::table('ra_sms_credit_ledger')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(30)->get(),
            'bundles' => DB::table('ra_sms_bundles')->where('active', true)->orderBy('credits')->get(), 'provider' => RaSms::provider()->name(),
            'whatsapp' => \App\Services\WhatsApp\RaWhatsApp::available(), 'whatsappTest' => config('ra_whatsapp.provider') !== 'meta']);
    }

    public function erasePreview(Request $r, int $customer)
    {
        $u = $this->owner($r);
        abort_unless(RaCustomerErasure::available(), 403, 'Customer erasure is switched off.');
        return view('ra.comms.erase', RaCustomerErasure::preview((int) $u->ra_shop_id, $customer));
    }

    public function erase(Request $r, int $customer)
    {
        $u = $this->owner($r);
        abort_unless(RaCustomerErasure::available(), 403, 'Customer erasure is switched off.');
        $data = $r->validate(['request_reference' => 'required|string|min:3|max:120', 'request_received_on' => 'required|date|before_or_equal:today',
            'confirm' => 'required|in:ERASE']);
        RaCustomerErasure::erase((int) $u->ra_shop_id, $customer, $u->id, $data['request_reference'], $data['request_received_on']);
        return redirect()->route('ra.customers.erase', $customer)->with('message', 'Customer erased. The record of this request is kept.');
    }

    // Super Admin: SMS bundles and credits.
    private function admin(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        return $u;
    }

    public function adminSms(Request $r)
    {
        $this->admin($r);
        abort_unless(RaSms::available(), 403, 'SMS is switched off.');
        $shops = DB::table('ra_shops')->where('status', 'approved')->orderBy('name')->get(['id', 'name'])
            ->map(function ($s) { $s->balance = RaSms::balance((int) $s->id); return $s; });
        return view('ra.comms.admin_sms', ['bundles' => DB::table('ra_sms_bundles')->orderBy('credits')->get(), 'shops' => $shops,
            'provider' => RaSms::provider()->name()]);
    }

    public function adminBundle(Request $r)
    {
        $this->admin($r);
        $data = $r->validate(['name' => 'required|string|max:80', 'credits' => 'required|integer|min:1|max:1000000', 'price' => 'required|numeric|min:0|max:100000']);
        DB::table('ra_sms_bundles')->insert(['name' => $data['name'], 'credits' => $data['credits'], 'price_pence' => (int) round($data['price'] * 100),
            'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Bundle added.');
    }

    public function adminBundleToggle(Request $r, int $bundle)
    {
        $this->admin($r);
        DB::table('ra_sms_bundles')->where('id', $bundle)->update(['active' => DB::raw('CASE WHEN active THEN 0 ELSE 1 END'), 'updated_at' => now()]);
        return back()->with('message', 'Bundle updated.');
    }

    public function adminCredit(Request $r)
    {
        $u = $this->admin($r);
        $data = $r->validate(['shop_id' => 'required|integer|exists:ra_shops,id', 'bundle_id' => 'nullable|integer|exists:ra_sms_bundles,id',
            'credits' => 'required_without:bundle_id|nullable|integer|min:-100000|max:100000|not_in:0', 'note' => 'required|string|min:3|max:255']);
        DB::transaction(function () use ($data, $u) {
            $bundle = isset($data['bundle_id']) ? DB::table('ra_sms_bundles')->where('id', $data['bundle_id'])->first() : null;
            RaSms::adjust((int) $data['shop_id'], $bundle ? (int) $bundle->credits : (int) $data['credits'], $bundle ? 'bundle' : 'adjustment',
                ['ra_sms_bundle_id' => $bundle?->id, 'actor_id' => $u->id, 'note' => $data['note']]);
        }, 3);
        return back()->with('message', 'Credits updated.');
    }
}
