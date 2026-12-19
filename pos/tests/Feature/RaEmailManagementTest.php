<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\BusinessEmail\MailboxProvisioner;
use App\Services\BusinessEmail\MailConnector;
use App\Services\BusinessEmail\MailConnectorException;
use App\Services\RaBusinessEmail;
use App\Services\RaEmailAutoReplies;
use App\Services\RaEmailManagement;
use App\Services\RaEmailTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** In-memory mail server that also tracks read flags and automatic-mail markers. */
final class FakeManagedMailConnector implements MailConnector
{
    public array $sent = [];
    public array $messages = [];
    public array $seen = [];
    public ?string $failSend = null;

    public ?string $failVerify = null;
    public function verify(array $cfg): void { if ($this->failVerify) throw new MailConnectorException($this->failVerify); }
    public function send(array $cfg, Email $email): array
    {
        if ($this->failSend) throw new MailConnectorException($this->failSend);
        $this->sent[] = ['cfg' => $cfg, 'email' => $email];
        return ['<fake-'.count($this->sent).'@example.test>', $email->toString()];
    }
    public function folders(array $cfg): array { return ['INBOX', 'INBOX.Sent']; }
    public function list(array $cfg, string $folder, int $page, int $perPage, string $search = ''): array
    {
        $rows = array_reverse($this->messages[$cfg['email']][$folder] ?? [], true);
        $items = array_values(array_map(fn ($m) => ['uid' => $m['uid'], 'from' => $m['from'], 'from_name' => $m['from_name'], 'subject' => $m['subject'],
            'date' => $m['date'], 'seen' => in_array($m['uid'], $this->seen, true)], $rows));
        return ['total' => count($items), 'items' => array_slice($items, ($page - 1) * $perPage, $perPage)];
    }
    public function message(array $cfg, string $folder, int $uid, bool $markSeen = true): ?array
    {
        $m = $this->messages[$cfg['email']][$folder][$uid] ?? null;
        if (!$m) return null;
        if ($markSeen) $this->seen[] = $uid;
        return $m + ['attachments' => []];
    }
    public function attachment(array $cfg, string $folder, int $uid, string $id): ?array { return null; }
    public function appendSent(array $cfg, string $folder, string $raw): void {}
}

final class FakeProvisioner implements MailboxProvisioner
{
    public array $created = [];
    public function configured(): bool { return true; }
    public ?string $lastPassword = null;
    public function create(int $shop, string $address, int $quotaMb, ?string $password = null): array
    {
        $this->created[] = $address; $this->lastPassword = $password;
        return ['password' => $password ?? 'Synthetic-pass-123', 'imap_host' => 'mail.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'mail.example.test', 'smtp_port' => 465, 'smtp_encryption' => 'ssl'];
    }
    public array $changed = [];
    public function changePassword(int $shop, string $address, string $password): void { $this->changed[] = [$shop, $address, $password]; }
}

/** An address that already exists on the hosting. */
final class ExistingProvisioner implements MailboxProvisioner
{
    public array $changed = [];
    public function configured(): bool { return true; }
    public function create(int $shop, string $address, int $quotaMb, ?string $password = null): array
    {
        throw new \App\Services\BusinessEmail\AddressExistsException('This address already exists on your hosting. Reset its password to connect it to the POS.');
    }
    public function changePassword(int $shop, string $address, string $password): void { $this->changed[] = [$shop, $address, $password]; }
}

class RaEmailManagementTest extends TestCase
{
    use RefreshDatabase;

    private array $s = [];
    private FakeManagedMailConnector $fake;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_business_email.enabled' => true, 'ra_business_email.management_enabled' => true, 'ra_business_email.provisioning_enabled' => false,
            'ra_business_email.allow_private_hosts' => true, 'mail.default' => 'array']);
        $this->fake = new FakeManagedMailConnector();
        $this->app->instance(MailConnector::class, $this->fake);
        foreach (['a' => 'Alpha Phones', 'b' => 'Beta Mobiles'] as $k => $name) {
            $shop = RaShop::create(['name' => $name, 'slug' => $k.'-shop', 'contact_email' => $k.'@example.test', 'status' => 'approved']);
            $mk = fn ($role, $who) => User::create(['name' => "$name $who", 'email' => "$k-$who@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
            $this->s[$k] = ['shop' => (int) $shop->id, 'owner' => $mk('owner', 'owner'), 'manager' => $mk('manager', 'manager'), 'cashier' => $mk('cashier', 'cashier')];
        }
    }

    private function mailbox(string $k = 'a', string $local = 'hello'): int
    {
        return app(RaBusinessEmail::class)->connect($this->s[$k]['owner'], ['email' => "$local@$k.example", 'display_name' => 'Shop '.$k, 'username' => "$local@$k.example",
            'password' => 'Sample-mail-pass-1', 'imap_host' => 'mail.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'mail.example.test', 'smtp_port' => 465, 'smtp_encryption' => 'ssl']);
    }

    private function inbox(string $box, int $uid, array $m): void
    {
        $this->fake->messages[$box]['INBOX'][$uid] = $m + ['uid' => $uid, 'from_name' => 'Sample Customer', 'to' => [], 'cc' => [], 'reply_to' => null,
            'date' => now()->toIso8601String(), 'message_id' => "<msg-$uid@example.test>", 'references' => '', 'text' => '', 'html' => '', 'automated' => null];
    }

    // ---- switch -----------------------------------------------------------------------------------------------

    public function test_switch_off_keeps_business_email_exactly_as_before(): void
    {
        $id = $this->mailbox();
        $o = $this->s['a']['owner'];
        $this->actingAs($o)->get('/pos/email')->assertOk()->assertSee('Email Management')->assertSee('of 5 mailboxes used');
        config(['ra_business_email.management_enabled' => false]);
        $this->assertFalse(RaEmailManagement::enabled());
        foreach (['/pos/email/templates', '/pos/email/auto-replies', '/pos/email/signature', '/pos/email/new-address', "/pos/email/$id/drafts"] as $url) {
            $this->actingAs($o)->get($url)->assertNotFound();
        }
        $this->actingAs($o)->post('/pos/email/new-address', [])->assertNotFound();
        $this->actingAs($o)->get('/pos/email')->assertOk()->assertSee('Business Email')->assertDontSee('Email Management')->assertDontSee('mailboxes used');
        $this->actingAs($o)->get("/pos/email/$id/compose?template=platform:thank_you")->assertOk()->assertDontSee('Use a template')->assertDontSee('Thank you for choosing');
        // Business Email itself off: management is off too, whatever its own switch says.
        config(['ra_business_email.management_enabled' => true, 'ra_business_email.enabled' => false]);
        $this->assertFalse(RaEmailManagement::enabled());
        $this->actingAs($o)->get('/pos/email/templates')->assertNotFound();
        $this->artisan('ra:email-auto-replies')->expectsOutputToContain('switched off')->assertSuccessful();
    }

    // ---- scoping ----------------------------------------------------------------------------------------------

    public function test_templates_are_scoped_to_the_shop_and_to_owners_and_managers(): void
    {
        $this->mailbox();
        $a = $this->s['a'];
        $this->actingAs($a['manager'])->get('/pos/email/templates')->assertOk()->assertSee('Ready for collection')->assertSee('Purchase order {{po_ref}}')
            ->assertSee('data-template-card', false)->assertSee('data-template-search', false)->assertSee('>Select</a>', false)->assertDontSee('<table>', false)->assertSee('data-template-frame', false)->assertSee('/pos/email/templates/preview/frame', false);
        $this->actingAs($a['manager'])->get('/pos/email/templates?category=suppliers')->assertOk()->assertSee('Purchase order {{po_ref}}')->assertDontSee('Booking reminder');
        $this->actingAs($a['manager'])->get('/pos/email/templates?q=ready+to+collect')->assertOk()->assertSee('Ready for collection')->assertDontSee('Purchase order {{po_ref}}');
        $this->actingAs($a['cashier'])->get('/pos/email/templates')->assertForbidden();
        $this->actingAs($a['cashier'])->post('/pos/email/templates/copy', ['ref' => 'platform:thank_you'])->assertForbidden();
        $this->actingAs($a['manager'])->post('/pos/email/templates/copy', ['ref' => 'platform:thank_you'])->assertRedirect();
        $copy = (int) DB::table('ra_email_templates')->value('id');
        $this->assertSame($a['shop'], (int) DB::table('ra_email_templates')->value('ra_shop_id'));
        // Another shop cannot see, preview, edit or use the copy.
        $b = $this->s['b'];
        $this->actingAs($b['owner'])->get("/pos/email/templates/preview?ref=shop:$copy")->assertNotFound();
        $this->actingAs($b['owner'])->get("/pos/email/templates/$copy/edit")->assertNotFound();
        $this->actingAs($b['owner'])->post("/pos/email/templates/$copy", ['name' => 'x', 'category' => 'general', 'body_html' => '<p>x</p>'])->assertNotFound();
        $this->actingAs($b['owner'])->get('/pos/email/templates')->assertOk()->assertDontSee('(yours)');
        // Owner-only pages.
        $this->actingAs($a['manager'])->get('/pos/email/auto-replies')->assertForbidden();
        $this->actingAs($a['manager'])->get('/pos/email/new-address')->assertForbidden();
        $this->actingAs($a['cashier'])->post('/pos/email/auto-replies', [])->assertForbidden();
    }

    public function test_from_selector_only_offers_and_accepts_mailboxes_the_person_may_send_from(): void
    {
        $hello = $this->mailbox('a', 'hello');
        $sales = $this->mailbox('a', 'sales');
        $other = $this->mailbox('b', 'hello');
        $o = $this->s['a']['owner'];
        $cashier = $this->s['a']['cashier'];
        $this->actingAs($o)->post("/pos/email/$hello/assign", ['user_id' => $cashier->id, 'can_send' => 1]);
        $this->actingAs($o)->post("/pos/email/$sales/assign", ['user_id' => $cashier->id]); // read only
        $form = ['to' => 'customer@example.test', 'subject' => 'Hello', 'body' => 'Hi', 'mode' => 'new', 'action' => 'send'];

        $this->actingAs($cashier)->get("/pos/email/$hello/compose")->assertOk()->assertDontSee('name="from_mailbox"', false);
        $this->actingAs($cashier)->post("/pos/email/$hello/send", $form + ['client_token' => str_repeat('a', 20), 'from_mailbox' => $sales])->assertForbidden();
        $this->actingAs($cashier)->post("/pos/email/$hello/send", $form + ['client_token' => str_repeat('b', 20), 'from_mailbox' => $other])->assertNotFound();
        $this->assertCount(0, $this->fake->sent);
        $this->actingAs($cashier)->post("/pos/email/$hello/send", $form + ['client_token' => str_repeat('c', 20), 'from_mailbox' => $hello])->assertRedirect();
        $this->assertCount(1, $this->fake->sent);

        // The owner may pick either mailbox; the message goes out from the chosen one and the draft is cleared.
        $this->actingAs($o)->get("/pos/email/$hello/compose")->assertOk()->assertSee('name="from_mailbox"', false)->assertSee('sales@a.example');
        $draft = app(RaBusinessEmail::class)->saveDraft($o, $hello, ['to' => 'customer@example.test', 'subject' => 'Draft', 'body' => 'x']);
        $this->actingAs($o)->post("/pos/email/$hello/send", $form + ['client_token' => str_repeat('d', 20), 'from_mailbox' => $sales, 'draft_id' => $draft])
            ->assertRedirect("/pos/email/$sales/inbox");
        $this->assertSame('sales@a.example', $this->fake->sent[1]['cfg']['email']);
        $this->assertSame('sales@a.example', $this->fake->sent[1]['email']->getFrom()[0]->getAddress());
        $this->assertSame(0, DB::table('ra_business_email_drafts')->count());
        // Drafts list: own mailboxes only.
        $this->actingAs($o)->get("/pos/email/$hello/drafts")->assertOk()->assertSee('No drafts');
        $this->actingAs($this->s['b']['owner'])->get("/pos/email/$hello/drafts")->assertNotFound();
        $this->actingAs($cashier)->get("/pos/email/$sales/drafts")->assertForbidden();
    }

    // ---- templates --------------------------------------------------------------------------------------------

    public function test_placeholders_are_checked_on_save_and_values_are_escaped(): void
    {
        $m = $this->s['a']['manager'];
        $id = app(RaEmailTemplates::class)->copy($m, 'platform:thank_you');
        $this->actingAs($m)->post("/pos/email/templates/$id", ['name' => 'Mine', 'category' => 'general', 'subject' => 'Hi {{customer_name}}',
            'body_html' => '<p>Hello {{bank_details}}</p>'])->assertSessionHasErrors('body_html');
        $this->actingAs($m)->post("/pos/email/templates/$id", ['name' => 'Mine', 'category' => 'general', 'subject' => 'Hi {{password}}',
            'body_html' => '<p>Hello</p>'])->assertSessionHasErrors('subject');
        $this->actingAs($m)->post("/pos/email/templates/$id", ['name' => 'Mine', 'category' => 'general', 'subject' => 'Hi {{ customer_name }}',
            'body_html' => '<p onclick="x()">Hello {{customer_name}}</p><script>alert(1)</script><a href="javascript:alert(1)">bad</a><a href="https://example.test">ok</a>'])
            ->assertRedirect();
        $saved = DB::table('ra_email_templates')->find($id);
        $this->assertStringNotContainsString('onclick', $saved->body_html);
        $this->assertStringNotContainsString('<script', $saved->body_html);
        $this->assertStringNotContainsString('javascript:', $saved->body_html);
        $this->assertStringContainsString('href="https://example.test"', $saved->body_html);

        $t = app(RaEmailTemplates::class)->find($this->s['a']['shop'], "shop:$id");
        $out = RaEmailTemplates::render($t, ['customer_name' => '<b>Eve</b> & "co"']);
        $this->assertStringContainsString('&lt;b&gt;Eve&lt;/b&gt; &amp;', $out['html']);
        $this->assertStringNotContainsString('<b>Eve</b>', $out['html']);
        $this->assertStringContainsString('<b>Eve</b> & "co"', $out['subject'], 'subject is plain text');
        $this->assertStringContainsString('Hello <b>Eve</b>', $out['text'], 'plain-text fallback');
        $this->assertStringContainsString('max-width:600px', $out['html'], 'mobile-friendly wrapper');

        // Compose inserts the rendered text, with [markers] for details the POS cannot fill in.
        $mb = $this->mailbox();
        $this->actingAs($this->s['a']['owner'])->get("/pos/email/$mb/compose?template=platform:ready_for_collection")->assertOk()
            ->assertSee('[device]')->assertSee('[customer_name]')->assertSee('Alpha Phones');
        $this->actingAs($this->s['b']['owner'])->get('/pos/email/'.$this->mailbox('b')."/compose?template=shop:$id")->assertNotFound();
    }

    public function test_a_default_can_only_be_set_after_previewing_that_version(): void
    {
        $m = $this->s['a']['manager'];
        $lib = app(RaEmailTemplates::class);
        $this->actingAs($m)->post('/pos/email/templates/default', ['target' => 'event:booking_confirmed', 'ref' => 'platform:booking_confirmation', 'preview_token' => ''])
            ->assertSessionHasErrors('preview');
        $this->assertSame(0, DB::table('ra_email_template_defaults')->count());
        $page = $this->actingAs($m)->get('/pos/email/templates/preview?ref=platform:booking_confirmation')->assertOk()->assertSee('Use this version as a default');
        preg_match('/name="preview_token" value="([^"]+)"/', $page->getContent(), $mm);
        $this->actingAs($m)->get('/pos/email/templates/preview/frame?ref=platform:booking_confirmation')->assertOk()
            ->assertHeader('Content-Security-Policy')->assertSee('Sam Taylor');
        $this->actingAs($m)->post('/pos/email/templates/default', ['target' => 'event:booking_confirmed', 'ref' => 'platform:booking_confirmation', 'preview_token' => $mm[1]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['event:booking_confirmed' => 'platform:booking_confirmation'], RaEmailTemplates::defaults($this->s['a']['shop']));
        // Another user's token, or a token for an earlier version of an edited template, does not count.
        $this->assertFalse($lib->previewValid($this->s['a']['owner'], 'platform:booking_confirmation', $mm[1]));
        $id = $lib->copy($m, 'platform:thank_you');
        $token = $lib->previewToken($m, "shop:$id");
        $lib->update($m, $id, ['name' => 'Thanks', 'category' => 'general', 'subject' => 'Thanks', 'body_html' => '<p>Changed</p>']);
        $this->expectException(ValidationException::class);
        $lib->setDefault($m, 'event:booking_confirmed', "shop:$id", $token);
    }

    // ---- provisioning -----------------------------------------------------------------------------------------

    public function test_new_address_requests_need_a_verified_domain_respect_the_limit_and_are_idempotent(): void
    {
        $o = $this->s['a']['owner'];
        $svc = app(RaEmailManagement::class);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->s['a']['shop'], 'domain' => 'www.alpha-phones.test', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->s['b']['shop'], 'domain' => 'beta-mobiles.test', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(['alpha-phones.test'], RaEmailManagement::verifiedDomains($this->s['a']['shop']));
        $this->actingAs($o)->post('/pos/email/new-address', ['local_part' => 'bookings', 'domain' => 'beta-mobiles.test', 'idempotency_key' => str_repeat('k', 20)])
            ->assertSessionHasErrors('domain');
        $this->actingAs($o)->post('/pos/email/new-address', ['local_part' => 'bookings', 'domain' => 'gmail.com', 'idempotency_key' => str_repeat('k', 20)])
            ->assertSessionHasErrors('domain');
        $this->actingAs($this->s['a']['manager'])->post('/pos/email/new-address', ['local_part' => 'x', 'domain' => 'alpha-phones.test', 'idempotency_key' => str_repeat('k', 20)])
            ->assertForbidden();

        // Switched off: the request is saved, blocked with a plain message, and nothing is created.
        $this->actingAs($o)->post('/pos/email/new-address', ['local_part' => 'Bookings', 'domain' => 'alpha-phones.test', 'idempotency_key' => str_repeat('k', 20)])
            ->assertRedirect()->assertSessionHas('message', fn ($m) => str_contains($m, 'not set up yet'));
        $req = DB::table('ra_email_provision_requests')->first();
        $this->assertSame(['bookings@alpha-phones.test', 'blocked', 0], [$req->address, $req->status, (int) $req->attempts]);

        // Retry with the same key once provisioning works: one mailbox, one request row.
        config(['ra_business_email.provisioning_enabled' => true]);
        $prov = new FakeProvisioner();
        $this->app->instance(MailboxProvisioner::class, $prov);
        $svc = app(RaEmailManagement::class);
        $r1 = $svc->requestAddress($o, 'bookings', 'alpha-phones.test', str_repeat('k', 20));
        $r2 = $svc->requestAddress($o, 'bookings', 'alpha-phones.test', str_repeat('k', 20));
        $this->assertSame('created', $r1->status);
        $this->assertSame($r1->id, $r2->id);
        $this->assertSame(['bookings@alpha-phones.test'], $prov->created);
        $this->assertSame(1, DB::table('ra_email_provision_requests')->count());
        $this->assertSame(1, DB::table('ra_business_mailboxes')->where('email', 'bookings@alpha-phones.test')->count());
        $this->assertNotNull(DB::table('ra_audit_logs')->where('action', 'business_email.address_created')->first());
        try { $svc->requestAddress($o, 'bookings', 'alpha-phones.test', str_repeat('z', 20)); $this->fail('duplicate address'); } catch (ValidationException) {}

        // The limit counts connected mailboxes and requests in progress.
        config(['ra_business_email.mailbox_limit' => 2]);
        $this->mailbox('a', 'hello');
        $this->assertSame(['used' => 2, 'limit' => 2, 'available' => 0, 'storage' => null], RaEmailManagement::usage($this->s['a']['shop']));
        $this->actingAs($o)->post('/pos/email/new-address', ['local_part' => 'sales', 'domain' => 'alpha-phones.test', 'idempotency_key' => str_repeat('n', 20)])
            ->assertSessionHasErrors('local_part');
        $this->assertSame(['bookings@alpha-phones.test'], $prov->created);
    }

    public function test_a_created_address_shows_its_password_once_and_the_form_suggests_pos(): void
    {
        $o = $this->s['a']['owner'];
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->s['a']['shop'], 'domain' => 'alpha-phones.test', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($o)->get('/pos/email/new-address')->assertOk()->assertSee('value="pos"', false)->assertSee('Create address');
        config(['ra_business_email.provisioning_enabled' => true]);
        $this->app->instance(MailboxProvisioner::class, new FakeProvisioner());
        $this->actingAs($o)->post('/pos/email/new-address', ['local_part' => 'pos', 'domain' => 'alpha-phones.test', 'idempotency_key' => str_repeat('p', 20)])
            ->assertRedirect()->assertSessionHas('mailbox_created', ['address' => 'pos@alpha-phones.test', 'password' => 'Synthetic-pass-123']);
        $this->actingAs($o)->withSession(['mailbox_created' => ['address' => 'pos@alpha-phones.test', 'password' => 'Synthetic-pass-123']])
            ->get('/pos/email/new-address')->assertSee('data-mailbox-password', false)->assertSee('shown only once');
        $this->actingAs($o)->get('/pos/email/new-address')->assertDontSee('Synthetic-pass-123');
        $this->assertNull(DB::table('ra_email_provision_requests')->where('address', 'pos@alpha-phones.test')->value('last_error'));
    }

    public function test_19_dec_call_pos_domain_from_the_shops_own_pos_site_and_an_optional_own_password(): void
    {
        $o = $this->s['a']['owner'];
        // The shop's POS / website on our hosting is the only place its domain is recorded.
        DB::table('ra_frontend_sites')->insert(['host' => 'testweb.alpha-phones.test', 'slug' => 'alpha-test', 'ra_shop_id' => $this->s['a']['shop'], 'secret' => encrypt('x'), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(['alpha-phones.test'], \App\Services\RaEmailManagement::shopDomains($this->s['a']['shop']));
        $this->assertSame([], \App\Services\RaEmailManagement::shopDomains($this->s['b']['shop']));
        $this->assertSame('pos@alpha-phones.test', \App\Services\RaPosMailbox::address($this->s['a']['shop']));
        $this->actingAs($o)->get('/pos/email/new-address')->assertOk()->assertSee('@ alpha-phones.test')->assertSee('Password (optional)');

        config(['ra_business_email.provisioning_enabled' => true]);
        $this->app->instance(MailboxProvisioner::class, $prov = new FakeProvisioner());
        $this->actingAs($o)->post('/pos/email/new-address', ['local_part' => 'pos', 'domain' => 'alpha-phones.test', 'password' => 'short', 'idempotency_key' => str_repeat('q', 20)])
            ->assertSessionHasErrors('password');
        $this->assertSame([], $prov->created);
        $this->actingAs($o)->post('/pos/email/new-address', ['local_part' => 'pos', 'domain' => 'alpha-phones.test', 'password' => 'Owner-Chosen-Pass-42', 'idempotency_key' => str_repeat('q', 20)])
            ->assertRedirect()->assertSessionMissing('mailbox_created');
        $this->assertSame('Owner-Chosen-Pass-42', $prov->lastPassword);
        $this->assertSame('connected', DB::table('ra_business_mailboxes')->where('email', 'pos@alpha-phones.test')->value('status'));
        // Created on the hosting but the first login check fails: the mailbox and its password are kept, never lost.
        $this->fake->failVerify = 'Login not ready yet.';
        $this->actingAs($o)->post('/pos/email/new-address', ['local_part' => 'bookings', 'domain' => 'alpha-phones.test', 'idempotency_key' => str_repeat('s', 20)])
            ->assertRedirect()->assertSessionHas('mailbox_created');
        $kept = DB::table('ra_business_mailboxes')->where('email', 'bookings@alpha-phones.test')->first();
        $this->assertSame(['error', 'Synthetic-pass-123'], [$kept->status, \Illuminate\Support\Facades\Crypt::decryptString($kept->secret)]);
        $this->fake->failVerify = null;
        app(\App\Services\RaBusinessEmail::class)->reconnect($o, (int) $kept->id, []);
        $this->assertSame('connected', DB::table('ra_business_mailboxes')->where('id', $kept->id)->value('status'));
        // The other shop cannot use this shop's domain.
        $this->actingAs($this->s['b']['owner'])->post('/pos/email/new-address', ['local_part' => 'x', 'domain' => 'alpha-phones.test', 'idempotency_key' => str_repeat('r', 20)])
            ->assertSessionHasErrors('domain');
        // Mailbox page leads with creating an address on our hosting.
        $this->actingAs($o)->get('/pos/email')->assertSee('+ Create email address')->assertSee('Connect a mailbox from another provider');
    }

    public function test_19_dec_call_an_existing_address_on_our_hosting_connects_with_just_the_password(): void
    {
        $o = $this->s['a']['owner'];
        DB::table('ra_frontend_sites')->insert(['host' => 'pos.alpha-phones.test', 'slug' => 'alpha-pos', 'ra_shop_id' => $this->s['a']['shop'], 'secret' => encrypt('x'), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($o)->get('/pos/email/connect')->assertOk()->assertSee('data-hosted-connect', false)->assertSee('value="pos@alpha-phones.test"', false)
            ->assertSee('Another email provider');
        $this->actingAs($o)->post('/pos/email/connect', ['email' => 'pos@alpha-phones.test', 'password' => 'Existing-Box-Pass-9'])->assertRedirect();
        $mb = DB::table('ra_business_mailboxes')->where('email', 'pos@alpha-phones.test')->first();
        $this->assertSame(['connected', 'mail.alpha-phones.test', 993, 'mail.alpha-phones.test', 465, 'pos@alpha-phones.test'],
            [$mb->status, $mb->imap_host, (int) $mb->imap_port, $mb->smtp_host, (int) $mb->smtp_port, $mb->username]);
        // An address on someone else's domain still needs its server details.
        $this->actingAs($o)->post('/pos/email/connect', ['email' => 'me@gmail.example', 'password' => 'x-pass'])->assertSessionHasErrors();
        $this->assertFalse(DB::table('ra_business_mailboxes')->where('email', 'me@gmail.example')->exists());
        // The other shop gets the full form only.
        $this->actingAs($this->s['b']['owner'])->get('/pos/email/connect')->assertOk()->assertDontSee('data-hosted-connect', false);

        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        // Settings for our own hosted mailbox: no server settings, and the password can be changed from the POS.
        $page = $this->actingAs($o)->get('/pos/email/'.$mb->id.'/settings')->assertOk()->assertSee('data-hosted-password', false);
        $page->assertDontSee('IMAP server')->assertDontSee('SMTP port')->assertDontSee('mail.alpha-phones.test');
        $this->actingAs($o)->post('/pos/email/'.$mb->id.'/password', ['new_password' => 'Fresh-Box-Pass-22'])->assertSessionHasErrors('new_password'); // provisioning off
        config(['ra_business_email.provisioning_enabled' => true]);
        $this->app->instance(MailboxProvisioner::class, $prov = new FakeProvisioner());
        $this->actingAs($o)->post('/pos/email/'.$mb->id.'/password', ['new_password' => 'weak'])->assertSessionHasErrors('new_password');
        $this->actingAs($o)->post('/pos/email/'.$mb->id.'/password', ['new_password' => 'Fresh-Box-Pass-22'])->assertSessionHasNoErrors()->assertSessionMissing('mailbox_password');
        $this->assertSame([[$this->s['a']['shop'], 'pos@alpha-phones.test', 'Fresh-Box-Pass-22']], $prov->changed);
        $this->assertSame('Fresh-Box-Pass-22', \Illuminate\Support\Facades\Crypt::decryptString(DB::table('ra_business_mailboxes')->where('id', $mb->id)->value('secret')));
        $this->actingAs($o)->post('/pos/email/'.$mb->id.'/password', ['new_password' => ''])->assertSessionHas('mailbox_password');
        $this->assertSame(20, strlen($prov->changed[1][2]));
        // Staff, other shops, and mailboxes with another provider cannot use it.
        $this->actingAs($this->s['a']['manager'])->post('/pos/email/'.$mb->id.'/password', ['new_password' => 'Fresh-Box-Pass-33'])->assertForbidden();
        $other = $this->mailbox('a', 'hello');
        $this->actingAs($o)->post('/pos/email/'.$other.'/password', ['new_password' => 'Fresh-Box-Pass-33'])->assertSessionHasErrors('new_password');
        $this->actingAs($this->s['b']['owner'])->post('/pos/email/'.$mb->id.'/password', ['new_password' => 'Fresh-Box-Pass-33'])->assertNotFound();
        $this->assertCount(2, $prov->changed);
    }

    // ---- signatures -------------------------------------------------------------------------------------------

    public function test_signatures_are_per_person_per_mailbox_and_suggested_from_public_details_only(): void
    {
        $mb = $this->mailbox();
        $o = $this->s['a']['owner'];
        $cashier = $this->s['a']['cashier'];
        $this->actingAs($cashier)->get('/pos/email/signature')->assertForbidden();
        $this->actingAs($o)->post("/pos/email/$mb/assign", ['user_id' => $cashier->id, 'can_send' => 1]);
        $page = $this->actingAs($cashier)->get('/pos/email/signature')->assertOk()->assertSee('Alpha Phones cashier');
        $this->assertStringNotContainsString('a-cashier@example.test', $page->getContent(), 'never the staff login email');
        $this->actingAs($cashier)->post('/pos/email/signature', ['mailbox_id' => $mb, 'body' => "Cam\nAlpha Phones"])->assertRedirect();
        $this->actingAs($cashier)->get("/pos/email/$mb/compose")->assertOk()->assertSee("-- \nCam", false);
        $this->actingAs($o)->get("/pos/email/$mb/compose")->assertOk()->assertDontSee('Cam');
        $this->actingAs($this->s['b']['owner'])->post('/pos/email/signature', ['mailbox_id' => $mb, 'body' => 'x'])->assertNotFound();
        $this->assertSame(1, DB::table('ra_email_signatures')->count());
    }

    // ---- auto-replies -----------------------------------------------------------------------------------------

    private function rule(int $mb, string $template = 'platform:repair_enquiry_ack'): int
    {
        return app(RaEmailAutoReplies::class)->create($this->s['a']['owner'], ['mailbox_id' => $mb, 'name' => 'Repairs', 'trigger_type' => 'keywords',
            'keywords' => 'repair, cracked screen', 'template_ref' => $template]);
    }

    public function test_auto_reply_rules_start_off_in_dry_run_and_refuse_templates_needing_job_details(): void
    {
        $mb = $this->mailbox();
        $auto = app(RaEmailAutoReplies::class);
        try { $this->rule($mb, 'platform:booking_confirmation'); $this->fail('booking details cannot be filled in'); } catch (ValidationException $e) {
            $this->assertStringContainsString('booking_date', collect($e->errors())->flatten()->first());
        }
        try { $this->rule($mb, 'platform:custom_blank'); $this->fail('needs a subject'); } catch (ValidationException) {}
        $id = $this->rule($mb);
        $rule = DB::table('ra_email_auto_reply_rules')->find($id);
        $this->assertSame([0, 1], [(int) $rule->enabled, (int) $rule->dry_run]);
        $this->actingAs($this->s['b']['owner'])->post("/pos/email/auto-replies/$id/toggle", ['on' => 1])->assertNotFound();
        try { $auto->setLive($this->s['a']['owner'], $id, true, false); $this->fail('needs confirmation'); } catch (ValidationException) {}
        $this->assertSame(1, (int) DB::table('ra_email_auto_reply_rules')->where('id', $id)->value('dry_run'));
        // Switched-off rules are not processed.
        $this->inbox('hello@a.example', 1, ['from' => 'customer@example.test', 'subject' => 'Repair please']);
        $this->artisan('ra:email-auto-replies')->assertSuccessful();
        $this->assertSame(0, DB::table('ra_email_auto_reply_log')->count());
    }

    public function test_dry_run_logs_without_sending_and_protects_against_duplicates_loops_and_bounces(): void
    {
        $mb = $this->mailbox();
        $id = $this->rule($mb);
        $o = $this->s['a']['owner'];
        $this->actingAs($o)->post("/pos/email/auto-replies/$id/toggle", ['on' => 1]);
        $this->inbox('hello@a.example', 1, ['from' => 'customer@example.test', 'from_name' => 'Ann <script>', 'subject' => 'Repair quote', 'text' => 'My cracked screen']);
        $this->inbox('hello@a.example', 2, ['from' => 'customer@example.test', 'subject' => 'Another repair', 'message_id' => '<msg-2@example.test>']);
        $this->inbox('hello@a.example', 3, ['from' => 'mailer-daemon@example.test', 'subject' => 'Undelivered repair mail']);
        $this->inbox('hello@a.example', 4, ['from' => 'shop@example.test', 'subject' => 'Repair', 'automated' => 'Auto-Submitted: auto-replied']);
        $this->inbox('hello@a.example', 5, ['from' => 'hello@a.example', 'subject' => 'Repair loop']);
        $this->inbox('hello@a.example', 6, ['from' => 'other@example.test', 'subject' => 'Opening times?']);
        $this->inbox('hello@a.example', 7, ['from' => 'news@example.test', 'subject' => 'Repair offers', 'automated' => 'List-Unsubscribe header']);

        $this->artisan('ra:email-auto-replies')->expectsOutputToContain('Would send 1')->assertSuccessful();
        $this->assertCount(0, $this->fake->sent, 'dry run never sends');
        $this->assertSame([], $this->fake->seen, 'auto-replies never mark mail as read');
        $log = DB::table('ra_email_auto_reply_log')->orderBy('id')->get()->keyBy('source_ref');
        $this->assertSame('would_send', $log['msg-1@example.test']->status);
        $this->assertSame('c***@example.test', $log['msg-1@example.test']->sender_masked);
        $this->assertSame('Already replied to this sender recently', $log['msg-2@example.test']->reason);
        $this->assertSame('skipped', $log['msg-3@example.test']->status);
        $this->assertSame('Auto-Submitted: auto-replied', $log['msg-4@example.test']->reason);
        $this->assertStringContainsString('own mailboxes', $log['msg-5@example.test']->reason);
        $this->assertFalse(isset($log['msg-6@example.test']), 'no keyword, nothing logged');
        $this->assertSame('skipped', $log['msg-7@example.test']->status);
        $this->assertStringNotContainsString('customer@example.test', json_encode(DB::table('ra_email_auto_reply_log')->get()));

        // Running again adds nothing: one log entry per message per rule.
        $count = DB::table('ra_email_auto_reply_log')->count();
        $this->actingAs($o)->post("/pos/email/auto-replies/$id/preview")->assertRedirect();
        $this->assertSame($count, DB::table('ra_email_auto_reply_log')->count());
        $this->actingAs($o)->get('/pos/email/auto-replies')->assertOk()->assertSee('Would reply (dry run)')->assertSee('c***@example.test');
    }

    public function test_a_live_rule_sends_one_marked_reply_per_message_and_only_for_mail_received_after_going_live(): void
    {
        $mb = $this->mailbox();
        $id = $this->rule($mb);
        $o = $this->s['a']['owner'];
        $this->inbox('hello@a.example', 1, ['from' => 'old@example.test', 'subject' => 'Repair', 'date' => now()->subHour()->toIso8601String()]);
        $this->actingAs($o)->post("/pos/email/auto-replies/$id/toggle", ['on' => 1]);
        $this->actingAs($o)->post("/pos/email/auto-replies/$id/live", ['live' => 1, 'confirm' => 1])->assertRedirect();
        $this->inbox('hello@a.example', 2, ['from' => 'customer@example.test', 'from_name' => 'Ann <b>', 'subject' => 'Repair quote',
            'date' => now()->addMinute()->toIso8601String()]);

        $this->artisan('ra:email-auto-replies')->expectsOutputToContain('sent 1')->assertSuccessful();
        $this->artisan('ra:email-auto-replies')->assertSuccessful();
        $this->assertCount(1, $this->fake->sent);
        $email = $this->fake->sent[0]['email'];
        $this->assertSame('customer@example.test', $email->getTo()[0]->getAddress());
        $this->assertSame('hello@a.example', $email->getFrom()[0]->getAddress());
        $this->assertSame('auto-replied', $email->getHeaders()->get('Auto-Submitted')->getBodyAsString());
        $this->assertStringContainsString('msg-2@example.test', $email->getHeaders()->get('In-Reply-To')->getBodyAsString());
        $this->assertStringContainsString('Hi Ann &lt;b&gt;', $email->getHtmlBody());
        $this->assertStringContainsString('Alpha Phones', $email->getTextBody());
        $this->assertSame(1, DB::table('ra_email_auto_reply_log')->where('mode', 'live')->where('status', 'sent')->count());
        $this->assertSame(0, DB::table('ra_email_auto_reply_log')->where('source_ref', 'msg-1@example.test')->count(), 'mail from before going live is left alone');
        $this->assertNotNull(DB::table('ra_audit_logs')->where('action', 'business_email.auto_reply_live')->first());
        $this->assertNotNull(DB::table('ra_audit_logs')->where('action', 'business_email.auto_reply_sent')->first());

        // A failed send is logged and not retried automatically.
        $this->fake->failSend = 'The outgoing mail server refused the message.';
        $this->inbox('hello@a.example', 3, ['from' => 'new@example.test', 'subject' => 'Repair', 'date' => now()->addMinutes(2)->toIso8601String()]);
        $this->artisan('ra:email-auto-replies')->expectsOutputToContain('failed 1')->assertSuccessful();
        $this->artisan('ra:email-auto-replies')->assertSuccessful();
        $this->assertSame(1, DB::table('ra_email_auto_reply_log')->where('status', 'failed')->count());
        $this->assertCount(1, $this->fake->sent);
    }

    public function test_19_dec_call_existing_address_is_reset_and_connected_only_after_the_owner_confirms_and_no_server_settings_show(): void
    {
        $o = $this->s['a']['owner'];
        DB::table('ra_frontend_sites')->insert(['host' => 'pos.alpha-phones.test', 'slug' => 'alpha-pos', 'ra_shop_id' => $this->s['a']['shop'], 'secret' => encrypt('x'), 'created_at' => now(), 'updated_at' => now()]);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        config(['ra_business_email.provisioning_enabled' => true]);
        $this->app->instance(MailboxProvisioner::class, $prov = new ExistingProvisioner());
        foreach (['/pos/email', '/pos/email/new-address'] as $url) {
            $this->actingAs($o)->get($url)->assertOk()->assertDontSee('IMAP')->assertDontSee('SMTP')->assertDontSee('993')->assertDontSee('mail.alpha-phones.test');
        }
        $this->actingAs($o)->get('/pos/email/new-address')->assertSee('data-password-help', false)->assertSee('leave it empty and the POS makes a strong password');

        $key = str_repeat('k', 40);
        $this->actingAs($o)->post('/pos/email/new-address', ['local_part' => 'pos', 'domain' => 'alpha-phones.test', 'idempotency_key' => $key]);
        $req = DB::table('ra_email_provision_requests')->where('address', 'pos@alpha-phones.test')->first();
        $this->assertSame('failed', $req->status);
        $this->assertSame([], $prov->changed);                       // nothing reset without the owner's confirmation
        $this->assertFalse(DB::table('ra_business_mailboxes')->where('email', 'pos@alpha-phones.test')->exists());
        $this->actingAs($o)->get('/pos/email/new-address')->assertSee('data-reset-existing', false)->assertSee('Reset password and connect');

        $this->actingAs($this->s['a']['manager'])->post('/pos/email/new-address/'.$req->id.'/retry', ['reset_existing' => 1])->assertForbidden();
        $this->actingAs($this->s['b']['owner'])->post('/pos/email/new-address/'.$req->id.'/retry', ['reset_existing' => 1])->assertNotFound();
        $this->assertSame([], $prov->changed);

        $this->actingAs($o)->post('/pos/email/new-address/'.$req->id.'/retry', ['reset_existing' => 1])->assertSessionHas('mailbox_created');
        $this->assertCount(1, $prov->changed);
        $this->assertSame('pos@alpha-phones.test', $prov->changed[0][1]);
        $mb = DB::table('ra_business_mailboxes')->where('email', 'pos@alpha-phones.test')->first();
        $this->assertSame(['connected', 'mail.alpha-phones.test'], [$mb->status, $mb->imap_host]);
        $this->assertSame($prov->changed[0][2], \Illuminate\Support\Facades\Crypt::decryptString($mb->secret));
        $this->assertSame('created', DB::table('ra_email_provision_requests')->where('id', $req->id)->value('status'));
        $this->assertDatabaseHas('ra_audit_logs', ['ra_shop_id' => $this->s['a']['shop'], 'action' => 'business_email.mailbox_password_reset']);
    }
}
