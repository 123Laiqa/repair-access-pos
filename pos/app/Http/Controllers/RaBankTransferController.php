<?php

namespace App\Http\Controllers;

use App\Services\AgentPro\EvaTopups;
use App\Services\{RaBankTransfer as Bank, RaKeepFree, RaMarketingPlans};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Paying us by bank transfer: the shop owner's pages, and Super Admin's list, bank details and top-ups. */
final class RaBankTransferController extends Controller
{
    private const PRIVATE = ['Cache-Control' => 'no-store, private'];

    /** @param bool $pay asking for or cancelling a payment, which our support staff never do from inside a shop */
    private function owner(Request $r, bool $pay = false): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active' && !$u->trashed() && $u->ra_shop_id, 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        abort_if($pay && !empty($u->ra_support_grant_id), 403);
        return $u;
    }

    private function staff(Request $r, bool $super = false): object
    {
        $u = $r->user();
        abort_unless(Bank::mayDecide($u) && (!$super || $u->ra_role === 'super_admin'), 403);
        // Payments already made can still be looked at and answered after the option is switched off.
        abort_unless(Bank::live() || (Bank::ready() && DB::table('ra_bank_transfer_payments')->exists()), 404);
        return $u;
    }

    // ---- the shop ----

    public function index(Request $r)
    {
        $shop = (int) $this->owner($r)->ra_shop_id;
        $payments = Bank::forShop($shop);
        abort_unless(Bank::open($shop) || $payments->isNotEmpty(), 404);
        return response()->view('ra.bank_transfer.shop', ['packs' => Bank::topupsOpen($shop) ? Bank::packs() : collect(), 'plans' => Bank::plansOpen($shop), 'payments' => $payments, 'left' => EvaTopups::left($shop)], 200, self::PRIVATE);
    }

    public function pay(Request $r)
    {
        $u = $this->owner($r, true);
        $d = $r->validate(['kind' => 'required|in:topup,plan', 'item' => 'required|integer', 'token' => 'nullable|uuid']);
        $p = $d['kind'] === 'plan' ? Bank::plan((int) $u->ra_shop_id, (int) $d['item'], (int) $u->id, $d['token'] ?? null) : Bank::topup((int) $u->ra_shop_id, (int) $d['item'], (int) $u->id, $d['token'] ?? null);
        return redirect()->route('ra.billing.bank.show', $p->id);
    }

    public function show(Request $r, int $id)
    {
        $u = $this->owner($r);
        $p = Bank::ready() ? DB::table('ra_bank_transfer_payments')->where('ra_shop_id', $u->ra_shop_id)->where('id', $id)->first() : null;
        abort_unless($p, 404);
        return response()->view('ra.bank_transfer.pay', ['p' => $p, 'proof' => DB::table('ra_bank_transfer_events')->where('payment_id', $p->id)->where('action', 'picture')->max('created_at'), 'bank' => in_array($p->status, ['waiting', 'not_received'], true) ? Bank::details() : null], 200, self::PRIVATE);
    }

    public function cancel(Request $r, int $id)
    {
        $u = $this->owner($r, true);
        Bank::cancel((int) $u->ra_shop_id, $id, (int) $u->id);
        return redirect()->route('ra.billing.bank')->with('message', 'Payment cancelled. Please don’t send money for it.');
    }

    // ---- Super Admin ----

    public function admin(Request $r)
    {
        $u = $this->staff($r);
        $done = $r->query('show') === 'done'; $find = is_string($r->query('find')) ? trim($r->query('find')) : '';
        return response()->view('ra.bank_transfer.admin', ['rows' => Bank::forStaff(!$done, $find), 'done' => $done, 'find' => $find, 'super' => $u->ra_role === 'super_admin', 'missing' => $this->missing()], 200, self::PRIVATE);
    }

    public function decide(Request $r, int $id)
    {
        $u = $this->staff($r);
        $d = $r->validate(['answer' => 'required|in:received,not_received']);
        return back()->with('message', Bank::decide($id, (int) $u->id, $d['answer'] === 'received'));
    }

    public function picture(Request $r, int $id, int $picture)
    {
        $u = $this->staff($r);
        $jpeg = Bank::picture($id, $picture);
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => DB::table('ra_bank_transfer_payments')->where('id', $id)->value('ra_shop_id'), 'action' => 'bank_transfer.picture_opened', 'details' => json_encode(['payment' => $id]), 'created_at' => now(), 'updated_at' => now()]);
        return $this->jpeg($jpeg);
    }

    private function jpeg(string $bytes)
    {
        return response($bytes, 200, self::PRIVATE + ['Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff']);
    }

    // ---- the CRM's Bank payments page: signed calls from its server, which checks who is signed in there ----

    private function crm(Request $r): void
    {
        RaSupportAccessController::verifySignature($r);
        abort_unless(config('ra_bank_transfer.crm') && Bank::ready(), 404);
    }

    private function crmList(string $said = '')
    {
        $row = fn ($p) => ['id' => (int) $p->id, 'shop' => $p->shop ?? 'Shop removed', 'shop_id' => (int) $p->ra_shop_id, 'name' => $p->name, 'amount' => Bank::money((int) $p->amount_pence), 'reference' => $p->reference,
            'status' => $p->status, 'late' => Bank::late($p), 'made' => \Carbon\Carbon::parse($p->created_at)->toIso8601ZuluString(), 'pictures' => $p->pictures->pluck('id')->map(fn ($i) => (int) $i)->all(),
            'log' => $p->log->where('action', '!=', 'made')->map(fn ($e) => ['what' => Bank::STAFF_SAYS[$e->action] ?? $e->action, 'who' => $e->who ?? 'the system', 'at' => \Carbon\Carbon::parse($e->created_at)->toIso8601ZuluString()])->values()->all()];
        return response()->json(['waiting' => Bank::forStaff(true)->map($row)->all(), 'answered' => Bank::forStaff(false)->take(50)->map($row)->values()->all(), 'said' => $said], 200, self::PRIVATE);
    }

    public function crmIndex(Request $r)
    {
        $this->crm($r);
        return $this->crmList();
    }

    public function crmPicture(Request $r, int $id, int $picture)
    {
        $this->crm($r);
        return $this->jpeg(Bank::picture($id, $picture));
    }

    public function crmDecide(Request $r, int $id)
    {
        $this->crm($r);
        $d = $r->validate(['answer' => 'required|in:received,not_received', 'by' => 'required|string|max:120']);
        return $this->crmList(Bank::decide($id, null, $d['answer'] === 'received', $d['by']));
    }

    public function setup(Request $r)
    {
        $this->staff($r, true);
        return response()->view('ra.bank_transfer.setup', ['bank' => Bank::details(), 'packs' => Bank::packs(true), 'missing' => $this->missing()], 200, self::PRIVATE);
    }

    /** Where shops send their money, so it asks for the password again. */
    public function details(Request $r)
    {
        $u = $this->staff($r, true);
        $d = $r->validate(['name' => 'nullable|string|max:70', 'sort' => 'nullable|string|max:12', 'account' => 'nullable|string|max:12', 'bank' => 'nullable|string|max:60', 'current_password' => 'required|current_password'],
            ['current_password.current_password' => 'That is not your password. Nothing was changed.', 'current_password.required' => 'Enter your password to change the bank details.']);
        Bank::saveDetails((int) $u->id, (string) ($d['name'] ?? ''), (string) ($d['sort'] ?? ''), (string) ($d['account'] ?? ''), (string) ($d['bank'] ?? ''));
        return back()->with('message', Bank::details() ? 'Bank details saved. Shops see these from now on.' : 'Bank details removed. Shops are not offered bank transfer.');
    }

    public function pack(Request $r)
    {
        $u = $this->staff($r, true);
        $d = $r->validate(['id' => 'nullable|integer', 'price' => ['required', 'regex:/^\d{1,5}(\.\d{1,2})?$/'], 'minutes' => 'required|integer|between:1,100000', 'active' => 'sometimes|boolean'], ['price.regex' => 'Enter the price in pounds, such as 10 or 10.50.']);
        $pence = (int) round((float) $d['price'] * 100);
        if ($pence < 1) return back()->withErrors(['price' => 'Enter a price above £0.']);
        Bank::savePack((int) $u->id, isset($d['id']) ? (int) $d['id'] : null, $pence, (int) $d['minutes'], (bool) ($d['active'] ?? false));
        return back()->with('message', 'Top-up saved.');
    }

    /** What still keeps the option hidden from the shops it is switched on for. @return list<string> */
    private function missing(): array
    {
        return array_values(array_filter([
            Bank::live() ? null : 'It is switched off for every shop.',
            Bank::details() ? null : 'Our bank details are not filled in.',
            RaKeepFree::on() ? 'Keep it free is on, so shops are not asked to pay for anything.' : null,
            Bank::packs()->isEmpty() ? 'No Eva top-up has been added, so only plans can be paid for.' : null,
            RaMarketingPlans::plansOn() ? null : 'The Plans page is switched off, so only top-ups can be paid for.',
        ]));
    }
}
