<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AgentChat\RaAgentChat;
use App\Services\Marketing\Screens\{JobChannels, Screens, StaffReminders};
use App\Services\{RaCustomerErasure, RaMobilePush};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaMarketingScreensTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $branch;
    private int $customer;
    private User $owner;
    private User $kasia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00:00', 'Europe/London')); // a Wednesday
        config(['ra_marketing.screens' => 'all']);
        [$this->shop, $this->branch, $this->customer] = $this->shop('Fix Corner', 'fix-corner');
        $this->owner = $this->user('owner', 'Oona Boss', $this->shop, $this->branch);
        $this->kasia = $this->user('cashier', 'Kasia Front', $this->shop, $this->branch);
        StaffReminders::rules($this->shop); // the clock starts when the screens are first used
    }

    private function shop(string $name, string $slug): array
    {
        $n = ['created_at' => now(), 'updated_at' => now()];
        $s = DB::table('ra_shops')->insertGetId(['name' => $name, 'slug' => $slug, 'contact_email' => "$slug@example.test", 'status' => 'approved'] + $n);
        $b = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $s, 'name' => 'Main', 'city' => 'Bolton', 'is_active' => 1] + $n);
        return [$s, $b, DB::table('ra_customers')->insertGetId(['ra_shop_id' => $s, 'name' => 'Nina Sample'] + $n)];
    }

    private function user(string $role, string $name, int $shop, int $branch): User
    {
        $u = User::query()->forceCreate(['name' => $name, 'email' => str_replace(' ', '.', strtolower($name)).$shop.'@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function repair(array $x = [], bool $counter = true): object
    {
        $id = DB::table('ra_repairs')->insertGetId($x + ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_customer_id' => $this->customer, 'created_by' => $this->kasia->id, 'device_brand' => 'Apple', 'device_model' => 'iPhone 14', 'fault' => 'Screen', 'quote_pence' => 8900, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        if ($counter) DB::table('ra_repair_events')->insert(['ra_repair_id' => $id, 'new_status' => 'pending', 'note' => 'Ticket created', 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_repairs')->where('id', $id)->first();
    }

    private function rang(array $x = []): object
    {
        $id = DB::table('ra_marketing_contacts')->insertGetId($x + ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'channel' => 'google_ads', 'kind' => 'call', 'external_id' => uniqid('c'), 'happened_at' => now(), 'seconds' => 192, 'who' => '07700900123', 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_marketing_contacts')->where('id', $id)->first();
    }

    private function pay(object $repair, int $pence): int
    {
        $n = ['created_at' => now(), 'updated_at' => now()];
        $sale = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $repair->ra_shop_id, 'ra_branch_id' => $repair->ra_branch_id, 'user_id' => $this->owner->id, 'status' => 'completed', 'subtotal_pence' => $pence, 'total_pence' => $pence, 'paid_pence' => $pence, 'vat_pence' => 0, 'payment_method' => 'cash'] + $n);
        DB::table('ra_repair_sale_links')->insert(['ra_shop_id' => $repair->ra_shop_id, 'ra_branch_id' => $repair->ra_branch_id, 'ra_repair_id' => $repair->id, 'ra_sale_id' => $sale, 'linked_by' => $this->owner->id, 'evidence_reference' => 'till', 'reason' => 'paid'] + $n);
        return $sale;
    }

    private function answer(User $u, array $d)
    {
        return $this->actingAs($u)->postJson('/pos/job-answers', $d);
    }

    public function test_switch_off_hides_everything_and_roles_are_kept(): void
    {
        foreach (['summary', 'reminders', 'waiting', 'jobs/facebook'] as $p) $this->actingAs($this->owner)->get("/pos/marketing/$p")->assertOk();
        $manager = $this->user('manager', 'Beth Lead', $this->shop, $this->branch);
        $this->actingAs($manager)->get('/pos/marketing/summary')->assertOk()->assertDontSee('/pos/marketing/reminders');
        $this->get('/pos/marketing/reminders')->assertForbidden();
        $this->actingAs($this->kasia)->get('/pos/marketing/summary')->assertForbidden();
        config(['ra_marketing.screens' => (string) ($this->shop + 1)]);
        foreach (['summary', 'reminders', 'waiting', 'jobs/facebook'] as $p) $this->actingAs($this->owner)->get("/pos/marketing/$p")->assertNotFound();
        $this->answer($this->kasia, ['item' => 'source:1', 'say' => 'found', 'found' => 'walked'])->assertNotFound();
        $this->assertNull(StaffReminders::panel($this->kasia));
        $this->assertFalse(JobChannels::asks($this->shop));
    }

    public function test_profit_counts_only_paid_jobs_and_leaves_out_unknown_costs(): void
    {
        $a = $this->repair(); JobChannels::set($a, 'google_ads', 'call', $this->owner->id); JobChannels::setCost($a, 3100, $this->kasia->id); $this->pay($a, 8900);
        $b = $this->repair(); JobChannels::set($b, 'google_ads', 'asked', $this->owner->id); $this->pay($b, 6000);                        // no cost saved
        $c = $this->repair(); JobChannels::set($c, 'google_ads', 'asked', $this->owner->id); JobChannels::setCost($c, 500, $this->owner->id);           // not paid
        $d = $this->repair(); JobChannels::set($d, 'walked', 'asked', $this->owner->id); $this->pay($d, 9999);                             // not marketing
        $e = $this->repair(); JobChannels::set($e, 'facebook', 'asked', $this->owner->id); JobChannels::setCost($e, 0, $this->owner->id); $sale = $this->pay($e, 5000);
        DB::table('ra_sale_refunds')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_sale_id' => $sale, 'created_by' => $this->owner->id, 'amount_pence' => 2000, 'method' => 'cash', 'status' => 'completed', 'reference' => 'r', 'reason' => 'r', 'idempotency_key' => 'k1', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_marketing_connections')->insert(['ra_shop_id' => $this->shop, 'platform' => 'google_ads', 'provider' => 'google', 'account_id' => '1234567890', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_google_ads_daily')->insert(['ra_shop_id' => $this->shop, 'customer_id' => '1234567890', 'day' => '2026-12-15', 'impressions' => 400, 'clicks' => 20, 'cost_micros' => 12500000, 'created_at' => now(), 'updated_at' => now()]);
        $s = Screens::summary($this->shop, [$this->branch], '2026-11-17', '2026-12-16'); $g = $s['rows']['google_ads'];
        $this->assertSame([2, 1, 14900, 3100, 1250, 1, 6000, 4550], [$g['jobs'], $g['waiting'], $g['earned'], $g['cost'], $g['spent'], $g['left_out'], $g['left_out_pence'], $g['profit']]);
        $this->assertSame(3000, $s['rows']['facebook']['profit']);
        $this->assertSame(7550, $s['total']['profit']);
        $this->assertNull($s['rows']['bing_ads']['spent']);
        $this->actingAs($this->owner)->get('/pos/marketing/summary')->assertOk()->assertSee('£75.50')->assertSee('1 job left out')->assertSee('not a sale', false);
        $this->get('/pos/marketing/jobs/google_ads')->assertOk()->assertSee('Matched to a call')->assertSee('Not saved')->assertSee('Not paid yet');
        // Another shop and another day see none of it.
        $this->assertSame(0, Screens::summary($this->shop, [$this->branch], '2026-11-01', '2026-11-30')['total']['jobs']);
        $this->assertSame(0, Screens::summary($this->shop + 1, [$this->branch], '2026-11-17', '2026-12-16')['total']['jobs']);
    }

    public function test_a_part_without_a_cost_price_means_no_known_cost(): void
    {
        $r = $this->repair(); JobChannels::set($r, 'google', 'asked', $this->owner->id); $this->pay($r, 8900);
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Screen', 'sku' => 'S1', 'price_pence' => 1, 'cost_pence' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $part = function (int $cost, string $k) use ($r, $p) {
            $m = DB::table('ra_stock_movements')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $p, 'quantity_change' => -1, 'reason' => 'repair', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_repair_parts')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_repair_id' => $r->id, 'ra_product_id' => $p, 'quantity' => 2, 'unit_cost_pence' => $cost, 'movement_id' => $m, 'request_key' => $k, 'user_id' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        };
        $get = fn () => JobChannels::jobs($this->shop, [$this->branch], '2026-12-16', '2026-12-16')->first();
        $part(1500, 'request-key-one'); $this->assertSame(3000, $get()->cost);
        $part(0, 'request-key-two'); $this->assertNull($get()->cost);
        JobChannels::setCost($r, 4000, $this->kasia->id); $this->assertSame(4000, $get()->cost);
        $this->actingAs($this->owner)->get('/pos/marketing/summary')->assertSee('Google, not sure which');
    }

    public function test_booking_needs_the_answer_and_ties_the_job_to_the_call(): void
    {
        $service = DB::table('ra_repair_services')->insertGetId(['ra_shop_id' => $this->shop, 'device_brand' => 'Apple', 'device_model' => 'iPhone 14', 'repair_name' => 'Screen', 'model_key' => 'text:iphone 14', 'repair_key' => 'screen', 'price_pence' => 8900, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $call = $this->rang(['happened_at' => now()->subMinutes(6)]);
        $this->actingAs($this->owner)->get('/pos/repairs/fast/new')->assertOk()->assertSee('Was this the 8:54 AM Google call?')->assertSee("This can't be skipped", false);
        $book = ['branch_id' => $this->branch, 'service_id' => $service, 'repair_price' => '89', 'customer_name' => 'Nina Patel', 'fulfilment_mode' => 'shop_drop_off'];
        $before = DB::table('ra_repairs')->count();
        $this->postJson('/pos/repairs/fast/new', $book)->assertUnprocessable()->assertJsonValidationErrors('found_by');
        $this->assertSame($before, DB::table('ra_repairs')->count());
        $id = $this->postJson('/pos/repairs/fast/new', $book + ['found_contact' => $call->id])->assertCreated()->json('repair_id');
        $this->assertDatabaseHas('ra_repair_channels', ['ra_repair_id' => $id, 'channel' => 'google_ads', 'how' => 'call']);
        $this->assertDatabaseHas('ra_marketing_contacts', ['id' => $call->id, 'outcome' => 'job', 'ra_repair_id' => $id]);
        // The same call can't be used twice; the job is saved and simply has no channel yet.
        $two = $this->postJson('/pos/repairs/fast/new', ['customer_name' => 'Omar B'] + $book + ['found_contact' => $call->id])->assertCreated()->json('repair_id');
        $this->assertDatabaseMissing('ra_repair_channels', ['ra_repair_id' => $two]);
        $three = $this->postJson('/pos/repairs/fast/new', ['customer_name' => 'Lewis T'] + $book + ['found_by' => 'friend'])->assertCreated()->json('repair_id');
        $this->assertDatabaseHas('ra_repair_channels', ['ra_repair_id' => $three, 'channel' => 'friend', 'how' => 'asked']);
        // Switched off by the owner: booking is as it was.
        DB::table('ra_marketing_rules')->update(['is_on' => false]);
        $this->postJson('/pos/repairs/fast/new', ['customer_name' => 'Priya S'] + $book)->assertCreated();
        $this->get('/pos/repairs/fast/new')->assertDontSee('How did they find us?');
    }

    public function test_reminders_count_only_when_seen_then_the_owner_is_told(): void
    {
        $call = $this->rang();
        $this->travel(29)->minutes(); $this->assertNull(StaffReminders::panel($this->kasia));
        $this->travel(2)->minutes();
        $p = StaffReminders::panel($this->kasia); $this->assertSame([1, null], [$p['times'], $p['say']]);
        $this->assertSame(1, StaffReminders::panel($this->kasia)['times']); // looking again soon is the same reminder
        $this->travel(61)->minutes();
        $p = StaffReminders::panel($this->kasia); $this->assertSame([2, 'Kasia, please match 1 call.'], [$p['times'], $p['say']]);
        $this->assertNull(StaffReminders::panel($this->kasia)['say']);
        $this->travel(14)->hours(); // overnight with nobody signed in
        $this->assertSame(0, StaffReminders::run());
        $this->assertSame(3, StaffReminders::panel($this->kasia)['times']);
        $this->assertNull(StaffReminders::forOwner($this->owner));
        $this->travel(61)->minutes(); $this->assertSame(1, StaffReminders::run()); $this->assertSame(0, StaffReminders::run());
        $this->assertNull(StaffReminders::panel($this->kasia));
        $this->assertSame('told', StaffReminders::forOwner($this->owner)['kind']);
        $push = collect(RaMobilePush::pending())->firstWhere('kind', 'match');
        $this->assertSame(['1 customer not matched', ['owner']], [$push['title'], $push['roles']]);
        $this->assertStringContainsString('Kasia had 3 reminders', $push['body']);
        $r = $this->repair();
        $this->actingAs($this->owner)->get('/pos/marketing/waiting')->assertOk()->assertSee('1 customer not matched')->assertSee('Remind Kasia again');
        $this->get('/pos/marketing/waiting?match=1')->assertOk()->assertSee('Nobody came');
        $this->post('/pos/marketing/waiting', ['say' => 'again', 'items' => ["call:$call->id"]])->assertRedirect();
        $this->assertSame(1, StaffReminders::panel($this->kasia)['times']);
        DB::table('ra_marketing_reminders')->update(['told_at' => now()]);
        $this->post('/pos/marketing/waiting', ['say' => 'leave', 'items' => ["call:$call->id"]])->assertRedirect();
        $this->assertTrue(StaffReminders::told($this->shop)->isEmpty());
        $this->assertFalse(StaffReminders::waiting($this->shop, [$this->branch])->contains('kind', 'call'));
        $this->actingAs($this->kasia)->post('/pos/marketing/waiting', ['say' => 'leave', 'items' => ["call:$call->id"]])->assertForbidden();
    }

    public function test_every_kind_of_answer_and_who_is_asked(): void
    {
        $r = $this->repair(); $omar = $this->user('cashier', 'Omar Till', $this->shop, $this->branch); $ravi = $this->user('technician', 'Ravi Bench', $this->shop, $this->branch);
        $this->repair(['created_by' => $this->owner->id], false); // brought over or booked online: never asked about
        $this->travel(31)->minutes();
        $this->assertNull(StaffReminders::panel($omar)); $this->assertNull(StaffReminders::panel($ravi)); $this->assertNull(StaffReminders::panel($this->owner));
        $this->assertSame(["source:$r->id"], StaffReminders::panel($this->kasia)['items']->pluck('key')->all());
        $this->actingAs($this->kasia)->get('/pos/checkout')->assertSee("Can't be closed", false)->assertSee('How did they find us?');
        $this->answer($this->kasia, ['item' => "source:$r->id", 'say' => 'cost', 'cost' => '3'])->assertUnprocessable();
        $this->answer($this->kasia, ['item' => "source:$r->id", 'say' => 'found', 'found' => 'google_ads'])->assertUnprocessable();
        $this->answer($this->kasia, ['item' => "source:$r->id", 'say' => 'found', 'found' => 'instagram'])->assertOk()->assertJson(['html' => '']);
        DB::table('ra_repairs')->where('id', $r->id)->update(['status' => 'ready', 'updated_at' => now()]);
        $this->travel(31)->minutes();
        $this->assertSame(["cost:$r->id"], StaffReminders::panel($this->kasia)['items']->pluck('key')->all());
        $this->answer($this->kasia, ['item' => "cost:$r->id", 'say' => 'cost', 'cost' => '3l'])->assertUnprocessable();
        $this->answer($this->kasia, ['item' => "cost:$r->id", 'say' => 'cost', 'cost' => '31.50'])->assertOk();
        $this->assertDatabaseHas('ra_repair_channels', ['ra_repair_id' => $r->id, 'channel' => 'instagram', 'cost_pence' => 3150]);
        $c = $this->rang(); $m = $this->rang(['kind' => 'message', 'channel' => 'facebook', 'who' => 'Grace W.', 'seconds' => null]); $r2 = $this->repair();
        $this->answer($omar, ['item' => "call:$m->id", 'say' => 'nobody'])->assertNotFound();
        $this->answer($omar, ['item' => "message:$m->id", 'say' => 'no_job'])->assertOk();
        $this->answer($ravi, ['item' => "call:$c->id", 'say' => 'job', 'repair' => $r2->id])->assertNotFound(); // not his job
        $this->answer($omar, ['item' => "call:$c->id", 'say' => 'job', 'repair' => $r2->id])->assertOk();
        $c2 = $this->rang(); $this->answer($omar, ['item' => "call:$c2->id", 'say' => 'job', 'repair' => $r2->id])->assertUnprocessable();
        $week = collect(StaffReminders::week($this->shop))->keyBy('name'); $this->assertSame([2, 1], [$week['Omar Till']['answered'], $week['Kasia Front']['answered']]);
    }

    public function test_other_shops_and_branches_stay_apart(): void
    {
        [$shop, $branch] = $this->shop('Other Phones', 'other-phones'); $them = $this->user('owner', 'Them Owner', $shop, $branch);
        $c = $this->rang(); $r = $this->repair(); $this->travel(31)->minutes();
        $this->assertNull(StaffReminders::panel($them));
        $this->answer($them, ['item' => "call:$c->id", 'say' => 'nobody'])->assertNotFound();
        $this->answer($them, ['item' => "source:$r->id", 'say' => 'found', 'found' => 'bing'])->assertNotFound();
        $this->answer($them, ['item' => "cost:$r->id", 'say' => 'cost', 'cost' => '1'])->assertNotFound();
        $this->actingAs($them)->get('/pos/marketing/summary?branch='.$this->branch)->assertForbidden();
        DB::table('ra_marketing_reminders')->insert(['ra_shop_id' => $this->shop, 'item' => "call:$c->id", 'times' => 3, 'told_at' => now()]);
        $this->post('/pos/marketing/waiting', ['say' => 'leave', 'items' => ["call:$c->id"]]);
        $this->assertDatabaseHas('ra_marketing_reminders', ['item' => "call:$c->id", 'left_out_at' => null]);
        $b2 = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'North', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $north = $this->user('cashier', 'Nor Till', $this->shop, $b2);
        $this->assertNull(StaffReminders::panel($north));
        $this->answer($north, ['item' => "call:$c->id", 'say' => 'nobody'])->assertNotFound();
        $this->assertDatabaseHas('ra_marketing_contacts', ['id' => $c->id, 'outcome' => null]);
    }

    public function test_the_owner_sets_the_rules_and_can_stop_the_weekly_suggestion(): void
    {
        $save = fn (array $d) => $this->actingAs($this->owner)->post('/pos/marketing/reminders', $d + ['first' => 10, 'every' => 30, 'after' => 1, 'topics' => ['call'], 'people' => [$this->owner->id], 'suggest' => 1]);
        $save(['is_on' => 1, 'tell_pos' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $save(['first' => 11, 'is_on' => 1])->assertSessionHasErrors('first');
        $this->repair(); $this->rang(); $this->travel(11)->minutes();
        $this->assertNull(StaffReminders::panel($this->kasia));
        $this->assertSame(['call'], StaffReminders::panel($this->owner)['items']->pluck('kind')->all());
        $this->actingAs($this->owner)->get('/pos/marketing/reminders')->assertOk()->assertSee('Kasia Front');
        $save([]); $this->assertNull(StaffReminders::panel($this->owner)); $this->assertNull(StaffReminders::forOwner($this->owner)); // not Friday
        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:05:00', 'Europe/London'));
        $this->assertSame(['kind' => 'off', 'open' => 1], StaffReminders::forOwner($this->owner)); $this->assertNull(StaffReminders::forOwner($this->kasia));
        $this->post('/pos/marketing/reminders/suggestion', ['say' => 'later'])->assertRedirect(); $this->assertNull(StaffReminders::forOwner($this->owner));
        $this->travel(7)->days(); $this->assertNotNull(StaffReminders::forOwner($this->owner));
        config(['ra_agent_chat.shops' => 'all', 'ra_support_chat.enabled' => true]);
        [$t] = RaAgentChat::send($this->owner, null, "I don't want that. Stop reminding me.", 'token-stop-1');
        $this->assertStringContainsString("OK, I've stopped", DB::table('ra_support_chat_messages')->where('thread_id', $t->id)->orderByDesc('id')->value('body'));
        $this->assertNull(StaffReminders::forOwner($this->owner));
        $this->post('/pos/marketing/reminders/suggestion', ['say' => 'on']); $this->assertSame(1, (int) StaffReminders::rules($this->shop)->is_on);
        $this->assertTrue(StaffReminders::waiting($this->shop, [$this->branch])->isEmpty()); // nothing from while it was off
    }

    public function test_erasing_a_customer_clears_the_caller(): void
    {
        $r = $this->repair(['status' => 'collected']); $c = $this->rang(); JobChannels::match($c, $r, $this->kasia->id);
        $id = $r->ra_customer_id;
        app(RaCustomerErasure::class); $m = new \ReflectionMethod(RaCustomerErasure::class, 'erase'); $m->isStatic() ? RaCustomerErasure::erase($this->shop, $id, $this->owner->id, 'REF-1', '2026-12-16') : app(RaCustomerErasure::class)->erase($this->shop, $id, $this->owner->id, 'REF-1', '2026-12-16');
        $this->assertDatabaseHas('ra_marketing_contacts', ['id' => $c->id, 'who' => null, 'ra_repair_id' => $r->id]);
    }
}
