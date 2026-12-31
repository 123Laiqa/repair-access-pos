<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentPro\{AgentProSettings, EvaTopups, EvaVoice};
use App\Services\{RaBankTransfer as Bank, RaCompanyVat, RaKeepFree, RaMarketingPlans, RaPlatformAccounts};
use App\Support\TestCopy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Bank transfer for Eva top-ups and Repair Agent plans (owner, 31 Dec 2026). Made-up shops and bank details; Google is faked and no money moves. */
class RaBankTransferTest extends TestCase
{
    use RefreshDatabase;

    private const BANK = ['name' => 'Sample Company', 'sort' => '00-11-22', 'account' => '01234567', 'bank' => 'Sample Bank'];
    private int $shop; private User $owner; private User $other; private User $manager; private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['name' => 'auth_tokens/sample'])]);
        $shop = fn ($n) => RaShop::create(['name' => "Sample $n", 'slug' => "bank-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        $user = fn ($n, $role, $shop) => User::query()->forceCreate(['name' => "Person $n", 'email' => "bank-$n@example.test", 'password' => bcrypt('test-password-123456'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        $this->shop = $shop('one'); $two = $shop('two');
        [$this->owner, $this->manager, $this->other, $this->admin] = [$user('owner', 'owner', $this->shop), $user('manager', 'manager', $this->shop), $user('other', 'owner', $two), $user('admin', 'super_admin', null)];
        config(['ra_bank_transfer.shops' => 'all', 'ra_marketing.enabled' => true, 'ra_marketing.plans' => true, 'ra_keep_free.default' => false, 'ra_agent_pro.enabled' => true, 'ra_platform_accounts.enabled' => true,
            'ra_agent_pro.voice_shops' => 'all', 'ra_agent_pro.voice_long_shops' => '0', 'ra_agent_pro.voice_shop_minutes' => '', 'ra_agent_pro.voice_testing' => true]);
        RaPlatformAccounts::save('gemini', ['api_key' => 'sample-key'], $this->admin->id);
    }

    private function ready(): void
    {
        Bank::saveDetails($this->admin->id, ...self::BANK);
        Bank::savePack($this->admin->id, null, 1234, 60, true);
    }

    private function plan(string $key): int
    {
        return (int) DB::table('ra_marketing_plans')->where('key', $key)->value('id');
    }

    private function buy(string $kind, int $item, ?User $u = null, ?string $token = null): object
    {
        $this->actingAs($u ?? $this->owner)->post('/pos/billing/bank', ['kind' => $kind, 'item' => $item, 'token' => $token ?? (string) Str::uuid()])->assertRedirect()->assertSessionHasNoErrors();
        return DB::table('ra_bank_transfer_payments')->orderByDesc('id')->first();
    }

    private function answer(object $p, string $answer = 'received', ?User $u = null)
    {
        return $this->actingAs($u ?? $this->admin)->from('/admin/billing/bank')->post("/admin/billing/bank/{$p->id}", ['answer' => $answer]);
    }

    private function pack(): int
    {
        return (int) DB::table('ra_eva_topup_packs')->value('id');
    }

    private function stateOf(object $p): string
    {
        return DB::table('ra_bank_transfer_payments')->where('id', $p->id)->value('status');
    }

    public function test_off_for_every_shop_until_it_is_switched_on(): void
    {
        $this->assertSame('', (require base_path('config/ra_bank_transfer.php'))['shops']);
        $this->ready();
        foreach (['', '0'] as $off) {
            config(['ra_bank_transfer.shops' => $off]);
            $this->actingAs($this->owner)->get('/pos/billing/bank')->assertNotFound();
            $this->post('/pos/billing/bank', ['kind' => 'topup', 'item' => $this->pack()])->assertNotFound();
            $this->get('/pos/marketing/plans')->assertOk()->assertSee('Choose Eva Lite')->assertDontSee('bank transfer');
            $this->get('/pos/billing')->assertOk()->assertDontSee('bank transfer');
            $this->actingAs($this->admin)->get('/admin/billing/bank')->assertNotFound();
            $this->get('/admin')->assertOk()->assertDontSee('Bank payments');
        }
        // On for one shop only.
        config(['ra_bank_transfer.shops' => (string) $this->shop]);
        $this->actingAs($this->other)->get('/pos/billing/bank')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/billing/bank')->assertOk();
        $this->assertSame(0, DB::table('ra_bank_transfer_payments')->count());
    }

    public function test_the_owner_types_the_bank_details_and_nothing_is_offered_before_that(): void
    {
        $this->assertSame([0, 0], [DB::table('ra_bank_transfer_settings')->count(), DB::table('ra_eva_topup_packs')->count()]); // no details and no prices come with the code
        $this->actingAs($this->owner)->get('/pos/marketing/plans')->assertOk()->assertDontSee('Pay by bank transfer');
        $this->get('/pos/billing/bank')->assertNotFound();
        $this->post('/pos/billing/bank', ['kind' => 'plan', 'item' => $this->plan('agent-lite')])->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/billing/bank')->assertOk()->assertSee('Our bank details are not filled in.');

        $save = fn (array $d, string $pw = 'test-password-123456') => $this->from('/admin/billing/bank/setup')->post('/admin/billing/bank/setup/details', $d + ['current_password' => $pw]);
        foreach ([$this->owner, $this->manager] as $u) { $this->actingAs($u); $save(self::BANK)->assertForbidden(); $this->get('/admin/billing/bank/setup')->assertForbidden(); }
        $this->actingAs($this->admin);
        $save(self::BANK, 'wrong')->assertSessionHasErrors('current_password');
        $save(['sort' => '12-34', 'account' => '123'])->assertSessionHasErrors(['name', 'sort', 'account']);
        $this->assertNull(Bank::details());
        $save(['sort' => '001122'] + self::BANK)->assertSessionHasNoErrors();
        $this->assertSame(self::BANK, Bank::details());
        // Locked in the database, and the record of the change does not hold the number.
        $this->assertStringNotContainsString('01234567', (string) DB::table('ra_bank_transfer_settings')->value('details_encrypted'));
        $this->assertStringNotContainsString('01234567', DB::table('ra_audit_logs')->pluck('details')->implode(' '));
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'bank_transfer.details_saved')->where('actor_id', $this->admin->id)->count());

        // Plans can be paid for now. Top-ups wait for the owner's own prices.
        $this->actingAs($this->owner)->get('/pos/billing/bank')->assertOk()->assertSee('Eva plans')->assertDontSee('Top up Eva');
        $this->actingAs($this->admin)->post('/admin/billing/bank/setup/top-ups', ['price' => 'ten', 'minutes' => 0])->assertSessionHasErrors(['price', 'minutes']);
        $this->post('/admin/billing/bank/setup/top-ups', ['price' => '12.34', 'minutes' => 60, 'active' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get('/pos/billing/bank')->assertSee('Top up Eva')->assertSee('£12.34')->assertSee('60 minutes with Eva');
        // Emptying the boxes takes the option away again.
        $this->actingAs($this->admin); $save(['name' => '', 'sort' => '', 'account' => '', 'bank' => ''])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get('/pos/marketing/plans')->assertDontSee('Pay by bank transfer');
    }

    public function test_a_top_up_shows_what_to_send_and_counts_only_after_received(): void
    {
        $this->ready();
        $this->actingAs($this->manager)->get('/pos/billing/bank')->assertForbidden();
        $this->post('/pos/billing/bank', ['kind' => 'topup', 'item' => $this->pack()])->assertForbidden();
        $p = $this->buy('topup', $this->pack(), null, $token = (string) Str::uuid());
        $this->assertSame([sprintf('EVA%04d0001', $this->shop), 1234, 'waiting'], [$p->reference, (int) $p->amount_pence, $p->status]);
        $this->assertSame($p->id, $this->buy('topup', $this->pack(), null, $token)->id); // the same press twice is one payment
        $page = $this->get("/pos/billing/bank/{$p->id}")->assertOk()->assertSee('Waiting for your payment')->assertSee('£12.34')->assertSee($p->reference)->assertSee('Sample Company')->assertSee('00-11-22')->assertSee('01234567')->getContent();
        foreach ([$p->reference, '12.34', '00-11-22', '01234567', 'Sample Company'] as $copy) $this->assertStringContainsString('data-copy="'.$copy.'"', $page);
        $two = $this->buy('topup', $this->pack()); // a new payment, a new reference
        $this->assertSame(sprintf('EVA%04d0002', $this->shop), $two->reference);
        $this->assertSame(0, EvaTopups::left($this->shop));

        // Another shop sees none of it, and its people can't answer.
        $this->actingAs($this->other)->get("/pos/billing/bank/{$p->id}")->assertNotFound();
        $this->post("/pos/billing/bank/{$p->id}/cancel")->assertNotFound();
        foreach ([$this->owner, $this->manager, $this->other] as $u) $this->answer($p, 'received', $u)->assertForbidden();

        $this->actingAs($this->admin)->get('/admin/billing/bank')->assertOk()->assertSee('Sample one')->assertSee($p->reference)->assertSee('£12.34')->assertSee('Not received');
        $this->get('/admin')->assertSee('Bank payments (2)');
        $this->answer($p, 'not_received')->assertRedirect('/admin/billing/bank');
        $this->assertSame([0, 'not_received'], [EvaTopups::left($this->shop), $this->stateOf($p)]);
        $this->actingAs($this->owner)->get("/pos/billing/bank/{$p->id}")->assertSee('Payment not received');
        // The money came late. A member of our staff who is named may answer; pressing twice adds it once.
        $helper = User::query()->forceCreate(['name' => 'Helper Sample', 'email' => 'helper@example.test', 'password' => bcrypt('test-password-123456'), 'ra_shop_id' => null, 'ra_role' => 'staff', 'ra_status' => 'active']);
        $this->answer($p, 'received', $helper)->assertForbidden();
        config(['ra_bank_transfer.staff_user_ids' => [$helper->id, $this->manager->id]]);
        $this->answer($p, 'received', $this->manager)->assertForbidden(); // someone from a shop never may
        $this->answer($p, 'received', $helper)->assertSessionHas('message', fn ($m) => str_contains($m, '60 minutes with Eva were added'));
        $this->answer($p, 'received', $helper); $this->answer($p, 'not_received');
        $this->assertSame([3600, 'received', $helper->id], [EvaTopups::left($this->shop), $this->stateOf($p), (int) DB::table('ra_bank_transfer_payments')->where('id', $p->id)->value('decided_by')]);
        $this->assertSame(['made', 'not_received', 'received'], DB::table('ra_bank_transfer_events')->where('payment_id', $p->id)->orderBy('id')->pluck('action')->all());
        $this->actingAs($helper)->get('/admin/billing/bank?show=done')->assertOk()->assertSee('Not received: Person admin')->assertSee('Received: Helper Sample')->assertDontSee('Bank details and top-ups');
        $this->get('/admin/billing/bank/setup')->assertForbidden();
        $this->actingAs($this->owner)->get("/pos/billing/bank/{$p->id}")->assertSee('Paid')->assertDontSee('01234567');
        $this->get('/pos/billing/bank')->assertSee('Paid')->assertSee('Waiting for your payment')->assertSee('60 topped-up minutes');
        $this->assertSame(1, DB::table('ra_user_notifications')->where('user_id', $this->owner->id)->where('title', 'Paid')->count());

        // The shop can cancel one it has not paid. Its reference is not used again.
        $this->post("/pos/billing/bank/{$two->id}/cancel")->assertRedirect('/pos/billing/bank');
        $this->assertSame('cancelled', $this->stateOf($two));
        $this->assertSame(sprintf('EVA%04d0003', $this->shop), $this->buy('topup', $this->pack())->reference);
        // Payments stay in reach after the option is switched off.
        config(['ra_bank_transfer.shops' => '']);
        $this->get('/pos/billing/bank')->assertOk()->assertDontSee('Top up Eva'); $this->actingAs($this->admin)->get('/admin/billing/bank')->assertOk();
    }

    public function test_topped_up_minutes_are_used_after_the_usual_ones_and_only_by_the_owner(): void
    {
        $this->ready();
        $talk = function (int $s, string $mode = 'live') {
            $c = $this->actingAs($this->owner)->postJson('/pos/eva/start', ['mode' => $mode])->assertOk()->json('call'); $this->travel($s)->seconds();
            return $this->postJson('/pos/eva/end', ['call' => $c, 'talked' => $s])->assertOk()->json('left');
        };
        Carbon::setTestNow('2026-12-31 10:00:00');
        $talk(300); $talk(240);
        $this->answer($this->buy('topup', $this->pack()));
        $this->assertSame(['live' => 60 + 3600, 'ptt' => 600 + 3600], $this->actingAs($this->owner)->postJson('/pos/eva/end', ['call' => (string) Str::uuid()])->json('left'));
        $this->assertSame(60, EvaVoice::personLeft($this->owner)); // the usual minutes are counted as before
        $this->assertSame(3600 - 40, $talk(100)['live']); // 60 usual, 40 topped up
        $this->assertSame([600, 3560], [(int) DB::table('ra_agent_pro_use')->where('ra_shop_id', $this->shop)->value('voice_seconds'), EvaTopups::left($this->shop)]);
        $this->assertFalse(EvaVoice::limits($this->shop)['live']['off']);
        $this->assertSame(300, $this->actingAs($this->owner)->postJson('/pos/eva/start')->json('seconds'));
        $this->assertSame(3260, EvaTopups::left($this->shop)); // held while the call runs
        // A new day: the usual minutes come first again, and the top-up has not run out.
        $this->travel(1)->days();
        $this->assertSame(540 + 3260, $talk(60)['live']);
        // Google gives no pass: nothing is taken.
        DB::table('ra_agent_pro_use')->where('day', now()->toDateString())->update(['voice_seconds' => 600]);
        Http::swap(new \Illuminate\Http\Client\Factory); Http::fake(['generativelanguage.googleapis.com/*' => Http::response([], 500)]);
        $this->postJson('/pos/eva/start')->assertStatus(502);
        $this->assertSame(3260, EvaTopups::left($this->shop));
        $this->assertSame([0, 0], [EvaTopups::forPerson($this->manager), EvaTopups::left((int) $this->other->ra_shop_id)]);
    }

    public function test_a_plan_starts_when_its_payment_is_received(): void
    {
        $this->ready();
        $this->assertSame([999, 1999, 3999, 9999], DB::table('ra_marketing_plans')->where('key', 'like', 'agent-%')->orderBy('sort')->pluck('price_pence')->map(fn ($p) => (int) $p)->all());
        $this->actingAs($this->owner)->get('/pos/marketing/plans')->assertOk()->assertSee('Pay for Eva Lite by bank transfer')->assertDontSee('Choose Eva Lite');
        $this->actingAs($this->manager)->get('/pos/marketing/plans')->assertOk()->assertDontSee('Pay by bank transfer');
        $seo = (int) DB::table('ra_marketing_plans')->where('key', 'local-seo-ai')->value('id');
        $this->actingAs($this->owner)->post('/pos/billing/bank', ['kind' => 'plan', 'item' => $seo])->assertNotFound(); // only the four plans

        $lite = $this->buy('plan', $this->plan('agent-lite'));
        $this->assertSame([999, 'Eva Lite, one month'], [(int) $lite->amount_pence, $lite->name]);
        $this->assertSame($lite->id, $this->buy('plan', $this->plan('agent-lite'))->id); // still waiting: the same payment
        $this->get('/pos/marketing/plans')->assertSee('Waiting for your payment')->assertSee("/pos/billing/bank/{$lite->id}", false);
        $this->assertNull(AgentProSettings::tier($this->shop)); $this->assertFalse(RaMarketingPlans::subscribed($this->shop));
        // Super Admin can't start it by the side door while the payment waits.
        $this->actingAs($this->admin)->get('/admin/marketing/plans')->assertSee('Waiting for bank transfer '.$lite->reference)->assertDontSee('Mark subscribed');
        $this->post('/admin/marketing/plan-requests/'.$lite->plan_request_id, ['status' => 'subscribed'])->assertSessionHasErrors('status');
        $this->assertNull(AgentProSettings::tier($this->shop));

        // The shop changes its mind: the first payment goes, the second has a new reference.
        $plus = $this->buy('plan', $this->plan('agent-plus'));
        $this->assertSame(['cancelled', 'waiting'], [$this->stateOf($lite), $this->stateOf($plus)]); $this->assertNotSame($lite->reference, $plus->reference);
        $this->answer($plus)->assertSessionHas('message', fn ($m) => str_contains($m, 'Plus has started'));
        $this->assertSame('premium', AgentProSettings::tier($this->shop)['key']); $this->assertTrue(RaMarketingPlans::subscribed($this->shop)); $this->assertNull(AgentProSettings::tier((int) $this->other->ra_shop_id));
        $this->actingAs($this->owner)->get('/pos/marketing/plans')->assertSee('Your plan');
        $this->post('/pos/billing/bank', ['kind' => 'plan', 'item' => $this->plan('agent-plus')])->assertSessionHasErrors('plan');
        // Money for the older choice turns up after all: it is recorded, and the newer plan stays.
        $this->answer($lite)->assertSessionHas('message', fn ($m) => str_contains($m, 'not started')); $this->assertSame('premium', AgentProSettings::tier($this->shop)['key']);
        // Moving up replaces the plan.
        $this->answer($this->buy('plan', $this->plan('agent-pro')));
        $this->assertSame('pro', AgentProSettings::tier($this->shop)['key']);
        $this->assertSame([$this->plan('agent-pro')], RaMarketingPlans::openRequests($this->shop)->pluck('plan_id')->map(fn ($i) => (int) $i)->all());
        // Super Admin stops it: the tier goes, and no more payments are made.
        $this->actingAs($this->admin)->post('/admin/marketing/plan-requests/'.RaMarketingPlans::latestRequest($this->shop)->id, ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->assertNull(AgentProSettings::tier($this->shop));
        $this->travel(40)->days(); $this->assertSame(0, Bank::renew());
    }

    public function test_every_month_gets_its_own_payment_and_reference(): void
    {
        $this->ready();
        Carbon::setTestNow('2027-01-31 09:00:00');
        $first = $this->buy('plan', $this->plan('agent-standard')); $this->answer($first);
        $row = fn () => DB::table('ra_bank_transfer_payments')->orderByDesc('id')->first(); $days = fn ($p) => [substr($p->covers_from, 0, 10), substr($p->covers_to, 0, 10)];
        $this->assertSame(['2027-01-31', '2027-02-28'], $days($row()));
        $this->assertSame(0, Bank::renew());
        Carbon::setTestNow('2027-02-21 09:00:00');
        $this->artisan('ra:bank-renewals')->assertSuccessful(); $this->assertSame(0, Bank::renew()); // made once
        $feb = $row(); $this->assertSame(['2027-02-28', '2027-03-31'], $days($feb));
        $this->assertSame([sprintf('EVA%04d0002', $this->shop), 1999, 'waiting', null], [$feb->reference, (int) $feb->amount_pence, $feb->status, $feb->created_by]);
        $this->actingAs($this->owner)->get("/pos/billing/bank/{$feb->id}")->assertOk()->assertSee('28 Feb 2027 to 30 Mar 2027'); $this->post("/pos/billing/bank/{$feb->id}/cancel")->assertSessionHasErrors('payment');
        // Not paid in time: it shows as late, the plan is not cut off by itself, and no second one is made.
        Carbon::setTestNow('2027-03-28 09:00:00'); $this->assertSame(0, Bank::renew());
        $this->actingAs($this->admin)->get('/admin/billing/bank')->assertSee('Late'); $this->assertSame('standard', AgentProSettings::tier($this->shop)['key']);
        $this->answer($feb)->assertSessionHas('message', fn ($m) => str_contains($m, 'carries on'));
        $this->assertSame(1, Bank::renew()); $this->assertSame(['2027-03-31', '2027-04-30'], $days($row()));
        // Months that passed while nothing was charged are not asked for later.
        $this->answer($row()); RaKeepFree::set(true, $this->admin->id); Carbon::setTestNow('2027-07-15 09:00:00'); $this->assertSame(0, Bank::renew());
        RaKeepFree::set(false, $this->admin->id); $this->assertSame(1, Bank::renew()); $this->assertSame(['2027-06-30', '2027-07-31'], $days($row()));
        $this->assertSame(4, DB::table('ra_bank_transfer_payments')->distinct()->count('reference'));
    }

    public function test_references_fit_uk_banks_and_are_never_used_twice(): void
    {
        $this->assertSame('EVA00080001', Bank::reference(8, 1));
        foreach ([[1, 1], [44, 9999], [10001, 1], [9999999, 99999999]] as [$s, $n]) $this->assertMatchesRegularExpression('/^[A-Z0-9]{1,18}$/', Bank::reference($s, $n));
        $this->ready();
        // Another shop's payment that would read the same is stepped over.
        DB::table('ra_bank_transfer_payments')->insert(['ra_shop_id' => 999, 'number' => 1, 'reference' => Bank::reference($this->shop, 1), 'kind' => 'topup', 'name' => 'Sample', 'net_pence' => 1, 'amount_pence' => 1, 'status' => 'cancelled']);
        $this->assertSame(Bank::reference($this->shop, 2), $this->buy('topup', $this->pack())->reference);
        foreach (range(1, 9) as $_) $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class)->buy('topup', $this->pack());
        $this->post('/pos/billing/bank', ['kind' => 'topup', 'item' => $this->pack()])->assertSessionHasErrors('payment'); // ten waiting is enough
        $refs = DB::table('ra_bank_transfer_payments')->pluck('reference'); $this->assertSame($refs->count(), $refs->unique()->count());
    }

    public function test_not_offered_where_nothing_may_be_charged_or_eva_is_off(): void
    {
        $this->ready();
        $this->assertTrue(Bank::plansOpen($this->shop)); $this->assertTrue(Bank::topupsOpen($this->shop));
        config(['ra_agent_pro.voice_shops' => '0']); $this->assertFalse(Bank::topupsOpen($this->shop)); $this->assertTrue(Bank::plansOpen($this->shop)); config(['ra_agent_pro.voice_shops' => 'all']);
        RaKeepFree::set(true, $this->admin->id); $this->assertFalse(Bank::open($this->shop));
        $this->actingAs($this->admin)->get('/admin/billing/bank')->assertSee('Keep it free is on'); RaKeepFree::set(false, $this->admin->id);
        DB::table('ra_shops')->where('id', $this->shop)->update(['test_copy' => true]); TestCopy::flush(); $this->assertFalse(Bank::open($this->shop));
        DB::table('ra_shops')->where('id', $this->shop)->update(['test_copy' => false]); TestCopy::flush();
        foreach (['ra.billing.bank', 'ra.billing.bank.pay', 'ra.billing.bank.show', 'ra.billing.bank.cancel'] as $n) $this->assertTrue(\App\Services\RaAppWeb::leftOut('/'.str_replace('{id}', '1', app('router')->getRoutes()->getByName($n)->uri())), $n); // never in the phone app
    }

    public function test_it_can_be_offered_while_everything_else_is_kept_free(): void
    {
        $this->assertFalse((require base_path('config/ra_bank_transfer.php'))['while_free']);
        $this->ready(); RaKeepFree::set(true, $this->admin->id);
        $this->actingAs($this->owner)->get('/pos/marketing/plans')->assertOk()->assertSee('Free for now')->assertDontSee('by bank transfer');
        config(['ra_bank_transfer.while_free' => true]);
        $this->assertTrue(Bank::topupsOpen($this->shop)); $this->assertTrue(RaKeepFree::on());
        $this->get('/pos/marketing/plans')->assertOk()->assertDontSee('Free for now')->assertSee('by bank transfer');
        $this->actingAs($this->admin)->get('/admin/billing/bank')->assertOk()->assertDontSee('Keep it free is on');
        $this->assertSame([], app(\App\Services\RaSubscriptions::class)->due(\Carbon\CarbonImmutable::now())); // POS subscriptions stay uncollected
        Bank::saveDetails($this->admin->id, '', '', '', ''); $this->assertFalse(Bank::open($this->shop)); // still hidden without our bank details
    }

    public function test_a_shop_that_paid_for_a_plan_gets_the_plans_minutes_while_eva_is_tested(): void
    {
        $this->ready(); $left = fn (User $u) => \App\Services\AgentPro\EvaVoice::secondsLeft((int) $u->ra_shop_id);
        $this->assertSame(600, $left($this->owner));
        $this->answer($this->buy('plan', $this->plan('agent-lite'))); $this->assertSame(600, $left($this->owner)); // never less than the shops that pay nothing
        $p = $this->buy('plan', $this->plan('agent-pro')); $this->assertSame(600, $left($this->owner));
        $this->answer($p); $this->assertGreaterThan(600, $left($this->owner)); $this->assertSame(600, $left($this->other));
        DB::table('ra_agent_pro_shops')->updateOrInsert(['ra_shop_id' => $this->other->ra_shop_id], ['tier' => 'pro', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(600, $left($this->other)); // a plan we gave by hand keeps the test limit
        config(['ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => 'all']); $this->actingAs($this->owner)->get('/pos/agent')->assertOk();
    }

    public function test_vat_is_added_as_on_our_statements(): void
    {
        $this->ready();
        app(RaCompanyVat::class)->save($this->admin->id, true, 'GB123456789', now()->subDay()->toDateString());
        $p = $this->buy('plan', $this->plan('agent-lite'));
        $this->assertSame([999, 200, 1199], [(int) $p->net_pence, (int) $p->vat_pence, (int) $p->amount_pence]);
        $this->get("/pos/billing/bank/{$p->id}")->assertSee('£11.99')->assertSee('£2.00 VAT');
    }

    public function test_when_the_trial_is_over_eva_offers_the_plans_and_the_one_picked_is_paid_by_bank_transfer(): void
    {
        config(['ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => 'all', 'ra_agent_typed.shops' => '', 'ra_agent_typed.trial_shops' => 'all']);
        $say = function (string $words, ?User $u = null, ?int $chat = null) { $this->travel(6)->seconds(); return $this->actingAs($u ?? $this->owner)->postJson('/pos/agent/messages', ['body' => $words, 'chat' => $chat, 'token' => (string) Str::uuid()])->assertOk(); };
        $cards = fn ($r) => collect($r->json('messages'))->where('data.type', 'plans')->values();
        $r = $say('Upgrade'); $this->assertNull($r->json('trial.offer')); $this->assertCount(0, $cards($r)); $this->assertStringContainsString('answer here with the plans', json_encode($r->json('messages'))); // no bank details yet
        $this->ready();
        $card = $cards($r = $say('Upgrade'))->last()['data']; $this->assertNull($r->json('go'));
        $this->assertSame(['Eva Lite', 'Eva Standard', 'Eva Plus', 'Eva Pro'], array_column($card['plans'], 'name')); $this->assertSame(['£9.99 a month', '£19.99 a month', '£39.99 a month', '£99.99 a month'], array_column($card['plans'], 'price'));
        DB::table('ra_agent_shops')->updateOrInsert(['ra_shop_id' => $this->shop], ['share' => true, 'typed_from' => now()->subDays(30)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        // Whatever is typed after the end, the plans are offered: once a day, and only to the owner.
        $r = $say('Is the shop doing well?')->assertJsonPath('trial.over', true); $this->assertCount(1, $cards($r)); $this->assertStringContainsString('pay by bank transfer', $cards($r)[0]['text']); $this->assertSame($card['plans'], $r->json('trial.offer.plans'));
        $this->assertCount(1, $cards($say('And today?', null, $r->json('chat'))));
        $this->travel(1)->days(); $this->assertCount(2, $cards($say('And now?', null, $r->json('chat'))));
        $m = $say('Is the shop doing well?', $this->manager)->assertJsonPath('trial.offer', null); $this->assertCount(0, $cards($m));
        $this->actingAs($this->owner)->postJson('/pos/eva/start', ['mode' => 'live'])->assertStatus(429);
        // Picked in the card: its own reference and our bank details, then the card leads back to that payment.
        $this->actingAs($this->owner)->post($card['pay'], ['kind' => 'plan', 'item' => $card['plans'][1]['id']])->assertRedirect(); $p = DB::table('ra_bank_transfer_payments')->first();
        $this->get("/pos/billing/bank/{$p->id}")->assertOk()->assertSee('£19.99')->assertSee($p->reference)->assertSee('01234567');
        $this->assertSame([null, "/pos/billing/bank/{$p->id}", null, null], array_column($say('Upgrade')->json('trial.offer.plans'), 'due'));
        $this->answer($p); $this->assertNull(\App\Services\AgentChat\RaAgentTrial::of($this->shop));
        $r = $this->actingAs($this->owner)->getJson('/pos/agent/state?chat='.$r->json('chat'))->assertOk()->assertJsonPath('trial', null); $this->assertCount(0, $cards($r)); // old cards offer nothing any more
    }

    public function test_a_shop_that_asked_at_the_old_price_pays_that_price_each_month(): void
    {
        $this->ready(); $plan = DB::table('ra_marketing_plans')->where('key', 'agent-lite')->value('id'); $now = ['created_at' => now(), 'updated_at' => now()];
        DB::table('ra_marketing_plan_requests')->insert(['ra_shop_id' => $this->shop, 'plan_id' => $plan, 'requested_by' => $this->owner->id, 'status' => 'requested', 'price_pence' => 900] + $now);
        $this->assertSame('£9 a month', Bank::offer($this->owner)['plans'][0]['price']); $this->assertSame('£19.99 a month', Bank::offer($this->owner)['plans'][1]['price']);
        $p = Bank::plan($this->shop, (int) $plan, $this->owner->id); $this->assertSame([900, 'Eva Lite, one month'], [(int) $p->amount_pence, $p->name]);
        $this->answer($p, 'not_received'); $p = Bank::plan($this->shop, (int) $plan, $this->owner->id); $this->assertSame(900, (int) $p->amount_pence);
        $this->answer($p); $this->travel(30)->days(); $this->assertSame(1, Bank::renew()); $this->assertSame([900, 2], [(int) ($n = DB::table('ra_bank_transfer_payments')->orderByDesc('id')->first())->amount_pence, (int) $n->period_no]);
        DB::table('ra_marketing_plans')->where('id', $plan)->update(['price_pence' => 700]); $this->assertSame(700, Bank::priceFor(DB::table('ra_marketing_plans')->find($plan), (object) ['price_pence' => 900])); // never more than today's price
    }

    public function test_the_chat_offers_no_plans_where_nothing_may_be_charged(): void
    {
        config(['ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => 'all', 'ra_agent_typed.shops' => '', 'ra_agent_typed.trial_shops' => 'all']); $this->ready();
        $this->assertNotNull(Bank::offer($this->owner)); $this->assertNull(Bank::offer($this->manager));
        config(['ra_bank_transfer.shops' => '0']); $this->assertNull(Bank::offer($this->owner)); config(['ra_bank_transfer.shops' => 'all', 'ra_marketing.plans' => false]); $this->assertNull(Bank::offer($this->owner));
        config(['ra_marketing.plans' => true]); RaKeepFree::set(true, $this->admin->id); $this->assertNull(Bank::offer($this->owner));
    }

    // ---- the screenshot in the chat with Eva, and the CRM (owner, on the same call) ----

    private function chatOn(): void
    {
        config(['ra_agent_chat.shops' => 'all', 'ra_support_chat.enabled' => true, 'services.crm.installation' => 'sample-pos', 'services.crm.secret' => 'sample-crm-secret', 'ra_bank_transfer.crm' => true]);
        \Illuminate\Support\Facades\Storage::fake('local');
    }

    private function proof(object $p, ?User $u = null, ?string $token = null, $file = null)
    {
        return $this->actingAs($u ?? $this->owner)->post('/pos/agent/payment', ['file' => $file ?? \Illuminate\Http\UploadedFile::fake()->image('shot.png', 900, 2400), 'payment' => $p->id, 'token' => $token ?? (string) Str::uuid()], ['Accept' => 'application/json']);
    }

    private function crm(string $method, string $path = '', array $body = [], string $secret = 'sample-crm-secret')
    {
        $path = '/api/v1/bank-payments'.$path; $json = $method === 'GET' ? '' : json_encode($body); $ts = (string) time();
        return $this->call($method, $path, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_RA_INSTALLATION' => 'sample-pos', 'HTTP_X_RA_TIMESTAMP' => $ts,
            'HTTP_X_RA_SIGNATURE' => hash_hmac('sha256', "$ts\n$method\n$path\n".hash('sha256', $json), $secret)], $json);
    }

    public function test_the_owner_sends_eva_a_screenshot_and_it_starts_nothing(): void
    {
        $this->ready(); $this->chatOn(); $disk = \Illuminate\Support\Facades\Storage::disk('local');
        $p = $this->buy('topup', $this->pack()); $token = (string) Str::uuid();
        $this->get("/pos/billing/bank/{$p->id}")->assertOk()->assertSee('Send Eva a screenshot');
        $this->get('/pos/agent')->assertOk()->assertSee('"pays":[{"id":'.$p->id.',"reference":"'.$p->reference.'"', false);
        $j = $this->proof($p, null, $token)->assertOk();
        $said = collect($j->json('messages'));
        $this->assertSame('Screenshot of my payment '.$p->reference, $said->firstWhere('from', 'me')['text']);
        $this->assertStringContainsString($p->reference, $said->last()['text']); $this->assertStringContainsString('£12.34', $said->last()['text']);
        $this->proof($p, null, $token)->assertOk(); // the same one sent twice is kept once
        $this->assertSame(1, DB::table('ra_bank_transfer_pictures')->count());
        $this->assertSame('waiting', $this->stateOf($p)); $this->assertSame(0, EvaTopups::left($this->shop));
        $files = $disk->allFiles('ra_bank_pictures'); $this->assertCount(1, $files);
        $this->assertFalse(@getimagesizefromstring($disk->get($files[0]))); // encrypted
        $this->get("/pos/billing/bank/{$p->id}")->assertSee('You sent a screenshot on');
        // Super Admin sees it too, nobody from a shop does.
        $pic = DB::table('ra_bank_transfer_pictures')->value('id'); $url = "/admin/billing/bank/{$p->id}/picture/$pic";
        $this->actingAs($this->admin)->get('/admin/billing/bank')->assertOk()->assertSee('Open screenshot')->assertSee('Screenshot sent: Person owner');
        $r = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg'); $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($r->getContent())[2]);
        $this->get('/admin/billing/bank/'.($p->id + 1)."/picture/$pic")->assertNotFound();
        foreach ([$this->owner, $this->other, $this->manager] as $u) $this->actingAs($u)->get($url)->assertForbidden();
    }

    public function test_only_the_owner_of_a_waiting_payment_can_send_one(): void
    {
        $this->ready(); $this->chatOn();
        $p = $this->buy('topup', $this->pack());
        $this->proof($p, $this->other)->assertNotFound();
        $this->proof($p, $this->manager)->assertForbidden();
        $this->proof($p, null, null, \Illuminate\Http\UploadedFile::fake()->create('a.pdf', 20, 'application/pdf'))->assertStatus(422)->assertJsonValidationErrors('file');
        $this->assertSame(0, DB::table('ra_support_chat_messages')->count());
        config(['ra_bank_transfer.shops' => '0']); $this->proof($p)->assertNotFound(); config(['ra_bank_transfer.shops' => 'all']);
        $this->answer($p, 'not_received'); $this->proof($p)->assertOk();
        $this->assertSame('waiting', $this->stateOf($p)); // looked at again
        foreach (range(1, 5) as $i) { $this->travel(2)->minutes(); $r = $this->proof($p)->assertOk(); }
        $this->assertSame(5, DB::table('ra_bank_transfer_pictures')->count()); $this->assertStringContainsString('already have 5', collect($r->json('messages'))->last()['text']);
        $this->answer($p); $this->proof($p)->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/agent')->assertSee('"pays":[]', false);
    }

    public function test_the_crm_sees_the_payment_and_its_answer_starts_the_top_up(): void
    {
        $this->assertFalse((require base_path('config/ra_bank_transfer.php'))['crm']);
        $this->ready(); $this->chatOn();
        $p = $this->buy('topup', $this->pack()); $this->proof($p)->assertOk(); $pic = DB::table('ra_bank_transfer_pictures')->value('id');
        $this->getJson('/api/v1/bank-payments')->assertUnauthorized();
        $this->actingAs($this->admin)->postJson("/api/v1/bank-payments/{$p->id}", ['answer' => 'received', 'by' => 'Me'])->assertUnauthorized();
        $this->crm('GET', '', [], 'wrong')->assertUnauthorized();
        config(['ra_bank_transfer.crm' => false]); $this->crm('GET')->assertNotFound(); $this->crm('POST', "/{$p->id}", ['answer' => 'received', 'by' => 'Amy'])->assertNotFound();
        config(['ra_bank_transfer.crm' => true]);
        $r = $this->crm('GET')->assertOk()->assertJsonPath('waiting.0.reference', $p->reference)->assertJsonPath('waiting.0.amount', '£12.34')->assertJsonPath('waiting.0.shop', 'Sample one')->assertJsonPath('waiting.0.pictures', [$pic]);
        foreach (['01234567', '00-11-22', 'Sample Company'] as $secret) $this->assertStringNotContainsString($secret, $r->getContent());
        $this->crm('GET', "/{$p->id}/picture/$pic")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->crm('POST', "/{$p->id}", ['answer' => 'received'])->assertStatus(422);
        $this->assertSame('waiting', $this->stateOf($p));
        foreach ([1, 2] as $i) $this->crm('POST', "/{$p->id}", ['answer' => 'received', 'by' => 'Amy'])->assertOk()->assertJsonPath('waiting', [])->assertJsonPath('answered.0.status', 'received');
        $this->assertSame(3600, EvaTopups::left($this->shop)); // once
        $this->actingAs($this->admin)->get('/admin/billing/bank?show=done')->assertSee('Received: Amy (CRM)');
        $this->assertStringContainsString('Amy', DB::table('ra_audit_logs')->where('action', 'bank_transfer.received')->value('details'));
    }

    public function test_a_plan_can_be_started_from_the_crm(): void
    {
        $this->ready(); $this->chatOn();
        $p = $this->buy('plan', $this->plan('agent-lite'));
        $this->crm('POST', "/{$p->id}", ['answer' => 'not_received', 'by' => 'Amy'])->assertOk();
        $this->assertNull(DB::table('ra_agent_pro_shops')->where('ra_shop_id', $this->shop)->value('tier'));
        $this->crm('POST', "/{$p->id}", ['answer' => 'received', 'by' => 'Amy'])->assertOk();
        $this->assertSame('lite', DB::table('ra_agent_pro_shops')->where('ra_shop_id', $this->shop)->value('tier'));
    }
}
