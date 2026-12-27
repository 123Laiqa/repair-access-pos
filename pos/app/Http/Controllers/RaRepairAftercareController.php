<?php

namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Services\RaRepairAftercare as A;
use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Device passcodes, intake forms and Google review requests (competitor gaps batch 3). */
class RaRepairAftercareController extends Controller
{
    private const STAFF = ['owner', 'manager', 'cashier', 'technician'];

    /** Repair in the user's own shop and branches. Technicians are allowed because they unlock devices to test them. */
    private function repairFor(Request $r, int $id): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && A::anyOn((int) $u->ra_shop_id) && $u->ra_status === 'active' && !$u->trashed() && in_array($u->ra_role, self::STAFF, true), 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        abort_unless(RaShopFeatures::allows($shop, 'retail-repairs'), 403);
        $repair = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($repair, 404);
        abort_unless(RaBranch::availableTo($u)->whereKey($repair->ra_branch_id)->exists(), 403);
        return $repair;
    }

    private function owner(Request $r): int
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active' && $u->ra_shop_id, 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $u->ra_shop_id;
    }

    private function page(Request $r, object $repair, ?string $revealed = null)
    {
        $customer = DB::table('ra_customers')->where('id', $repair->ra_customer_id)->first();
        return view('ra.aftercare.repair', [
            'repair' => $repair, 'customer' => $customer, 'revealed' => $revealed,
            'passcodesOn' => A::passcodesOn(), 'waiversOn' => A::waiversOn(), 'reviewsOn' => $on = A::reviewsOn((int) $repair->ra_shop_id),
            'access' => A::access($repair), 'waivers' => A::waivers($repair),
            'templates' => A::waiversOn() ? A::templates((int) $repair->ra_shop_id, true) : collect(),
            'missing' => A::missingRequired($repair),
            'review' => $on ? DB::table('ra_review_requests')->where('ra_repair_id', $repair->id)->first() : null,
            'wantsReviews' => $on ? A::wantsReviews((int) $repair->ra_shop_id, (int) $repair->ra_customer_id) : true,
        ]);
    }

    public function show(Request $r, int $id) { return $this->page($r, $this->repairFor($r, $id)); }

    public function passcode(Request $r, int $id)
    {
        $repair = $this->repairFor($r, $id);
        $d = $r->validate(['kind' => 'required|in:'.implode(',', array_keys(A::KINDS)), 'secret' => 'nullable|string|max:128']);
        A::savePasscode($repair, $d['kind'], $d['secret'] ?? null, $r->user()->id);
        return redirect()->route('ra.aftercare.repair', $id)->with('message', 'Device lock saved. It is deleted automatically when the repair is collected or cancelled.');
    }

    /** Answers with the page itself, so the passcode is never kept in the session. */
    public function reveal(Request $r, int $id)
    {
        $repair = $this->repairFor($r, $id);
        return response($this->page($r, $repair, A::reveal($repair, $r->user()->id)))->header('Cache-Control', 'no-store, private');
    }

    public function form(Request $r, int $id, int $template)
    {
        $repair = $this->repairFor($r, $id);
        abort_unless(A::waiversOn(), 403);
        $t = DB::table('ra_waiver_templates')->where('ra_shop_id', $repair->ra_shop_id)->where('id', $template)->where('active', true)->first();
        abort_unless($t, 404);
        $shop = DB::table('ra_shops')->where('id', $repair->ra_shop_id)->first();
        return view('ra.aftercare.form_sign', compact('repair', 't', 'shop'));
    }

    public function accept(Request $r, int $id, int $template)
    {
        $repair = $this->repairFor($r, $id);
        $d = $r->validate(['signed_name' => 'required|string|max:160', 'agree' => 'accepted']);
        A::accept($repair, $template, $d['signed_name'], $r->user()->id, $r->ip());
        return redirect()->route('ra.aftercare.repair', $id)->with('message', 'The customer agreed to the form. A copy of the exact wording is kept on the repair.');
    }

    public function reviewPreference(Request $r, int $id)
    {
        $repair = $this->repairFor($r, $id);
        abort_unless(A::reviewsOn((int) $repair->ra_shop_id) && in_array($r->user()->ra_role, ['owner', 'manager', 'cashier'], true), 403);
        $d = $r->validate(['wants' => 'required|boolean']);
        A::setReviewPreference((int) $repair->ra_shop_id, (int) $repair->ra_customer_id, (bool) $d['wants'], 'staff', $r->user()->id);
        return redirect()->route('ra.aftercare.repair', $id)->with('message', 'Review request choice saved for this customer.');
    }

    public function templates(Request $r)
    {
        $shop = $this->owner($r);
        abort_unless(A::waiversOn(), 403);
        if ($r->isMethod('post')) {
            $d = $r->validate(['id' => 'nullable|integer', 'title' => 'required|string|max:120', 'body' => 'required|string|min:20|max:8000',
                'active' => 'nullable|boolean', 'required' => 'nullable|boolean']);
            A::saveTemplate($shop, isset($d['id']) ? (int) $d['id'] : null, $d, $r->user()->id);
            return redirect()->route('ra.aftercare.templates')->with('message', 'Form saved. Changed wording starts a new version; forms already agreed keep their own wording.');
        }
        return view('ra.aftercare.templates', ['templates' => A::templates($shop)]);
    }

    public function reviews(Request $r)
    {
        $shop = $this->owner($r);
        abort_unless(A::reviewsOn($shop), 403);
        if ($r->isMethod('post')) {
            $d = $r->validate(['enabled' => 'nullable|boolean', 'channel' => 'required|in:email,sms', 'delay_hours' => 'required|integer|min:0|max:72',
                'review_url' => 'nullable|string|max:255', 'trustpilot_bcc' => 'nullable|string|max:191']);
            A::saveReviewSettings($shop, $d, $r->user()->id);
            return redirect()->route('ra.aftercare.reviews')->with('message', 'Review request settings saved.');
        }
        $recent = DB::table('ra_review_requests as q')->join('ra_repairs as r', 'r.id', '=', 'q.ra_repair_id')->where('q.ra_shop_id', $shop)
            ->orderByDesc('q.id')->limit(50)->get(['q.*', 'r.device_brand', 'r.device_model']);
        $branch = (int) (DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->orderBy('id')->value('id') ?? 0);
        return view('ra.aftercare.reviews', ['settings' => A::reviewSettings($shop), 'recent' => $recent, 'linkNow' => A::reviewUrl($shop, $branch)]);
    }

    /** Customer's own stop link from a review email. GET only shows a button, so mail scanners can't opt people out. */
    public function optOut(Request $r, int $customer)
    {
        abort_unless($r->hasValidSignature(), 403);
        $c = DB::table('ra_customers')->where('id', $customer)->first();
        abort_unless($c && !$c->erased_at, 404);
        $shop = DB::table('ra_shops')->where('id', $c->ra_shop_id)->first();
        if ($r->isMethod('post')) {
            A::setReviewPreference((int) $c->ra_shop_id, $customer, false, 'customer_link');
            return view('ra.aftercare.public_opt_out', ['shop' => $shop, 'done' => true]);
        }
        return view('ra.aftercare.public_opt_out', ['shop' => $shop, 'done' => false]);
    }
}
