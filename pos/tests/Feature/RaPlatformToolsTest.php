<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Platform\{RaCustomerMerge, RaEmailReports, RaWebhooks};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail, Schema};
use Tests\TestCase;

class RaPlatformToolsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private User $owner; private User $manager; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'Europe/London'));
        config(['mail.default' => 'array']);
        RaWebhooks::$resolver = fn ($host) => ['93.184.216.34'];
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Fix Phones', 'slug' => 'fix-phones', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'city' => 'Leeds', 'phone' => '0113 000 0000', 'is_active' => 1] + $now);
        $mk = fn ($role, $email, $shop = null) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop ?? $this->shop]);
        $this->owner = $mk('owner', 'owner@fix.test');
        $this->manager = $mk('manager', 'manager@fix.test');
        $this->cashier = $mk('cashier', 'cashier@fix.test');
        foreach ([$this->manager, $this->cashier] as $u) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $u->id] + $now);
    }

    protected function tearDown(): void
    {
        RaWebhooks::$resolver = null;
        parent::tearDown();
    }

    private function on(): void
    {
        config(['ra_platform_tools.merge_enabled' => true, 'ra_platform_tools.webhooks_enabled' => true,
            'ra_platform_tools.api_keys_enabled' => true, 'ra_platform_tools.email_reports_enabled' => true]);
    }

    private function customer(string $name, ?string $phone, ?string $email = null, ?int $shop = null): int
    {
        return DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop ?? $this->shop, 'name' => $name, 'phone' => $phone, 'email' => $email, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function repair(int $customer, string $status = 'pending'): int
    {
        return DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_customer_id' => $customer,
            'created_by' => $this->owner->id, 'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'fault' => 'Cracked screen', 'status' => $status,
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function sale(?int $customer, int $total = 2400): int
    {
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => 'S'.uniqid(), 'name' => 'Phone case', 'price_pence' => $total,
            'cost_pence' => 300, 'vat_bps' => 2000, 'created_at' => now(), 'updated_at' => now()]);
        $sale = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_customer_id' => $customer, 'user_id' => $this->cashier->id,
            'subtotal_pence' => $total - 400, 'vat_pence' => 400, 'total_pence' => $total, 'paid_pence' => $total, 'payment_method' => 'cash', 'status' => 'completed',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_sale_lines')->insert(['ra_sale_id' => $sale, 'ra_product_id' => $product, 'product_name' => 'Phone case', 'sku' => 'CASE', 'quantity' => 1,
            'unit_pence' => $total, 'line_pence' => $total, 'vat_bps' => 2000, 'vat_pence' => 400, 'created_at' => now(), 'updated_at' => now()]);
        return $sale;
    }

    public function test_everything_is_refused_while_switched_off(): void
    {
        foreach (['/pos/customers/duplicates', '/pos/integrations', '/pos/email-reports'] as $url) $this->actingAs($this->owner)->get($url)->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/customers/merge', ['keep' => 1, 'merge' => 2, 'confirm' => 1])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/integrations/webhooks', ['url' => 'https://hooks.example.com/x', 'events' => ['sale.completed']])->assertForbidden();
        $this->assertSame(0, RaWebhooks::collect());
        $this->assertSame(0, RaEmailReports::sendDue());
    }

    public function test_merge_list_covers_every_table_that_points_at_a_customer(): void
    {
        $known = array_merge(RaCustomerMerge::TABLES, RaCustomerMerge::SPECIAL);
        $missing = [];
        foreach (Schema::getTables() as $t) {
            $name = $t['name'];
            if (Schema::hasColumn($name, 'ra_customer_id') && !in_array($name, $known, true)) $missing[] = $name;
        }
        $this->assertSame([], $missing, 'Add these tables to RaCustomerMerge::TABLES or SPECIAL.');
    }

    public function test_duplicates_are_found_and_merged_with_everything_moved(): void
    {
        $this->on();
        $keep = $this->customer('Sam Sample', '07700 900123', null);
        $dupe = $this->customer('Samuel Sample', '07700-900-123', 'sam@example.test');
        DB::table('ra_customers')->where('id', $dupe)->update(['notes' => 'Prefers texts']);
        $other = $this->customer('Alex Other', '07700 900999');
        $repair = $this->repair($dupe);
        $sale = $this->sale($dupe);
        DB::table('ra_loyalty_balances')->insert([['ra_shop_id' => $this->shop, 'ra_customer_id' => $keep, 'points' => 40, 'created_at' => now(), 'updated_at' => now()],
            ['ra_shop_id' => $this->shop, 'ra_customer_id' => $dupe, 'points' => 25, 'created_at' => now(), 'updated_at' => now()]]);
        DB::table('ra_customer_contact_prefs')->insert(['ra_shop_id' => $this->shop, 'ra_customer_id' => $dupe, 'review_requests' => false, 'created_at' => now(), 'updated_at' => now()]);

        $groups = RaCustomerMerge::duplicates($this->shop);
        $this->assertCount(1, $groups);
        $this->assertEqualsCanonicalizing([$keep, $dupe], array_map(fn ($c) => $c->id, $groups[0]));
        $this->actingAs($this->manager)->get('/pos/customers/duplicates')->assertOk()->assertSee('Samuel Sample')->assertDontSee('Alex Other');
        $this->actingAs($this->cashier)->get('/pos/customers/duplicates')->assertForbidden();
        $this->actingAs($this->manager)->get("/pos/customers/merge?keep={$keep}&merge={$dupe}")->assertOk()->assertSee('Repairs: 1')->assertSee('25 loyalty points');

        $this->actingAs($this->manager)->post('/pos/customers/merge', ['keep' => $keep, 'merge' => $dupe])->assertSessionHasErrors('confirm');
        DB::table('ra_customer_notify_prefs')->insert([
            ['ra_shop_id' => $this->shop, 'ra_customer_id' => $keep, 'repair_email' => true, 'repair_sms' => true, 'repair_whatsapp' => false, 'created_at' => now(), 'updated_at' => now()],
            ['ra_shop_id' => $this->shop, 'ra_customer_id' => $dupe, 'repair_email' => true, 'repair_sms' => false, 'repair_whatsapp' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->actingAs($this->manager)->post('/pos/customers/merge', ['keep' => $keep, 'merge' => $dupe, 'confirm' => 1])->assertRedirect('/pos/customers/duplicates');
        $prefs = DB::table('ra_customer_notify_prefs')->where('ra_shop_id', $this->shop)->get();
        $this->assertCount(1, $prefs); // a channel turned off on either record stays off
        $this->assertSame([$keep, 1, 0, 0], [(int) $prefs[0]->ra_customer_id, (int) $prefs[0]->repair_email, (int) $prefs[0]->repair_sms, (int) $prefs[0]->repair_whatsapp]);

        $this->assertSame($keep, (int) DB::table('ra_repairs')->where('id', $repair)->value('ra_customer_id'));
        $this->assertSame($keep, (int) DB::table('ra_sales')->where('id', $sale)->value('ra_customer_id'));
        $this->assertSame(65, (int) DB::table('ra_loyalty_balances')->where('ra_customer_id', $keep)->value('points'));
        $this->assertFalse(DB::table('ra_loyalty_balances')->where('ra_customer_id', $dupe)->exists());
        $this->assertSame(0, (int) DB::table('ra_customer_contact_prefs')->where('ra_customer_id', $keep)->value('review_requests'));
        $kept = DB::table('ra_customers')->find($keep);
        $this->assertSame('sam@example.test', $kept->email);
        $this->assertStringContainsString('Prefers texts', $kept->notes);
        $this->assertStringContainsString('Samuel Sample', $kept->notes);
        $gone = DB::table('ra_customers')->find($dupe);
        $this->assertSame($keep, (int) $gone->merged_into_id);
        $this->assertNull($gone->phone); $this->assertNull($gone->email);
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'customer.merged')->exists());
        $this->actingAs($this->owner)->get('/pos/customers')->assertOk()->assertDontSee('Merged into customer');
        $this->assertSame([], RaCustomerMerge::duplicates($this->shop));
        // A second attempt is refused.
        $this->actingAs($this->manager)->post('/pos/customers/merge', ['keep' => $keep, 'merge' => $dupe, 'confirm' => 1])->assertStatus(409);
    }

    public function test_merge_refuses_erased_walk_in_and_other_shop_customers(): void
    {
        $this->on();
        $a = $this->customer('A', '0111'); $b = $this->customer('B', '0111');
        DB::table('ra_customers')->where('id', $b)->update(['erased_at' => now()]);
        $this->actingAs($this->owner)->post('/pos/customers/merge', ['keep' => $a, 'merge' => $b, 'confirm' => 1])->assertStatus(409);
        $walk = $this->customer('Walk-in', null);
        DB::table('ra_counter_walk_in_customers')->insert(['ra_shop_id' => $this->shop, 'ra_customer_id' => $walk, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->post('/pos/customers/merge', ['keep' => $a, 'merge' => $walk, 'confirm' => 1])->assertStatus(409);
        $otherShop = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other', 'contact_email' => 'x@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $foreign = $this->customer('Foreign', '0111', null, $otherShop);
        $this->actingAs($this->owner)->post('/pos/customers/merge', ['keep' => $a, 'merge' => $foreign, 'confirm' => 1])->assertNotFound();
        $this->actingAs($this->owner)->post('/pos/customers/merge', ['keep' => $a, 'merge' => $a, 'confirm' => 1])->assertStatus(409);
        $this->assertSame(0, DB::table('ra_customer_merges')->count());
    }

    public function test_webhook_addresses_must_be_public_https(): void
    {
        $this->on();
        foreach (['http://hooks.example.com/x', 'https://127.0.0.1/x', 'https://localhost/x', 'https://user:pw@hooks.example.com/x', 'https://hooks.example.com:8443/x', 'https://intranet/x'] as $bad) {
            $this->assertNotNull(RaWebhooks::urlProblem($bad), $bad);
        }
        $this->assertNull(RaWebhooks::urlProblem('https://hooks.example.com/x'));
        $this->actingAs($this->owner)->post('/pos/integrations/webhooks', ['url' => 'https://localhost/x', 'events' => ['sale.completed']])->assertSessionHasErrors('url');
        $this->actingAs($this->manager)->post('/pos/integrations/webhooks', ['url' => 'https://hooks.example.com/x', 'events' => ['sale.completed']])->assertForbidden();
        $this->assertSame(0, DB::table('ra_webhook_endpoints')->count());
    }

    public function test_webhooks_send_new_events_signed_and_retry_failures(): void
    {
        $this->on();
        $oldCustomer = $this->customer('Before Hooks', '0100');
        $this->sale($oldCustomer);
        $res = $this->actingAs($this->owner)->post('/pos/integrations/webhooks', ['url' => 'https://hooks.example.com/ra', 'events' => array_keys(RaWebhooks::EVENTS)]);
        $res->assertStatus(201)->assertHeader('Cache-Control', 'no-store, private')->assertSee('whsec_');
        $endpoint = DB::table('ra_webhook_endpoints')->first();
        $secret = Crypt::decryptString($endpoint->secret_encrypted);
        $this->assertStringContainsString($secret, $res->getContent());

        $c = $this->customer('New Customer', '07700 900555', 'new@example.test');
        $r = $this->repair($c);
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $r, 'user_id' => $this->owner->id, 'old_status' => 'pending', 'new_status' => 'in_progress', 'created_at' => now(), 'updated_at' => now()]);
        $this->sale($c);
        $this->assertSame(4, RaWebhooks::collect());
        $this->assertSame(0, RaWebhooks::collect(), 'Nothing is queued twice.');
        $this->assertEqualsCanonicalizing(['customer.created', 'repair.created', 'repair.status_changed', 'sale.completed'],
            DB::table('ra_webhook_deliveries')->pluck('event')->all());

        $code = 200;
        Http::fake(function () use (&$code) { return Http::response('reply', $code); });
        [$ok, $bad] = RaWebhooks::deliverDue();
        $this->assertSame([4, 0], [$ok, $bad]);
        Http::assertSentCount(4);
        Http::assertSent(function (HttpRequest $req) use ($secret) {
            preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $req->header('X-RepairAccess-Signature')[0] ?? '', $m);
            $body = json_decode($req->body(), true);
            return $m && hash_equals(hash_hmac('sha256', $m[1].'.'.$req->body(), $secret), $m[2])
                && array_keys($body['data']['customer'] ?? ['id' => 1]) === ['id']; // no name, phone or email by default
        });
        $this->assertSame(4, DB::table('ra_webhook_deliveries')->where('status', 'delivered')->count());

        // A failing server is retried later, not straight away.
        $this->customer('Another', '0200');
        RaWebhooks::collect();
        $code = 500;
        RaWebhooks::deliverDue();
        $d = DB::table('ra_webhook_deliveries')->where('event', 'customer.created')->orderByDesc('id')->first();
        $this->assertSame('pending', $d->status);
        $this->assertSame(1, (int) $d->attempts);
        $this->assertSame(500, (int) $d->last_status_code);
        $this->assertSame([0, 0], RaWebhooks::deliverDue(), 'Not due yet.');
        $this->travel(2)->minutes();
        $code = 200;
        $this->assertSame([1, 0], RaWebhooks::deliverDue());
    }

    public function test_webhooks_never_call_private_addresses_and_can_include_customer_details(): void
    {
        $this->on();
        Http::fake();
        $made = RaWebhooks::saveEndpoint($this->shop, ['url' => 'https://hooks.example.com/ra', 'events' => ['customer.created'], 'include_customer_details' => true], $this->owner->id);
        $this->customer('Pat Person', '07700 900777', 'pat@example.test');
        RaWebhooks::collect();
        RaWebhooks::$resolver = fn ($host) => ['10.0.0.5'];
        RaWebhooks::deliverDue();
        Http::assertNothingSent();
        $this->assertStringContainsString('public internet', DB::table('ra_webhook_deliveries')->value('last_error'));

        RaWebhooks::$resolver = fn ($host) => ['93.184.216.34'];
        $this->travel(2)->minutes();
        RaWebhooks::deliverDue();
        Http::assertSent(fn (HttpRequest $req) => (json_decode($req->body(), true)['data']['customer']['email'] ?? null) === 'pat@example.test');

        // Test button sends a ping straight away.
        $this->actingAs($this->owner)->post("/pos/integrations/webhooks/{$made['id']}/test")->assertRedirect('/pos/integrations')->assertSessionHas('message');
        $this->assertTrue(DB::table('ra_webhook_deliveries')->where('event', 'ping')->where('status', 'delivered')->exists());
        $this->actingAs($this->owner)->get('/pos/integrations')->assertOk()->assertSee('hooks.example.com/ra')->assertDontSee(Crypt::decryptString(DB::table('ra_webhook_endpoints')->value('secret_encrypted')));
    }

    public function test_owner_can_issue_and_revoke_api_keys(): void
    {
        $this->on();
        $this->actingAs($this->manager)->post('/pos/integrations/api-keys', ['name' => 'Site', 'scope' => 'catalogue:read'])->assertForbidden();
        $res = $this->actingAs($this->owner)->post('/pos/integrations/api-keys', ['name' => 'Site', 'scope' => 'catalogue:read']);
        $res->assertStatus(201)->assertHeader('Cache-Control', 'no-store, private');
        preg_match('/ra122_[A-Za-z0-9_-]+/', $res->getContent(), $m);
        $key = DB::table('ra_api_clients')->first();
        $this->assertSame(hash('sha256', $m[0]), $key->token_hash);
        $this->assertSame($this->shop, (int) $key->ra_shop_id);
        $this->assertSame('catalogue:read', $key->scope);
        $this->actingAs($this->owner)->post("/pos/integrations/api-keys/{$key->id}/revoke")->assertRedirect('/pos/integrations');
        $this->assertNotNull(DB::table('ra_api_clients')->value('revoked_at'));
        $this->actingAs($this->owner)->post('/pos/integrations/api-keys', ['name' => 'Bad', 'scope' => 'admin:all'])->assertSessionHasErrors('scope');
    }

    public function test_email_reports_send_once_per_period_to_signed_up_staff(): void
    {
        $this->on();
        // Yesterday's activity (London time).
        $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00', 'Europe/London'));
        $c = $this->customer('Report Customer', '0300');
        $this->sale($c, 2400); $this->sale(null, 1200);
        $this->repair($c);
        $this->travelTo(CarbonImmutable::parse('2026-12-15 06:30:00', 'Europe/London'));

        $this->actingAs($this->cashier)->get('/pos/email-reports')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/email-reports')->assertOk()->assertSee('Takings: £36.00 from 2 sale(s)');
        $this->actingAs($this->owner)->post('/pos/email-reports', ['frequencies' => ['daily']])->assertRedirect('/pos/email-reports');
        $this->actingAs($this->manager)->post('/pos/email-reports', ['frequencies' => ['daily', 'weekly']]);

        $this->assertSame(0, RaEmailReports::sendDue(), 'Too early in the morning.');
        $this->travelTo(CarbonImmutable::parse('2026-12-15 07:05:00', 'Europe/London'));
        $this->assertSame(3, RaEmailReports::sendDue());
        $this->assertSame(0, RaEmailReports::sendDue(), 'Each report goes once.');
        $msgs = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(3, $msgs);
        $body = $msgs[0]->getOriginalMessage()->getTextBody();
        $this->assertStringContainsString('Takings: £36.00 from 2 sale(s)', $body);
        $this->assertStringContainsString('1 booked in', $body);

        // Turning it off stops it; a former manager gets nothing.
        $this->actingAs($this->owner)->post('/pos/email-reports', ['frequencies' => []]);
        $this->manager->forceFill(['ra_status' => 'disabled'])->save();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00:00', 'Europe/London'));
        $this->assertSame(0, RaEmailReports::sendDue());
    }
}
