<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\BusinessEmail\MailConnector;
use App\Services\RaBusinessEmail;
use App\Services\RaEmailCompose;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Compose email: designed (HTML) emails and the customer picker (owner, 23 Dec call). Synthetic data only. */
class RaEmailComposeDesignedTest extends TestCase
{
    use RefreshDatabase;

    private array $s = [];
    private object $fake;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_business_email.enabled' => true, 'ra_business_email.management_enabled' => true, 'ra_business_email.allow_private_hosts' => true,
            'ra_email_designs.library' => true, 'ra_email_designs.library_sending' => false, 'mail.default' => 'array']);
        $this->fake = new class implements MailConnector {
            public array $sent = []; public array $box = [];
            public function verify(array $cfg): void {}
            public function send(array $cfg, Email $email): array { $this->sent[] = $email; return ['<x@example.test>', $email->toString()]; }
            public function folders(array $cfg): array { return ['INBOX', 'INBOX.Sent']; }
            public function list(array $cfg, string $folder, int $page, int $perPage, string $search = ''): array { return ['total' => 0, 'items' => []]; }
            public function message(array $cfg, string $folder, int $uid, bool $markSeen = true): ?array { return $this->box[$folder][$uid] ?? null; }
            public function attachment(array $cfg, string $folder, int $uid, string $attachmentId): ?array { return null; }
            public function appendSent(array $cfg, string $folder, string $raw): void {}
        };
        $this->app->instance(MailConnector::class, $this->fake);
        foreach (['a' => 'Alpha Phones', 'b' => 'Beta Mobiles'] as $k => $name) {
            $shop = RaShop::create(['name' => $name, 'slug' => $k.'-shop', 'contact_email' => $k.'@example.test', 'status' => 'approved']);
            $mk = fn ($role) => User::create(['name' => "$name $role", 'email' => "$k-$role@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
            $this->s[$k] = ['shop' => (int) $shop->id];
            foreach (['owner', 'manager', 'cashier', 'technician'] as $r) $this->s[$k][$r] = $mk($r);
            foreach (['one', 'two'] as $b) $this->s[$k][$b] = (int) DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop->id, 'name' => "$name $b", 'address' => '1 Test Street', 'city' => 'Sampletown', 'postcode' => 'ZZ1 1ZZ',
                'phone' => '01234 000000', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function mailbox(string $k = 'a'): int
    {
        return app(RaBusinessEmail::class)->connect($this->s[$k]['owner'], ['email' => "hello@$k.example", 'display_name' => 'Shop '.$k, 'username' => "hello@$k.example",
            'password' => 'Sample-mail-pass-1', 'imap_host' => 'mail.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'mail.example.test', 'smtp_port' => 465, 'smtp_encryption' => 'ssl']);
    }

    private function customer(string $k, string $name, ?string $email): int
    {
        return (int) DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->s[$k]['shop'], 'name' => $name, 'email' => $email, 'phone' => '07000 000001', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function repair(string $k, int $customer, string $branch, array $more = []): int
    {
        return (int) DB::table('ra_repairs')->insertGetId($more + ['ra_shop_id' => $this->s[$k]['shop'], 'ra_branch_id' => $this->s[$k][$branch], 'ra_customer_id' => $customer, 'device_brand' => 'Apple', 'device_model' => 'iPhone 13',
            'fault' => 'Cracked screen', 'notes' => 'PRIVATE-NOTE', 'quote_pence' => 13900, 'status' => 'pending', 'due_date' => '2026-12-29', 'warranty_days' => 90, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function send(int $mb, array $d)
    {
        return $this->actingAs($this->s['a']['owner'])->post("/pos/email/$mb/send", $d + ['action' => 'send', 'to' => 'sam@example.test', 'subject' => 'Your repair', 'body' => 'x', 'mode' => 'new', 'client_token' => bin2hex(random_bytes(16))]);
    }

    public function test_a_designed_email_is_sent_as_html_with_a_text_copy(): void
    {
        $mb = $this->mailbox();
        $this->actingAs($this->s['a']['owner'])->get("/pos/email/$mb/compose?template=platform:booking_confirmation")->assertOk()
            ->assertSee('Choose a customer')->assertSee('ec-frame', false)->assertSee('RA-BODY', false)->assertDontSee('This replaces what you have typed');
        $this->send($mb, ['body_html' => '<p onclick="x()">Hi Sam,</p><script>alert(1)</script><ul><li><strong>Device:</strong> iPhone 13</li></ul><img src=x onerror=y>'])->assertSessionHasNoErrors();
        $m = $this->fake->sent[0];
        $html = $m->getHtmlBody();
        $this->assertStringContainsString('Alpha Phones', $html);
        $this->assertStringContainsString('Your repair</h1>', $html);
        $this->assertStringContainsString('Powered by Repair Access POS', $html);
        foreach (['<script', 'onclick', 'onerror', '<img src=x'] as $bad) $this->assertStringNotContainsString($bad, $html);
        $this->assertStringContainsString('- Device: iPhone 13', $m->getTextBody());
        $this->assertStringNotContainsString('<', $m->getTextBody());
        // Plain text stays plain.
        $this->send($mb, ['body' => 'Just words'])->assertSessionHasNoErrors();
        $this->assertNull($this->fake->sent[1]->getHtmlBody());
        // The design switch off still sends HTML, in the simple layout.
        config(['ra_email_designs.library' => false]);
        $this->send($mb, ['body_html' => '<p>Hello</p>'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Alpha Phones', $this->fake->sent[2]->getHtmlBody());
    }

    public function test_an_email_with_details_missing_is_not_sent(): void
    {
        $mb = $this->mailbox();
        $this->send($mb, ['body_html' => '<p>Hi [customer name], see you on [booking date].</p>'])->assertSessionHasErrors(['body' => 'Fill these in before sending: customer name, booking date.']);
        $this->send($mb, ['subject' => 'Update on [ticket_ref]'])->assertSessionHasErrors('body');
        $this->assertCount(0, $this->fake->sent);
        $this->send($mb, ['body' => "Thanks.\n\n> Hi [device] team"])->assertSessionHasNoErrors(); // quoted words are not ours
        $this->assertCount(1, $this->fake->sent);
    }

    public function test_drafts_keep_the_design_and_stay_encrypted(): void
    {
        $mb = $this->mailbox();
        $this->send($mb, ['action' => 'draft', 'body_html' => '<p>Draft <strong>words</strong> for [customer name]</p>'])->assertSessionHasNoErrors();
        $d = DB::table('ra_business_email_drafts')->first();
        $this->assertStringNotContainsString('words', $d->body_html);
        $this->actingAs($this->s['a']['owner'])->get("/pos/email/$mb/compose?draft=$d->id")->assertOk()->assertSee('words', false);
        $this->assertSame('<p>Draft <strong>words</strong> for [customer name]</p>', app(RaBusinessEmail::class)->draft($this->s['a']['owner'], $mb, $d->id)->body_html);
    }

    public function test_choosing_a_customer_returns_their_details_and_records(): void
    {
        $this->mailbox();
        $o = $this->s['a']['owner'];
        $id = $this->customer('a', 'Sam Sample', ' Sam@Example.test ');
        $r = $this->repair('a', $id, 'one', ['created_at' => now()->subDays(3)]);
        DB::table('ra_public_repair_requests')->insert(['ra_shop_id' => $this->s['a']['shop'], 'ra_branch_id' => $this->s['a']['two'], 'reference' => 'RA-BOOK-1', 'customer_name' => 'Sam', 'customer_phone' => '1', 'customer_email' => 'sam@example.test',
            'device_brand' => 'Google', 'device_model' => 'Pixel 9', 'issue' => 'Battery | Preferred UK visit: x | private words', 'status' => 'pending', 'appointment_at' => '2026-12-24 14:30:00', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($o)->getJson('/pos/email/customers?q=sam')->assertOk()->assertJsonPath('customers.0.id', $id)->assertJsonPath('customers.0.email', 'sam@example.test');
        $this->actingAs($o)->getJson('/pos/email/customers?email=SAM@example.test')->assertOk()->assertExactJson(['id' => $id]);
        $j = $this->actingAs($o)->getJson("/pos/email/customers/$id")->assertOk()->assertDontSee('PRIVATE-NOTE')->assertDontSee('private words')->json();
        $this->assertSame('Sam Sample', $j['values']['customer_name']);
        $this->assertSame(['ticket_ref' => 'RA-BOOK-1', 'device' => 'Google Pixel 9', 'repair' => 'Battery', 'booking_date' => 'Thursday 24 December 2026', 'booking_time' => '2:30pm'], array_slice($j['records'][0]['values'], 0, 5));
        $v = $j['records'][1]['values'];
        $this->assertSame(["RA-R$r", 'Apple iPhone 13', 'Cracked screen', '£139.00', 'Tuesday 29 December 2026', 'Alpha Phones one'], [$v['ticket_ref'], $v['device'], $v['repair'], $v['quote_total'], $v['eta_date'], $v['branch_name']]);
    }

    public function test_customers_stay_within_the_shop_branch_and_role(): void
    {
        $mb = $this->mailbox();
        $this->mailbox('b');
        $mine = $this->customer('a', 'Sam Sample', 'sam@example.test');
        $gone = $this->customer('a', 'Sam Erased', 'gone@example.test');
        DB::table('ra_customers')->where('id', $gone)->update(['erased_at' => now()]);
        $this->repair('a', $mine, 'one');
        $this->repair('a', $mine, 'two');
        // Another shop: nothing found, nothing opened.
        $b = $this->s['b']['owner'];
        $this->actingAs($b)->getJson('/pos/email/customers?q=sam')->assertOk()->assertExactJson(['customers' => []]);
        $this->actingAs($b)->getJson('/pos/email/customers?email=sam@example.test')->assertExactJson(['id' => null]);
        $this->actingAs($b)->getJson("/pos/email/customers/$mine")->assertNotFound();
        $this->actingAs($this->s['a']['owner'])->getJson("/pos/email/customers/$gone")->assertNotFound();
        // Staff without a mailbox they can send from are refused.
        $c = $this->s['a']['cashier'];
        $this->actingAs($c)->getJson('/pos/email/customers')->assertForbidden();
        DB::table('ra_business_mailbox_users')->insert(['mailbox_id' => $mb, 'user_id' => $c->id, 'can_send' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($c)->getJson("/pos/email/customers/$mine")->assertForbidden();
        // With sending allowed, only the records of their own branch.
        DB::table('ra_business_mailbox_users')->update(['can_send' => 1]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->s['a']['shop'], 'ra_branch_id' => $this->s['a']['one'], 'user_id' => $c->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertCount(1, $this->actingAs($c)->getJson("/pos/email/customers/$mine")->assertOk()->json('records'));
        // A technician sees only repairs assigned to them.
        $t = $this->s['a']['technician'];
        DB::table('ra_business_mailbox_users')->insert(['mailbox_id' => $mb, 'user_id' => $t->id, 'can_send' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->s['a']['shop'], 'ra_branch_id' => $this->s['a']['one'], 'user_id' => $t->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertCount(0, $this->actingAs($t)->getJson("/pos/email/customers/$mine")->assertOk()->json('records'));
    }

    public function test_sales_returns_buybacks_and_suppliers_fill_the_other_templates(): void
    {
        $mb = $this->mailbox();
        ['shop' => $shop, 'one' => $one, 'owner' => $o, 'cashier' => $c] = $this->s['a'];
        $id = $this->customer('a', 'Sam Sample', 'sam@example.test');
        $t = ['created_at' => now(), 'updated_at' => now()];
        $product = (int) DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Galaxy S24', 'sku' => 'G24', 'price_pence' => 40000] + $t);
        $sale = (int) DB::table('ra_sales')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $one, 'ra_customer_id' => $id, 'user_id' => $o->id, 'subtotal_pence' => 2000, 'vat_pence' => 0, 'total_pence' => 2000, 'paid_pence' => 2000, 'payment_method' => 'cash', 'status' => 'completed'] + $t);
        $line = (int) DB::table('ra_sale_lines')->insertGetId(['ra_sale_id' => $sale, 'ra_product_id' => $product, 'product_name' => 'Clear case', 'sku' => 'C1', 'quantity' => 2, 'unit_pence' => 1000, 'line_pence' => 2000, 'vat_bps' => 0, 'vat_pence' => 0] + $t);
        $ret = (int) DB::table('ra_sale_returns')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $one, 'ra_sale_id' => $sale, 'created_by' => $o->id, 'status' => 'requested', 'reason' => 'x'] + $t);
        DB::table('ra_sale_return_lines')->insert(['ra_sale_return_id' => $ret, 'ra_sale_line_id' => $line, 'quantity' => 1, 'amount_pence' => 1000, 'vat_pence' => 0] + $t);
        DB::table('ra_catalog_buy_intakes')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $one, 'product_id' => $product, 'customer_id' => $id, 'created_by' => $o->id, 'imei_serial' => 'SYNTHETIC-1', 'acquisition_pence' => 22000, 'payment_method' => 'cash', 'status' => 'recorded'] + $t);
        $r = collect($this->actingAs($o)->getJson("/pos/email/customers/$id")->assertOk()->assertDontSee('SYNTHETIC-1')->json('records'));
        $ref = 'RA-'.str_pad((string) $sale, 6, '0', STR_PAD_LEFT);
        $has = fn (string $label, array $want) => $this->assertSame($want, array_intersect_key($r->first(fn ($x) => str_starts_with($x['label'], $label))['values'], $want));
        $has("Sale $ref", ['order_ref' => $ref, 'item_list' => '2 x Clear case']);
        $has("Return #$ret", ['return_ref' => "#$ret", 'item_list' => '1 x Clear case', 'order_ref' => $ref]);
        $has('Bought from customer', ['device' => 'Galaxy S24', 'valuation_amount' => '£220.00']);
        // Suppliers: owners and managers only, own shop only.
        $sup = (int) DB::table('ra_po_suppliers')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Sample Parts Ltd', 'email' => 'parts@example.test'] + $t);
        $po = (int) DB::table('ra_purchase_orders')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $one, 'ra_po_supplier_id' => $sup, 'created_by' => $o->id, 'status' => 'submitted', 'reference' => 'PO-TEST-1', 'expected_delivery_on' => '2026-12-29'] + $t);
        DB::table('ra_purchase_order_lines')->insert(['ra_purchase_order_id' => $po, 'ra_product_id' => $product, 'product_name' => 'iPhone 13 screen', 'sku' => 'S1', 'quantity' => 5, 'unit_cost_pence' => 100, 'vat_bps' => 0] + $t);
        $this->actingAs($o)->getJson('/pos/email/customers?q=parts')->assertJsonPath('customers.0.supplier', true);
        $j = $this->actingAs($o)->getJson("/pos/email/suppliers/$sup")->assertOk()->json();
        $this->assertSame(['supplier_name' => 'Sample Parts Ltd'], $j['values']);
        $this->assertSame(['po_ref' => 'PO-TEST-1', 'eta_date' => 'Tuesday 29 December 2026', 'item_list' => '5 x iPhone 13 screen'], array_slice($j['records'][0]['values'], 0, 3));
        DB::table('ra_business_mailbox_users')->insert(['mailbox_id' => $mb, 'user_id' => $c->id, 'can_send' => 1] + $t);
        $this->actingAs($c)->getJson('/pos/email/customers?q=parts')->assertExactJson(['customers' => []]);
        $this->actingAs($c)->getJson("/pos/email/suppliers/$sup")->assertForbidden();
        $this->mailbox('b');
        $this->actingAs($this->s['b']['owner'])->getJson("/pos/email/suppliers/$sup")->assertNotFound();
        // The shared walk-in record is never offered.
        DB::table('ra_counter_walk_in_customers')->insert(['ra_shop_id' => $shop, 'ra_customer_id' => $id] + $t);
        $this->actingAs($o)->getJson('/pos/email/customers?q=sam+sample')->assertExactJson(['customers' => []]);
    }

    public function test_sent_emails_show_their_design_and_received_ones_stay_text(): void
    {
        $mb = $this->mailbox();
        $m = ['uid' => 5, 'from' => 'x@example.test', 'from_name' => '', 'to' => [], 'cc' => [], 'reply_to' => null, 'subject' => 'Hi', 'date' => null, 'message_id' => '', 'references' => '', 'text' => '', 'html' => '<h1>Designed</h1>', 'attachments' => [], 'automated' => null];
        $this->fake->box = ['INBOX' => [5 => $m], 'INBOX.Sent' => [5 => $m]];
        $o = $this->s['a']['owner'];
        $this->actingAs($o)->get("/pos/email/$mb/sent/5")->assertOk()->assertSee('<iframe sandbox title', false);
        $this->actingAs($o)->get("/pos/email/$mb/inbox/5")->assertOk()->assertDontSee('<iframe sandbox', false)->assertSee('Designed');
    }

    public function test_switch_off_goes_back_to_the_plain_box(): void
    {
        $mb = $this->mailbox();
        config(['ra_business_email.designed_compose' => false]);
        $this->assertFalse(RaEmailCompose::enabled());
        $this->actingAs($this->s['a']['owner'])->get("/pos/email/$mb/compose")->assertOk()->assertSee('This replaces what you have typed')->assertDontSee('ec-frame', false);
        $this->send($mb, ['body' => 'Hi [customer_name]', 'body_html' => '<p>no</p>'])->assertSessionHasNoErrors();
        $this->assertNull($this->fake->sent[0]->getHtmlBody());
        config(['ra_business_email.management_enabled' => false]);
        $this->actingAs($this->s['a']['owner'])->getJson('/pos/email/customers')->assertNotFound();
    }
}
