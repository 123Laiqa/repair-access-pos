<?php

namespace App\Http\Controllers;

use App\Services\RaMarketing;
use App\Services\RaMobileStaff;
use App\Services\RaPageHelp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** 0110 staff mobile app API: sign-in, context switcher, own phone sessions. JSON only, bearer token. */
class RaMobileStaffApiController extends Controller
{
    public function __construct(private RaMobileStaff $mobile) {}

    private function json(array $body, int $status = 200)
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store');
    }

    private function auth(Request $r): array
    {
        abort_unless($this->mobile->enabled(), 404);
        [$u, $s] = $this->mobile->authenticate($r->bearerToken());
        if (!$u) return [null, null, $this->json($s[1], $s[0])];
        Auth::setUser($u); // later action endpoints reuse the web POS permission checks
        return [$u, $s, null];
    }

    public function login(Request $r)
    {
        abort_unless($this->mobile->enabled(), 404);
        $d = $r->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:200',
            'device_name' => 'required|string|max:80', 'platform' => 'required|in:ios,android']);
        [$status, $body] = $this->mobile->start($d['email'], $d['password'], $d['device_name'], $d['platform']);
        return $this->json($body, $status);
    }

    public function mfa(Request $r)
    {
        abort_unless($this->mobile->enabled(), 404);
        $d = $r->validate(['challenge_token' => ['required', 'string', 'regex:/^ramfa_[A-Za-z0-9]{48}$/D'], 'code' => 'required|string|max:20']);
        [$status, $body] = $this->mobile->verify($d['challenge_token'], $d['code']);
        return $this->json($body, $status);
    }

    /** Skip the authenticator setup at this sign-in, while the admin has skips left. */
    public function skip(Request $r)
    {
        abort_unless($this->mobile->enabled() && \App\Services\RaMfaSkips::enabled(), 404);
        $d = $r->validate(['challenge_token' => ['required', 'string', 'regex:/^ramfa_[A-Za-z0-9]{48}$/D']]);
        [$status, $body] = $this->mobile->skip($d['challenge_token']);
        return $this->json($body, $status);
    }

    public function context(Request $r)
    {
        [$u, $s, $error] = $this->auth($r);
        return $error ?? $this->json($this->mobile->context($u, $s));
    }

    public function switchBranch(Request $r)
    {
        [$u, $s, $error] = $this->auth($r);
        if ($error) return $error;
        $d = $r->validate(['branch_id' => 'required|integer|min:1']);
        if (!$this->mobile->switchBranch($u, $s, (int) $d['branch_id'])) return $this->json(['error' => 'branch_not_allowed', 'message' => 'You are not assigned to that branch.'], 403);
        [$u, $s] = $this->mobile->authenticate($r->bearerToken());
        return $this->json($this->mobile->context($u, $s));
    }

    public function sessions(Request $r)
    {
        [$u, $s, $error] = $this->auth($r);
        if ($error) return $error;
        return $this->json(['current_session_id' => (int) $s->id, 'sessions' => $this->mobile->list($u, false)->map(fn ($x) => [
            'id' => (int) $x->id, 'device' => $x->device_name, 'platform' => RaMobileStaff::kind($x), 'last_used_at' => $x->last_used_at])->values()]);
    }

    public function revoke(Request $r, int $id)
    {
        [$u, $s, $error] = $this->auth($r);
        if ($error) return $error;
        $own = $this->mobile->list($u, false)->contains('id', $id);
        abort_unless($own && $this->mobile->revoke($u, $id, 'signed_out_from_app'), 404);
        return $this->json(['revoked' => true]);
    }

    // ---- pilot screens (Q-MOB-1 to Q-MOB-3) ----------------------------------------------

    /** Signed in, with a branch chosen that is still assigned. */
    private function branchScope(Request $r): array
    {
        [$u, $s, $error] = $this->auth($r);
        if ($error) return [null, null, $error];
        $branch = app(\App\Services\RaMobileStaffPilot::class)->branch($u, $s);
        if (!$branch) return [null, null, $this->json(['error' => 'choose_branch', 'message' => 'Choose a branch first.'], 409)];
        return [$u, $branch, null];
    }

    private function repairsScope(Request $r): array
    {
        [$u, $branch, $error] = $this->branchScope($r);
        if ($error) return [null, null, $error];
        if (!app(\App\Services\RaMobileStaffPilot::class)->repairsEnabled($u)) return [null, null, $this->json(['error' => 'feature_off', 'message' => 'Repairs are switched off for this shop.'], 403)];
        return [$u, $branch, null];
    }

    public function home(Request $r)
    {
        [$u, $branch, $error] = $this->branchScope($r);
        return $error ?? $this->json(app(\App\Services\RaMobileStaffPilot::class)->home($u, $branch));
    }

    public function repairs(Request $r)
    {
        [$u, $branch, $error] = $this->repairsScope($r);
        if ($error) return $error;
        $d = $r->validate(['q' => 'nullable|string|max:80', 'filter' => 'nullable|in:active,open,ready,all']);
        return $this->json(['repairs' => app(\App\Services\RaMobileStaffPilot::class)->repairs($u, $branch, $d['q'] ?? null, $d['filter'] ?? null)]);
    }

    public function repair(Request $r, int $id)
    {
        [$u, $branch, $error] = $this->repairsScope($r);
        if ($error) return $error;
        $repair = app(\App\Services\RaMobileStaffPilot::class)->repair($u, $branch, $id);
        return $repair ? $this->json($repair) : $this->json(['error' => 'not_found'], 404);
    }

    /** The first write: the same status change, checks and audit as the web POS (RaOperationsController). */
    public function repairStatus(Request $r, int $id)
    {
        [$u, $branch, $error] = $this->repairsScope($r);
        if ($error) return $error;
        $d = $r->validate(['status' => ['required', \Illuminate\Validation\Rule::in(\App\Services\RaMobileStaffPilot::SETTABLE)], 'note' => 'nullable|string|max:2000']);
        $pilot = app(\App\Services\RaMobileStaffPilot::class);
        if (!$pilot->repair($u, $branch, $id)) return $this->json(['error' => 'not_found'], 404);
        $r->setUserResolver(fn () => $u);
        app(RaOperationsController::class)->updateRepairStatus($r, $id);
        \Illuminate\Support\Facades\DB::table('ra_audit_logs')->insert(['ra_shop_id' => $u->ra_shop_id, 'actor_id' => $u->id, 'action' => 'mobile.repair_status',
            'details' => json_encode(['repair_id' => $id, 'to' => $d['status']]), 'created_at' => now(), 'updated_at' => now()]);
        return $this->json($pilot->repair($u, $branch, $id));
    }

    public function stock(Request $r)
    {
        [$u, $branch, $error] = $this->branchScope($r);
        if ($error) return $error;
        $d = $r->validate(['q' => 'required|string|min:2|max:80']);
        return $this->json(['products' => app(\App\Services\RaMobileStaffPilot::class)->stock($u, $branch, $d['q'])]);
    }

    /** Damaged and expired stock: the list for this branch, and the suppliers to choose from. Same rules as the web page. */
    public function damagedStock(Request $r)
    {
        [$u, $branch, $error] = $this->branchScope($r);
        if ($error) return $error;
        $svc = app(\App\Services\RaDamagedStock::class);
        if (!$svc->on((int) $u->ra_shop_id)) return $this->json(['error' => 'feature_off', 'message' => 'Damaged stock is switched off for this shop.'], 403);
        $d = $r->validate(['product_id' => 'nullable|integer|min:1']);
        return $this->json(['items' => $svc->forApp($u, (int) $branch), 'suppliers' => $svc->suppliers((int) $u->ra_shop_id)->map(fn ($s) => ['id' => (int) $s->id, 'name' => $s->name])->values(),
            'suggested_supplier_id' => isset($d['product_id']) ? $svc->suggestSupplier((int) $u->ra_shop_id, (int) $d['product_id']) : null,
            'can_remove_from_shelf' => in_array($u->ra_role, \App\Services\RaDamagedStock::MANAGERS, true)]);
    }

    public function logDamagedStock(Request $r)
    {
        [$u, $branch, $error] = $this->branchScope($r);
        if ($error) return $error;
        $svc = app(\App\Services\RaDamagedStock::class);
        if (!$svc->on((int) $u->ra_shop_id)) return $this->json(['error' => 'feature_off', 'message' => 'Damaged stock is switched off for this shop.'], 403);
        $id = $svc->log($u, ['branch_id' => (int) $branch] + $r->validate(\Illuminate\Support\Arr::except(\App\Services\RaDamagedStock::rules(), ['branch_id'])));
        return $this->json(['id' => $id, 'items' => $svc->forApp($u, (int) $branch)], 201);
    }

    /** Trade credit lookup (read only): who may buy on account and how much credit is left. */
    /** Page help: the owner answers our team's requests from the phone. 404 while RA_PAGE_HELP is off. */
    private function pageHelpOwner(Request $r): array
    {
        [$u, , $error] = $this->auth($r);
        if ($error) return [null, $error];
        abort_unless(RaPageHelp::enabled(), 404);
        if (!RaPageHelp::isOwner($u)) return [null, $this->json(['error' => 'owner_only', 'message' => 'Only the shop owner can answer this.'], 403)];
        return [$u, null];
    }

    public function pageHelp(Request $r)
    {
        [$u, $error] = $this->pageHelpOwner($r);
        if ($error) return $error;
        $shop = (int) $u->ra_shop_id;
        $always = RaPageHelp::always($shop);
        $rows = collect(RaPageHelp::list($shop, 30))->map(fn ($q) => ['id' => (int) $q->id, 'place' => $q->place_name, 'job' => $q->job_name, 'words' => $q->words,
            'branch' => $q->branch_name, 'routine' => (bool) $q->routine, 'state' => $q->state, 'state_name' => $q->state_name, 'note' => $q->done_note,
            'picture' => ($job = $q->ra_design_job_id ? DB::table('ra_design_jobs')->where('id', $q->ra_design_job_id)->where('ra_shop_id', $shop)->first() : null) ? RaMarketing::mediaUrl($job) : null,
            'asked_at' => \Illuminate\Support\Carbon::parse($q->created_at)->toIso8601String()]);
        return $this->json(['waiting' => $rows->where('state', 'pending')->values(), 'done' => $rows->where('state', '!=', 'pending')->values(),
            'pages' => collect(RaPageHelp::connected($shop))->map(fn ($p, $k) => ['place' => $k, 'name' => RaPageHelp::PLACES[$k], 'account' => $p['name'], 'always' => isset($always[$k])])->values()]);
    }

    public function pageHelpAnswer(Request $r, int $id)
    {
        [$u, $error] = $this->pageHelpOwner($r);
        if ($error) return $error;
        RaPageHelp::answer($u, $id, $r->validate(['answer' => 'required|in:yes,no,always'])['answer'], 'app');
        return $this->pageHelp($r);
    }

    public function pageHelpAlways(Request $r)
    {
        [$u, $error] = $this->pageHelpOwner($r);
        if ($error) return $error;
        $d = $r->validate(['place' => 'required|in:'.implode(',', array_keys(RaPageHelp::PLACES)), 'on' => 'required|boolean']);
        $d['on'] ? RaPageHelp::allowAlways($u, $d['place'], 'app') : RaPageHelp::stopAlways($u, $d['place'], 'app');
        return $this->pageHelp($r);
    }

    /** What Claude (or another assistant) prepared for this person and may only do after their own tap. */
    public function connectorCards(Request $r, array $answer = [])
    {
        [$u, , $error] = $this->auth($r);
        if ($error) return $error;
        abort_unless(\App\Services\Connector\Connector::offers($u), 404);
        return $this->json(['waiting' => \App\Services\Connector\Requests::cards($u)->map(fn ($c) => ['ref' => $c['ref'], 'assistant' => $c['assistant'], 'title' => $c['title'], 'near' => $c['near'], 'warning' => $c['where'], 'until' => $c['until'],
            'on_website' => $c['sensitive'] && $u->mfaRequired(), 'lines' => array_map(fn ($l) => ['label' => $l['label'], 'was' => $l['was'], 'now' => $l['now'], 'name' => $l['name'] ?? null], $c['lines'])])->values()] + $answer);
    }

    public function connectorAnswer(Request $r, string $ref)
    {
        [$u, , $error] = $this->auth($r);
        if ($error) return $error;
        abort_unless(\App\Services\Connector\Connector::offers($u) && \App\Services\Connector\Requests::find($u, $ref), 404);
        $yes = (bool) $r->validate(['yes' => 'required|boolean'])['yes'];
        $a = \App\Services\Connector\Requests::tap($u, $ref, $yes, 'app', !$u->mfaRequired());
        $say = $a['refused'] ?? (\App\Services\Connector\Requests::says($u, $ref) ?: ($yes ? 'Saved.' : 'You said no. Nothing was saved.'));
        return $this->connectorCards($r, ['answer' => ['ref' => $ref, 'done' => ($a['status'] ?? '') === 'done', 'wrong' => $yes && ($a['status'] ?? '') !== 'done', 'say' => $say]]);
    }

    public function creditAccounts(Request $r)
    {
        [$u, $branch, $error] = $this->branchScope($r);
        if ($error) return $error;
        $credit = app(\App\Services\RaTradeCredit::class);
        if (!$credit->enabled((int) $u->ra_shop_id)) return $this->json(['error' => 'trade_credit_off'], 404);
        $d = $r->validate(['q' => 'nullable|string|max:80']);
        return $this->json(['accounts' => $credit->lookup((int) $u->ra_shop_id, (string) ($d['q'] ?? ''))]);
    }

    /** Admin phone app: this phone's push token (RA_MOBILE_PUSH). Owners and managers get the alerts. */
    public function pushToken(Request $r)
    {
        [$u, $s, $error] = $this->auth($r);
        if ($error) return $error;
        if (!\App\Services\RaMobilePush::enabled()) return $this->json(['error' => 'push_off'], 404);
        $d = $r->validate(['token' => 'required|string|max:200', 'remove' => 'sometimes|boolean']);
        if (!empty($d['remove'])) \App\Services\RaMobilePush::forget($u, $d['token']);
        else \App\Services\RaMobilePush::register($u, $d['token'], RaMobileStaff::kind($s));
        return $this->json(['ok' => true, 'alerts' => in_array($u->ra_role, \App\Services\RaMobilePush::ROLES, true)]);
    }

    /** Eva's reminders and alerts on the phone: what waits, the person's reminders and their on/off choices. Also feeds a widget. */
    public function alerts(Request $r)
    {
        [$u, , $error] = $this->auth($r);
        if ($error) return $error;
        return \App\Services\AgentPro\EvaReminders::on($u) ? $this->json(\App\Services\AgentPro\EvaReminders::forPhone($u)) : $this->json(['error' => 'alerts_off'], 404);
    }

    public function alertChoices(Request $r)
    {
        [$u, , $error] = $this->auth($r);
        if ($error) return $error;
        if (!\App\Services\AgentPro\EvaReminders::on($u)) return $this->json(['error' => 'alerts_off'], 404);
        \App\Services\AgentPro\EvaReminders::choose($u, RaEvaRemindersController::choicesIn($r));
        return $this->json(\App\Services\AgentPro\EvaReminders::forPhone($u));
    }

    public function reminders(Request $r)
    {
        [$u, , $error] = $this->auth($r);
        if ($error) return $error;
        if (!\App\Services\AgentPro\EvaReminders::on($u)) return $this->json(['error' => 'alerts_off'], 404);
        [$ok, $said] = RaEvaRemindersController::act($r, $u);
        return $this->json(['ok' => $ok, 'message' => $said] + \App\Services\AgentPro\EvaReminders::forPhone($u), $ok ? 200 : 404);
    }

    /** Admin phone app: "Take photo" on a stock item (owners and managers; needs image storage). */
    public function photo(Request $r, int $id)
    {
        [$u, $branch, $error] = $this->branchScope($r);
        if ($error) return $error;
        if (!in_array($u->ra_role, ['owner', 'manager'], true)) return $this->json(['error' => 'forbidden'], 403);
        if (!\App\Services\RaProductImages::available()) return $this->json(['error' => 'photos_off', 'message' => 'Photo storage is not switched on.'], 404);
        $r->validate(['photo' => 'required|file|max:'.max(1, intdiv((int) config('ra_image_storage.max_bytes'), 1024))]);
        $file = $r->file('photo');
        $img = app(\App\Services\RaProductImages::class)->store((int) $u->ra_shop_id, $id, (string) file_get_contents($file->getRealPath()),
            'phone-'.now()->format('Ymd-His').'.'.($file->extension() ?: 'jpg'), 'phone', null, (int) $u->id);
        return $this->json(['id' => (int) $img->id, 'url' => $img->url], 201);
    }

    /**
     * Admin phone app offline mode (RA_MOBILE_OFFLINE_SALES): a cash sale taken while the phone had no signal, sent
     * when it is back online. It goes through the same till checks as the web POS. The phone's own id for the sale
     * is the checkout token, so sending it again never records it twice.
     */
    public function offlineSale(Request $r)
    {
        [$u, $branch, $error] = $this->branchScope($r);
        if ($error) return $error;
        if (!config('ra_mobile_staff.offline_sales')) return $this->json(['error' => 'offline_sales_off'], 404);
        $d = $r->validate(['id' => 'required|uuid', 'taken_at' => 'required|date', 'tendered' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'], 'items' => 'required|array|min:1|max:50',
            'items.*.product_id' => 'required|integer', 'items.*.quantity' => 'required|integer|min:1|max:100', 'items.*.serial' => 'nullable|string|max:120']);
        $taken = \Carbon\Carbon::parse($d['taken_at']);
        if ($taken->isFuture() || $taken->lt(now()->subHours((int) config('ra_mobile_staff.offline_max_age_hours', 72)))) {
            return $this->json(['error' => 'too_old', 'message' => 'This offline sale is too old to sync. Enter it on the till instead.'], 422);
        }
        $sub = Request::create('/pos/checkout', 'POST', ['branch_id' => $branch, 'checkout_token' => $d['id'], 'payment_method' => 'cash', 'tendered' => $d['tendered'], 'items' => $d['items']]);
        $sub->setUserResolver(fn () => $u);
        $sub->headers->set('Accept', 'application/json');
        $sub->attributes->set('ra_price_agreed', true); // the customer has already paid what the phone app showed
        app()->instance('request', $sub);
        try {
            app(RaOperationsController::class)->completeSale($sub);
        } finally {
            app()->instance('request', $r);
        }
        $sale = \Illuminate\Support\Facades\DB::table('ra_checkout_requests')->where('ra_shop_id', $u->ra_shop_id)->where('token', $d['id'])->value('ra_sale_id');
        if (!$sale) return $this->json(['error' => 'not_recorded', 'message' => 'The till did not record this sale.'], 422);
        \Illuminate\Support\Facades\DB::table('ra_audit_logs')->insert(['ra_shop_id' => $u->ra_shop_id, 'actor_id' => $u->id, 'action' => 'mobile.offline_sale_synced',
            'details' => json_encode(['sale_id' => (int) $sale, 'taken_at' => $taken->toIso8601String()]), 'created_at' => now(), 'updated_at' => now()]);
        return $this->json(['sale_id' => (int) $sale], 201);
    }

    // 19 Dec call: card readers and Tap to Pay in the phone app. Off unless RA_MOBILE_CARD_PAYMENTS and RA_STRIPE_TERMINAL are on.
    private function cardScope(Request $r): array
    {
        [$u, $branch, $error] = $this->branchScope($r);
        if ($error) return [null, null, $error];
        if (!\App\Services\RaCardTerminals::phoneEnabled()) return [null, null, $this->json(['error' => 'card_payments_off'], 404)];
        return [$u, $branch, null];
    }

    public function cardSetup(Request $r)
    {
        [$u, $branch, $error] = $this->cardScope($r);
        return $error ?? $this->json(['terminals' => app(\App\Services\RaCardTerminals::class)->phoneTerminals((int) $u->ra_shop_id, (int) $branch)]);
    }

    public function cardToken(Request $r)
    {
        [$u, $branch, $error] = $this->cardScope($r);
        if ($error) return $error;
        $d = $r->validate(['terminal_id' => 'required|integer']);
        return $this->json(app(\App\Services\RaCardTerminals::class)->phoneConnectionToken((int) $u->ra_shop_id, (int) $branch, (int) $d['terminal_id']));
    }

    public function cardStart(Request $r)
    {
        [$u, $branch, $error] = $this->cardScope($r);
        if ($error) return $error;
        $d = $r->validate(['terminal_id' => 'required|integer', 'amount' => 'required|integer|min:1|max:99999999', 'items' => 'sometimes|array|min:1|max:50',
            'items.*.product_id' => 'required|integer', 'items.*.quantity' => 'required|integer|min:1|max:100', 'items.*.serial' => 'nullable|string|max:120']);
        // The basket is checked before any card is charged: a sale the till would refuse must not take money first.
        if (isset($d['items']) && $why = app(\App\Services\RaMobileStaffPilot::class)->cannotSell($u, (int) $branch, $d['items'], (int) $d['amount'])) {
            return $this->json(['error' => 'cannot_sell', 'message' => $why.' The card was not charged.'], 422);
        }
        return $this->json(app(\App\Services\RaCardTerminals::class)->phoneStart((int) $u->ra_shop_id, (int) $branch, (int) $u->id, (int) $d['terminal_id'], (int) $d['amount']), 201);
    }

    public function cardStatus(Request $r, int $id)
    {
        [$u, $branch, $error] = $this->cardScope($r);
        if ($error) return $error;
        $t = app(\App\Services\RaCardTerminals::class);
        $t->phonePayment((int) $u->ra_shop_id, (int) $branch, $id);
        return $this->json($t->status((int) $u->ra_shop_id, $id));
    }

    public function cardCancel(Request $r, int $id)
    {
        [$u, $branch, $error] = $this->cardScope($r);
        if ($error) return $error;
        $t = app(\App\Services\RaCardTerminals::class);
        $t->phonePayment((int) $u->ra_shop_id, (int) $branch, $id);
        $t->cancel((int) $u->ra_shop_id, $id);
        return $this->json($t->status((int) $u->ra_shop_id, $id));
    }

    /** Record the sale once Stripe confirms the card payment; the till's own checks match the amount to the basket. */
    public function cardSale(Request $r)
    {
        [$u, $branch, $error] = $this->cardScope($r);
        if ($error) return $error;
        $d = $r->validate(['id' => 'required|uuid', 'payment_id' => 'required|integer', 'items' => 'required|array|min:1|max:50',
            'items.*.product_id' => 'required|integer', 'items.*.quantity' => 'required|integer|min:1|max:100', 'items.*.serial' => 'nullable|string|max:120']);
        $t = app(\App\Services\RaCardTerminals::class);
        $t->phonePayment((int) $u->ra_shop_id, (int) $branch, (int) $d['payment_id']);
        $status = $t->status((int) $u->ra_shop_id, (int) $d['payment_id']);
        if ($status['status'] !== 'successful') return $this->json(['error' => 'not_paid', 'message' => $status['reason'] ?: 'The card payment has not gone through yet.'], 422);
        $sub = Request::create('/pos/checkout', 'POST', ['branch_id' => $branch, 'checkout_token' => $d['id'], 'payment_method' => 'card_recorded',
            'terminal_payment_id' => (int) $d['payment_id'], 'items' => $d['items']]);
        $sub->setUserResolver(fn () => $u);
        $sub->headers->set('Accept', 'application/json');
        $sub->attributes->set('ra_price_agreed', true); // the customer has already paid what the phone app showed
        app()->instance('request', $sub);
        try {
            app(RaOperationsController::class)->completeSale($sub);
        } finally {
            app()->instance('request', $r);
        }
        $sale = \Illuminate\Support\Facades\DB::table('ra_checkout_requests')->where('ra_shop_id', $u->ra_shop_id)->where('token', $d['id'])->value('ra_sale_id');
        if (!$sale) return $this->json(['error' => 'not_recorded', 'message' => 'The till did not record this sale.'], 422);
        \Illuminate\Support\Facades\DB::table('ra_audit_logs')->insert(['ra_shop_id' => $u->ra_shop_id, 'actor_id' => $u->id, 'action' => 'mobile.card_sale',
            'details' => json_encode(['sale_id' => (int) $sale, 'payment_id' => (int) $d['payment_id']]), 'created_at' => now(), 'updated_at' => now()]);
        return $this->json(['sale_id' => (int) $sale], 201);
    }

    public function logout(Request $r)
    {
        [$u, $s, $error] = $this->auth($r);
        if ($error) return $error;
        $this->mobile->revoke($u, (int) $s->id, 'signed_out');
        return $this->json(['signed_out' => true]);
    }
}
