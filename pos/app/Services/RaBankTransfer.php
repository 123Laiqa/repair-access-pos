<?php

namespace App\Services;

use App\Models\User;
use App\Services\AgentPro\{AgentProSettings, EvaTopups, EvaVoice};
use App\Support\TestCopy;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Crypt, DB, Schema, Storage};
use Illuminate\Validation\ValidationException;

/**
 * Shops pay us by bank transfer for Eva top-ups and Eva plans (owner, 31 Dec 2026). Every payment has its own reference.
 * Nothing starts until one of our people sees the money in the bank and presses Received; start() is the one place that starts it,
 * so a card payment can call the same thing when Stripe is connected. No bank is connected and no money is moved here.
 */
final class RaBankTransfer
{
    /** What the shop reads, and what our own people read. */
    public const SHOP_SAYS = ['waiting' => 'Waiting for your payment', 'received' => 'Paid', 'not_received' => 'Payment not received', 'cancelled' => 'Cancelled'];
    public const STAFF_SAYS = ['made' => 'Made', 'waiting' => 'Waiting', 'received' => 'Received', 'not_received' => 'Not received', 'cancelled' => 'Cancelled', 'picture' => 'Screenshot sent'];
    /** Eva plan => the tier it switches on. */
    private const TIERS = ['agent-lite' => 'lite', 'agent-standard' => 'standard', 'agent-plus' => 'premium', 'agent-pro' => 'pro'];
    private const MOST_WAITING = 10;
    private const MOST_PICTURES = 5;

    // ---- who may use it ----

    public static function ready(): bool
    {
        return Schema::hasTable('ra_bank_transfer_payments');
    }

    /** Switched on for at least one shop. Super Admin's pages open then, so the bank details can be typed first. */
    public static function live(): bool
    {
        return !in_array(trim((string) config('ra_bank_transfer.shops')), ['', '0'], true) && self::ready();
    }

    /** Everything a shop needs before it is offered this. A payment is never offered where nothing may be charged. */
    public static function open(int $shop): bool
    {
        return self::live() && EvaVoice::named((string) config('ra_bank_transfer.shops'), $shop) && !self::keptFree() && !TestCopy::is($shop)
            && !RaAppWeb::inside() && self::details() !== null;
    }

    /** Keep it free hides this too, unless it was left on for bank transfer only. */
    public static function keptFree(): bool
    {
        return RaKeepFree::on() && !config('ra_bank_transfer.while_free');
    }

    /** Is this shop on a plan it paid for by bank transfer? Then it gets the plan's own minutes, not the test limit. */
    public static function paidPlan(int $shop): bool
    {
        return self::ready() && DB::table('ra_bank_transfer_payments as b')->join('ra_marketing_plan_requests as q', 'q.id', '=', 'b.plan_request_id')
            ->where('b.ra_shop_id', $shop)->where('b.status', 'received')->where('q.status', 'subscribed')->exists();
    }

    public static function plansOpen(int $shop): bool
    {
        return self::open($shop) && RaMarketingPlans::plansOn();
    }

    /** Only where Eva answers, so nobody pays for time they can't use. */
    public static function topupsOpen(int $shop): bool
    {
        return self::open($shop) && EvaVoice::on($shop) && EvaVoice::hasKey() && self::packs()->isNotEmpty();
    }

    /** Super Admins, and platform staff named in RA_BANK_TRANSFER_STAFF_USER_IDS. Never someone from a shop. */
    public static function mayDecide(?User $u): bool
    {
        return $u && !$u->trashed() && $u->ra_status === 'active'
            && ($u->ra_role === 'super_admin' || (!$u->ra_shop_id && in_array((int) $u->id, (array) config('ra_bank_transfer.staff_user_ids'), true)));
    }

    /** The Eva plans this owner can pick and pay for, for the chat to show. Names and prices are Super Admin's. Null where they can't be paid for here. */
    public static function offer(User $u): ?array
    {
        $shop = (int) $u->ra_shop_id;
        if ($u->ra_role !== 'owner' || !empty($u->ra_support_grant_id) || !self::plansOpen($shop)) return null;
        $plans = RaMarketingPlans::plans()->filter(fn ($p) => isset(self::TIERS[$p->key]) && $p->price_pence > 0);
        if ($plans->isEmpty()) return null;
        $open = RaMarketingPlans::openRequests($shop)->keyBy('plan_id'); $vat = RaCompanyVat::vatOn(10000, RaCompanyVat::rateOn(now('Europe/London'))) > 0;
        return ['type' => 'plans', 'pay' => route('ra.billing.bank.pay', [], false), 'more' => route('ra.marketing.plans', [], false), 'plans' => $plans->map(fn ($p) => ['id' => (int) $p->id, 'name' => $p->name,
            'price' => RaSalesSite::price(self::priceFor($p, $open->get($p->id))).' a month'.($vat ? ' plus VAT' : ''), 'due' => ($q = $open->get($p->id)) && ($w = self::waitingFor((int) $q->id)) ? route('ra.billing.bank.show', $w->id, false) : null])->values()->all()];
    }

    // ---- our bank details and the top-ups on sale ----

    /** @return array{name: string, sort: string, account: string, bank: string}|null */
    public static function details(): ?array
    {
        $row = self::ready() ? DB::table('ra_bank_transfer_settings')->orderBy('id')->value('details_encrypted') : null;
        if (!$row) return null;
        try { $d = json_decode(Crypt::decryptString($row), true); } catch (\Throwable) { return null; }
        return is_array($d) && ($d['name'] ?? '') !== '' && ($d['sort'] ?? '') !== '' && ($d['account'] ?? '') !== '' ? $d + ['bank' => ''] : null;
    }

    /** All blank takes the details away, and the option with them. */
    public static function saveDetails(int $actor, string $name, string $sort, string $account, string $bank): void
    {
        [$name, $bank] = [trim($name), trim($bank)];
        [$sort, $account] = [preg_replace('/[\s-]+/', '', $sort), preg_replace('/\s+/', '', $account)];
        $empty = $name.$sort.$account.$bank === '';
        if (!$empty) {
            $bad = [];
            if ($name === '') $bad['name'] = 'Enter the name on the account.';
            if (!preg_match('/^\d{6}$/', $sort)) $bad['sort'] = 'A sort code has 6 numbers.';
            if (!preg_match('/^\d{8}$/', $account)) $bad['account'] = 'An account number has 8 numbers.';
            if ($bad) throw ValidationException::withMessages($bad);
        }
        $new = $empty ? null : ['name' => $name, 'sort' => implode('-', str_split($sort, 2)), 'account' => $account, 'bank' => $bank];
        $id = DB::table('ra_bank_transfer_settings')->orderBy('id')->value('id');
        $row = ['details_encrypted' => $new ? Crypt::encryptString(json_encode($new)) : null, 'updated_by' => $actor, 'updated_at' => now()];
        $id ? DB::table('ra_bank_transfer_settings')->where('id', $id)->update($row) : DB::table('ra_bank_transfer_settings')->insert($row + ['created_at' => now()]);
        self::audit($actor, null, $new ? 'bank_transfer.details_saved' : 'bank_transfer.details_removed', $new ? ['account_ends' => substr($account, -3)] : []);
    }

    public static function packs(bool $all = false)
    {
        return DB::table('ra_eva_topup_packs')->when(!$all, fn ($q) => $q->where('active', true))->orderBy('price_pence')->orderBy('id')->get();
    }

    public static function savePack(int $actor, ?int $id, int $pence, int $minutes, bool $active): void
    {
        $row = ['price_pence' => $pence, 'minutes' => $minutes, 'active' => $active, 'updated_at' => now()];
        if ($id) abort_unless(DB::table('ra_eva_topup_packs')->where('id', $id)->update($row), 404);
        else DB::table('ra_eva_topup_packs')->insert($row + ['created_at' => now()]);
        self::audit($actor, null, 'bank_transfer.topup_saved', array_diff_key($row, ['updated_at' => 1]));
    }

    // ---- the shop asks to pay ----

    /** The same form sent twice gives the same payment, not two. */
    public static function topup(int $shop, int $pack, int $actor, ?string $token = null): object
    {
        abort_unless(self::topupsOpen($shop), 404);
        $p = self::packs()->firstWhere('id', $pack) ?? abort(404);
        return self::locked($shop, fn () => self::sent($shop, $token) ?? self::create($shop, $actor, (int) $p->price_pence, ['kind' => 'topup', 'name' => 'Eva top-up: '.$p->minutes.' minutes', 'minutes' => $p->minutes, 'form_token' => $token]));
    }

    /** A shop that already asked for the plan, or has it, keeps the price it asked at when the plan's price goes up. */
    public static function priceFor(object $plan, ?object $request): int
    {
        return ($request->price_pence ?? 0) > 0 ? min((int) $request->price_pence, (int) $plan->price_pence) : (int) $plan->price_pence;
    }

    /** Saves the shop's choice and makes its first payment. Choosing again while one waits shows that one. */
    public static function plan(int $shop, int $plan, int $actor, ?string $token = null): object
    {
        abort_unless(self::plansOpen($shop), 404);
        $p = RaMarketingPlans::plans()->firstWhere('id', $plan);
        abort_unless($p && isset(self::TIERS[$p->key]), 404);
        if (!$p->price_pence) throw ValidationException::withMessages(['plan' => 'This plan has no price yet, so it can’t be chosen.']);
        return self::locked($shop, function () use ($shop, $p, $actor, $token) {
            if ($old = self::sent($shop, $token)) return $old;
            $open = RaMarketingPlans::openRequests($shop)->where('plan_id', $p->id);
            if ($open->contains('status', 'subscribed')) throw ValidationException::withMessages(['plan' => $p->name.' is already your plan.']);
            foreach ($open as $q) if ($w = self::waitingFor((int) $q->id)) return $w;
            $p->price_pence = self::priceFor($p, $open->first());
            RaMarketingPlans::choose($shop, $p, $actor);
            $q = RaMarketingPlans::openRequests($shop)->firstWhere('plan_id', $p->id);
            return self::create($shop, $actor, (int) $p->price_pence, ['kind' => 'plan', 'name' => self::planName($p), 'plan_request_id' => $q->id, 'period_no' => 1, 'form_token' => $token]);
        });
    }

    /** The shop changed its mind. A plan that is already running is stopped with us, not here. */
    public static function cancel(int $shop, int $id, int $actor): void
    {
        self::locked($shop, function () use ($shop, $id, $actor) {
            $p = DB::table('ra_bank_transfer_payments')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            if ($p->status !== 'waiting' || $p->period_no > 1) throw ValidationException::withMessages(['payment' => 'This payment can’t be cancelled here.']);
            self::mark($p, 'cancelled', $actor);
            if ($p->plan_request_id) DB::table('ra_marketing_plan_requests')->where('id', $p->plan_request_id)->where('status', 'requested')->update(['status' => 'cancelled', 'updated_at' => now()]);
        });
    }

    /** Plan choices that were taken back: their waiting payments go too. */
    public static function drop(array $requests, ?int $actor): void
    {
        if (!$requests || !self::ready()) return;
        foreach (DB::table('ra_bank_transfer_payments')->whereIn('plan_request_id', $requests)->where('status', 'waiting')->get() as $p) self::mark($p, 'cancelled', $actor);
    }

    public static function waitingFor(int $request): ?object
    {
        return self::ready() ? DB::table('ra_bank_transfer_payments')->where('plan_request_id', $request)->where('status', 'waiting')->orderByDesc('id')->first() : null;
    }

    private static function sent(int $shop, ?string $token): ?object
    {
        return $token ? DB::table('ra_bank_transfer_payments')->where('ra_shop_id', $shop)->where('form_token', $token)->first() : null;
    }

    private static function locked(int $shop, \Closure $do): mixed
    {
        return DB::transaction(function () use ($shop, $do) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->value('id') ?? abort(404);
            return $do();
        });
    }

    /** EVA, the shop's number and the payment's number: letters and numbers only, at most 18, as UK banks allow. */
    public static function reference(int $shop, int $number): string
    {
        return sprintf('EVA%04d%04d', $shop, $number);
    }

    /** The caller holds the shop's row, so two payments never get the same number. */
    private static function create(int $shop, ?int $actor, int $net, array $row): object
    {
        $t = DB::table('ra_bank_transfer_payments');
        if ($actor && (clone $t)->where('ra_shop_id', $shop)->where('status', 'waiting')->count() >= self::MOST_WAITING)
            throw ValidationException::withMessages(['payment' => 'You have '.self::MOST_WAITING.' payments waiting. Pay or cancel one of them first.']);
        $n = (int) (clone $t)->where('ra_shop_id', $shop)->max('number') + 1;
        while ((clone $t)->where('reference', self::reference($shop, $n))->exists()) $n++; // shop 10001's 1st payment reads like shop 1000's 10001st
        $bps = RaCompanyVat::rateOn(now('Europe/London')); $vat = RaCompanyVat::vatOn($net, $bps);
        $id = $t->insertGetId($row + ['ra_shop_id' => $shop, 'number' => $n, 'reference' => self::reference($shop, $n), 'net_pence' => $net, 'vat_rate_bps' => $bps, 'vat_pence' => $vat,
            'amount_pence' => $net + $vat, 'method' => 'bank', 'status' => 'waiting', 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        self::event($id, 'made', $actor);
        return DB::table('ra_bank_transfer_payments')->where('id', $id)->first();
    }

    // ---- the shop shows us that it paid ----

    private static function keepsPictures(): bool
    {
        return Schema::hasTable('ra_bank_transfer_pictures');
    }

    /** Payments this owner can send Eva a screenshot of. Never in the phone app, and not for our own people looking inside a shop. */
    public static function provable(User $u): array
    {
        if ($u->ra_role !== 'owner' || !$u->ra_shop_id || !empty($u->ra_support_grant_id) || !self::live() || RaAppWeb::inside() || !self::keepsPictures()) return [];
        return DB::table('ra_bank_transfer_payments')->where('ra_shop_id', $u->ra_shop_id)->whereIn('status', ['waiting', 'not_received'])->orderByDesc('id')->limit(self::MOST_WAITING)->get()
            ->map(fn ($p) => ['id' => (int) $p->id, 'reference' => $p->reference, 'amount' => self::money((int) $p->amount_pence)])->all();
    }

    /** Read and made smaller first, so a file that is no picture leaves nothing behind. */
    public static function readPicture(UploadedFile $f): string
    {
        try { return RaSellerIds::clean($f); }
        catch (\InvalidArgumentException $e) { throw ValidationException::withMessages(['file' => 'That picture could not be used. Send a JPG or PNG screenshot.']); }
    }

    /** It starts nothing: the payment waits until one of our people finds the money. After Not received it waits again, so it is looked at again. */
    public static function addPicture(int $shop, int $id, int $actor, string $jpeg): object
    {
        return self::locked($shop, function () use ($shop, $id, $actor, $jpeg) {
            $p = DB::table('ra_bank_transfer_payments')->where('ra_shop_id', $shop)->where('id', $id)->first() ?? abort(404);
            if (!in_array($p->status, ['waiting', 'not_received'], true)) throw ValidationException::withMessages(['payment' => $p->reference.' is not waiting any more, so nothing was sent.']);
            if (DB::table('ra_bank_transfer_pictures')->where('payment_id', $id)->count() >= self::MOST_PICTURES) throw ValidationException::withMessages(['payment' => 'We already have '.self::MOST_PICTURES.' screenshots of '.$p->reference.'.']);
            $name = bin2hex(random_bytes(20)).'.bin';
            if (!Storage::disk('local')->put("ra_bank_pictures/$id/$name", Crypt::encrypt($jpeg, false))) throw new \RuntimeException('The picture could not be saved.');
            DB::table('ra_bank_transfer_pictures')->insert(['payment_id' => $id, 'file' => $name, 'added_by' => $actor, 'created_at' => now()]);
            if ($p->status === 'not_received') DB::table('ra_bank_transfer_payments')->where('id', $id)->update(['status' => 'waiting', 'decided_by' => null, 'decided_at' => null, 'updated_at' => now()]);
            self::event($id, 'picture', $actor);
            return $p;
        });
    }

    /** The JPEG, for our own people only. */
    public static function picture(int $payment, int $id): string
    {
        $file = self::keepsPictures() ? DB::table('ra_bank_transfer_pictures')->where('payment_id', $payment)->where('id', $id)->value('file') : null;
        abort_unless($file && Storage::disk('local')->exists("ra_bank_pictures/$payment/$file"), 404);
        return Crypt::decrypt((string) Storage::disk('local')->get("ra_bank_pictures/$payment/$file"), false);
    }

    // ---- we look at the bank and press a button ----

    /**
     * @param ?string $by the name of the person in the CRM, who has no number here
     * @return string what to tell the person who pressed
     */
    public static function decide(int $id, ?int $actor, bool $received, ?string $by = null): string
    {
        $shop = (int) (DB::table('ra_bank_transfer_payments')->where('id', $id)->value('ra_shop_id') ?? abort(404));
        return self::locked($shop, function () use ($id, $actor, $received, $by) {
            $p = DB::table('ra_bank_transfer_payments')->where('id', $id)->lockForUpdate()->first();
            if ($p->status === 'received') return $p->reference.' was already marked Received. Nothing changed.';
            if (!$received) {
                if ($p->status !== 'waiting') return $p->reference.' is not waiting any more. Nothing changed.';
                self::mark($p, 'not_received', $actor, $by);
                self::bell($p, 'Payment not received', 'We have not found your payment '.$p->reference.' in our bank yet.');
                return $p->reference.' marked Not received. Nothing was started.';
            }
            self::mark($p, 'received', $actor, $by); // money can also turn up late, after Not received or Cancelled
            return $p->reference.' marked Received. '.self::start($p, $actor);
        });
    }

    /** The payment is in: give the shop what it paid for. */
    private static function start(object $p, ?int $actor): string
    {
        if ($p->kind === 'topup') {
            EvaTopups::add((int) $p->ra_shop_id, (int) $p->id, (int) $p->minutes * 60);
            self::bell($p, 'Paid', $p->minutes.' minutes with Eva are ready to use.');
            return $p->minutes.' minutes with Eva were added.';
        }
        $q = DB::table('ra_marketing_plan_requests as q')->join('ra_marketing_plans as p', 'p.id', '=', 'q.plan_id')->where('q.id', $p->plan_request_id)->lockForUpdate()->first(['q.id', 'q.ra_shop_id', 'q.status', 'p.key', 'p.name', 'p.service']);
        if (!$q) return 'Its plan is not there any more, so nothing was started.';
        if ($p->period_no > 1) {
            self::bell($p, 'Paid', 'Thank you. '.$p->name.' is paid.');
            return $q->status === 'subscribed' ? 'The plan carries on.' : 'The plan was stopped before, so it was not started again.';
        }
        $others = RaMarketingPlans::openRequests((int) $p->ra_shop_id)->where('status', 'subscribed')->whereIn('plan_id', RaMarketingPlans::sameService($q));
        if ($others->contains(fn ($o) => $o->id > $q->id)) return 'The shop has since moved to another plan, so this one was not started. Please speak to the shop.';
        DB::table('ra_marketing_plan_requests')->whereIn('id', $others->pluck('id'))->update(['status' => 'cancelled', 'decided_by' => $actor, 'decided_at' => now(), 'updated_at' => now()]);
        self::drop($others->pluck('id')->all(), $actor);
        DB::table('ra_marketing_plan_requests')->where('id', $q->id)->update(['status' => 'subscribed', 'decided_by' => $actor, 'decided_at' => now(), 'updated_at' => now()]);
        $from = CarbonImmutable::today('Europe/London');
        DB::table('ra_bank_transfer_payments')->where('id', $p->id)->update(['covers_from' => $from->toDateString(), 'covers_to' => $from->addMonthNoOverflow()->toDateString()]);
        self::tier((int) $p->ra_shop_id, self::TIERS[$q->key] ?? null, $actor);
        self::bell($p, 'Paid', 'Thank you. '.$p->name.' has started.');
        return $q->name.' has started.';
    }

    private static function tier(int $shop, ?string $tier, ?int $actor): void
    {
        if (!$tier || !AgentProSettings::ready()) return;
        $t = DB::table('ra_agent_pro_shops')->where('ra_shop_id', $shop);
        if ($tier === 'pro' && (clone $t)->value('tier') === 'pro_plus') return; // given more than this by hand
        DB::table('ra_agent_pro_shops')->updateOrInsert(['ra_shop_id' => $shop], ['tier' => $tier, 'updated_at' => now(), 'created_at' => now()]);
        self::audit($actor, $shop, 'agent_pro.tier', ['tier' => $tier, 'by' => 'bank_transfer']);
    }

    /** Super Admin cancelled a plan: no more payments for it, and what the payment switched on goes off. */
    public static function planStopped(int $request, int $actor): void
    {
        if (!self::ready()) return;
        self::drop([$request], $actor);
        $p = DB::table('ra_bank_transfer_payments')->where('plan_request_id', $request)->where('period_no', 1)->where('status', 'received')->whereNotNull('covers_from')->first();
        $key = $p ? DB::table('ra_marketing_plan_requests as q')->join('ra_marketing_plans as p', 'p.id', '=', 'q.plan_id')->where('q.id', $request)->value('p.key') : null;
        if (!$key || !AgentProSettings::ready()) return;
        if (DB::table('ra_agent_pro_shops')->where('ra_shop_id', $p->ra_shop_id)->where('tier', self::TIERS[$key] ?? '')->delete()) self::audit($actor, (int) $p->ra_shop_id, 'agent_pro.tier', ['tier' => null, 'by' => 'bank_transfer']);
    }

    // ---- every month ----

    /** The next month's payment, with a reference of its own, a few days before the month ends. One at a time: the last one must be paid first. */
    public static function renew(): int
    {
        if (!self::live() || self::keptFree()) return 0;
        $made = 0; $today = CarbonImmutable::today('Europe/London');
        $rows = DB::table('ra_bank_transfer_payments as b')->join('ra_marketing_plan_requests as q', 'q.id', '=', 'b.plan_request_id')->join('ra_shops as s', 's.id', '=', 'b.ra_shop_id')
            ->where('q.status', 'subscribed')->where('s.status', 'approved')->where('b.period_no', 1)->where('b.status', 'received')->whereNotNull('b.covers_from')->get(['b.*', 'q.price_pence']);
        foreach ($rows as $first) {
            if (!self::open((int) $first->ra_shop_id)) continue;
            $new = self::locked((int) $first->ra_shop_id, function () use ($first, $today) {
                $last = DB::table('ra_bank_transfer_payments')->where('plan_request_id', $first->plan_request_id)->orderByDesc('period_no')->first();
                $end = CarbonImmutable::parse(substr((string) $last->covers_to, 0, 10), 'Europe/London');
                if ($last->status !== 'received' || $end->gt($today->addDays((int) config('ra_bank_transfer.renew_days')))) return null;
                // Counted from the first day, so a plan begun on the 31st keeps to the end of each month. A month that is already over is not asked for.
                $start = CarbonImmutable::parse(substr((string) $first->covers_from, 0, 10), 'Europe/London');
                for ($n = 1; $start->addMonthsNoOverflow($n)->lt($end) || $start->addMonthsNoOverflow($n + 1)->lte($today); $n++);
                return self::create((int) $first->ra_shop_id, null, (int) $first->price_pence, ['kind' => 'plan', 'name' => $first->name, 'plan_request_id' => $first->plan_request_id, 'period_no' => $last->period_no + 1,
                    'covers_from' => $start->addMonthsNoOverflow($n)->toDateString(), 'covers_to' => $start->addMonthsNoOverflow($n + 1)->toDateString()]);
            });
            if (!$new) continue;
            self::bell($new, 'Your next payment', 'The payment for '.$new->name.' is ready, with a new reference.');
            $made++;
        }
        return $made;
    }

    // ---- lists ----

    public static function forShop(int $shop)
    {
        return self::ready() ? DB::table('ra_bank_transfer_payments')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(100)->get() : collect();
    }

    public static function waiting(): int
    {
        return self::ready() ? DB::table('ra_bank_transfer_payments')->where('status', 'waiting')->count() : 0;
    }

    /** Payments for our own people, with who pressed what. */
    public static function forStaff(bool $waiting, string $find = '')
    {
        $find = preg_replace('/[^A-Za-z0-9]/', '', $find);
        $rows = DB::table('ra_bank_transfer_payments as b')->leftJoin('ra_shops as s', 's.id', '=', 'b.ra_shop_id')
            ->when($find !== '', fn ($q) => $q->where('b.reference', 'like', '%'.strtoupper($find).'%'), fn ($q) => $waiting ? $q->where('b.status', 'waiting') : $q->where('b.status', '!=', 'waiting'))
            ->orderBy('b.id', $waiting && $find === '' ? 'asc' : 'desc')->limit(200)->get(['b.*', 's.name as shop']);
        $log = DB::table('ra_bank_transfer_events as e')->leftJoin('users as u', 'u.id', '=', 'e.actor_id')->whereIn('e.payment_id', $rows->pluck('id'))->orderBy('e.id')->get(['e.*', 'u.name as who'])->groupBy('payment_id');
        $pics = self::keepsPictures() ? DB::table('ra_bank_transfer_pictures')->whereIn('payment_id', $rows->pluck('id'))->orderBy('id')->get()->groupBy('payment_id') : [];
        return $rows->each(function ($r) use ($log, $pics) {
            $r->log = ($log[$r->id] ?? collect())->each(fn ($e) => $e->who = ($e->actor_name ?? null) ? $e->actor_name.' (CRM)' : $e->who);
            $r->pictures = $pics[$r->id] ?? collect();
        });
    }

    /** A plan's month has begun and its payment is not in. */
    public static function late(object $p): bool
    {
        return in_array($p->status, ['waiting', 'not_received'], true) && $p->covers_from && substr((string) $p->covers_from, 0, 10) < now('Europe/London')->toDateString();
    }

    // ---- small things ----

    private static function planName(object $p): string
    {
        return $p->name.', one month';
    }

    private static function mark(object $p, string $status, ?int $actor, ?string $by = null): void
    {
        DB::table('ra_bank_transfer_payments')->where('id', $p->id)->update(['status' => $status, 'decided_by' => $actor, 'decided_at' => now(), 'updated_at' => now()]);
        self::event((int) $p->id, $status, $actor, $by);
        self::audit($actor, (int) $p->ra_shop_id, 'bank_transfer.'.$status, ['payment' => (int) $p->id, 'reference' => $p->reference, 'amount_pence' => (int) $p->amount_pence] + ($by === null ? [] : ['crm_person' => $by]));
    }

    private static function event(int $payment, string $action, ?int $actor, ?string $by = null): void
    {
        DB::table('ra_bank_transfer_events')->insert(['payment_id' => $payment, 'actor_id' => $actor, 'action' => $action, 'created_at' => now()] + ($by === null ? [] : ['actor_name' => $by]));
    }

    /** The shop owner's bell. No prices in it: the bell is in the phone app too. */
    private static function bell(object $p, string $title, string $body): void
    {
        if (!Schema::hasTable('ra_user_notifications')) return;
        foreach (User::query()->where('ra_shop_id', $p->ra_shop_id)->where('ra_status', 'active')->where('ra_role', 'owner')->pluck('id') as $id)
            DB::table('ra_user_notifications')->insertOrIgnore(['user_id' => $id, 'ra_shop_id' => $p->ra_shop_id, 'kind' => 'bank-transfer', 'dedupe_key' => 'bank-'.$p->id.'-'.substr(md5($title), 0, 8), 'title' => $title,
                'body' => $body, 'path' => route('ra.billing.bank.show', $p->id, false), 'created_at' => now(), 'updated_at' => now()]);
    }

    private static function audit(?int $actor, ?int $shop, string $action, array $d): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($d), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function money(int $pence): string
    {
        return '£'.number_format($pence / 100, 2);
    }
}
