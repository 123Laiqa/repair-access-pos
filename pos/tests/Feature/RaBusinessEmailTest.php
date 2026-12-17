<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\BusinessEmail\MailConnector;
use App\Services\BusinessEmail\MailConnectorException;
use App\Services\RaNewsletter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** In-memory mail server standing in for IMAP/SMTP. */
final class FakeMailConnector implements MailConnector
{
    public array $sent = [];
    public array $appended = [];
    public array $verified = [];
    public ?string $failVerify = null;
    public ?string $failSend = null;
    public array $folders = ['INBOX', 'INBOX.Sent', 'INBOX.Drafts'];
    public array $messages = [];

    public function verify(array $cfg): void { $this->verified[] = $cfg; if ($this->failVerify) throw new MailConnectorException($this->failVerify); }
    public function send(array $cfg, Email $email): array
    {
        if ($this->failSend) throw new MailConnectorException($this->failSend);
        $this->sent[] = ['cfg' => $cfg, 'email' => $email];
        return ['<fake-'.count($this->sent).'@example.test>', $email->toString()];
    }
    public function folders(array $cfg): array { return $this->folders; }
    public array $searches = [];
    public function list(array $cfg, string $folder, int $page, int $perPage, string $search = ''): array
    {
        $this->searches[] = $search;
        $rows = array_filter($this->messages[$folder] ?? [], fn ($m) => $search === '' || stripos($m['subject'].' '.$m['from'].' '.$m['text'].' '.$m['html'], $search) !== false);
        $items = array_values(array_map(fn ($m) => ['uid' => $m['uid'], 'from' => $m['from'], 'from_name' => $m['from_name'], 'subject' => $m['subject'], 'date' => $m['date'], 'seen' => false], $rows));
        return ['total' => count($items), 'items' => array_slice($items, ($page - 1) * $perPage, $perPage)];
    }
    public function message(array $cfg, string $folder, int $uid, bool $markSeen = true): ?array
    {
        $m = $this->messages[$folder][$uid] ?? null;
        if (!$m) return null;
        $m['attachments'] = array_map(fn ($a, $i) => ['id' => (string) $i, 'name' => $a['name'], 'size' => strlen($a['content']), 'type' => $a['type']], $m['files'] ?? [], array_keys($m['files'] ?? []));
        return $m;
    }
    public function attachment(array $cfg, string $folder, int $uid, string $id): ?array { return $this->messages[$folder][$uid]['files'][(int) $id] ?? null; }
    public function appendSent(array $cfg, string $folder, string $raw): void { $this->appended[] = [$folder, $raw]; }
}

class RaBusinessEmailTest extends TestCase
{
    use RefreshDatabase;

    private array $s = [];
    private FakeMailConnector $fake;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_business_email.enabled' => true, 'ra_business_email.allow_private_hosts' => false, 'mail.default' => 'array']);
        $this->fake = new FakeMailConnector();
        $this->app->instance(MailConnector::class, $this->fake);
        foreach (['a' => 'Alpha Phones', 'b' => 'Beta Mobiles'] as $k => $name) {
            $shop = RaShop::create(['name' => $name, 'slug' => $k.'-shop', 'contact_email' => $k.'@example.test', 'status' => 'approved']);
            $mk = fn ($role, $who) => User::create(['name' => "$name $who", 'email' => "$k-$who@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
            $this->s[$k] = ['shop' => (int) $shop->id, 'owner' => $mk('owner', 'owner'), 'cashier' => $mk('cashier', 'cashier'), 'tech' => $mk('technician', 'tech')];
        }
        $this->fake->messages['INBOX'][7] = ['uid' => 7, 'from' => 'customer@example.test', 'from_name' => 'Sample Customer', 'to' => [['email' => 'hello@alpha.example', 'name' => '']],
            'cc' => [['email' => 'other@example.test', 'name' => '']], 'reply_to' => null, 'subject' => 'Screen quote', 'date' => '2026-12-09T10:00:00+00:00',
            'message_id' => '<orig-7@example.test>', 'references' => '<older@example.test>', 'text' => '', 'html' => '<p>Hi,<br>how much?</p><script>alert(1)</script>',
            'files' => [['name' => 'photo.jpg', 'type' => 'image/jpeg', 'content' => 'JPEGDATA']]];
    }

    /** Connect a mailbox for a shop directly through the service (public test host names resolve). */
    private function connected(string $k = 'a', array $extra = []): int
    {
        config(['ra_business_email.allow_private_hosts' => true]);
        $id = app(\App\Services\RaBusinessEmail::class)->connect($this->s[$k]['owner'], array_merge($this->details($k), $extra));
        config(['ra_business_email.allow_private_hosts' => false]);
        return $id;
    }

    private function details(string $k = 'a'): array
    {
        return ['email' => "hello@$k.example", 'display_name' => 'Shop '.$k, 'username' => "hello@$k.example", 'password' => 'Sample-mail-pass-1',
            'imap_host' => 'mail.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl', 'smtp_host' => 'mail.example.test', 'smtp_port' => 465, 'smtp_encryption' => 'ssl'];
    }

    public function test_switched_off_hides_every_route_and_the_menu(): void
    {
        $id = $this->connected();
        config(['ra_business_email.enabled' => false]);
        $o = $this->s['a']['owner'];
        $this->actingAs($o)->get('/pos/email')->assertNotFound();
        $this->actingAs($o)->get("/pos/email/$id/inbox")->assertNotFound();
        $this->actingAs($o)->post("/pos/email/$id/send", [])->assertNotFound();
        $this->assertFalse(app(\App\Services\RaBusinessEmail::class)->hasAny($o));
    }

    public function test_owner_connects_after_a_login_check_and_the_password_is_encrypted(): void
    {
        $id = $this->connected();
        $row = DB::table('ra_business_mailboxes')->find($id);
        $this->assertSame('connected', $row->status);
        $this->assertSame('INBOX.Sent', $row->sent_folder);
        $this->assertStringNotContainsString('Sample-mail-pass-1', $row->secret);
        $this->assertSame('Sample-mail-pass-1', $this->fake->verified[0]['password']);
        $audit = DB::table('ra_audit_logs')->where('action', 'business_email.connected')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('Sample-mail-pass-1', $audit->details);
        $this->actingAs($this->s['a']['owner'])->get('/pos/email')->assertOk()->assertSee('hello@a.example');
    }

    public function test_connect_refuses_bad_servers_and_failed_logins(): void
    {
        $o = $this->s['a']['owner'];
        foreach ([['imap_host' => '127.0.0.1'], ['smtp_host' => 'localhost'], ['imap_port' => 110], ['smtp_port' => 25], ['smtp_encryption' => 'none'], ['email' => 'nope']] as $bad) {
            $this->actingAs($o)->post('/pos/email/connect', array_merge($this->details(), $bad))->assertSessionHasErrors();
            cache()->flush(); // the connect route allows 6 tries a minute
        }
        $this->assertSame([], $this->fake->verified, 'never contacts a refused server');
        // A name that does not resolve to a public address is refused before any connection.
        $this->actingAs($o)->post('/pos/email/connect', array_merge($this->details(), ['imap_host' => 'no-such-host.invalid']))->assertSessionHasErrors('imap_host');
        $this->assertSame([], $this->fake->verified);
        config(['ra_business_email.allow_private_hosts' => true]);
        $this->fake->failVerify = 'The incoming mail (IMAP) server refused the username or password.';
        $this->actingAs($o)->post('/pos/email/connect', $this->details())->assertSessionHasErrors(['password' => 'The incoming mail (IMAP) server refused the username or password.']);
        $this->assertSame(0, DB::table('ra_business_mailboxes')->count());
        // Staff cannot connect mailboxes.
        $this->fake->failVerify = null;
        $this->actingAs($this->s['a']['cashier'])->post('/pos/email/connect', $this->details())->assertForbidden();
        $this->assertSame(0, DB::table('ra_business_mailboxes')->count());
    }

    public function test_staff_see_only_mailboxes_shared_with_them_and_read_only_cannot_send(): void
    {
        $id = $this->connected();
        $cashier = $this->s['a']['cashier'];
        $this->actingAs($cashier)->get('/pos/email')->assertForbidden();
        $this->actingAs($cashier)->get("/pos/email/$id/inbox")->assertNotFound();
        $this->actingAs($this->s['a']['owner'])->post("/pos/email/$id/assign", ['user_id' => $cashier->id])->assertRedirect(); // read only (no can_send)
        $this->actingAs($cashier)->get("/pos/email/$id/inbox")->assertOk()->assertSee('Screen quote')->assertDontSee('Write email');
        $this->actingAs($cashier)->get("/pos/email/$id/compose")->assertForbidden();
        $this->actingAs($cashier)->post("/pos/email/$id/send", ['to' => 'x@example.test', 'subject' => 'Hi', 'body' => 'x', 'client_token' => str_repeat('a', 20)])->assertForbidden();
        $this->actingAs($cashier)->get("/pos/email/$id/settings")->assertForbidden();
        $this->actingAs($cashier)->post("/pos/email/$id/disconnect")->assertForbidden();
        $this->assertSame([], $this->fake->sent);
        $this->actingAs($this->s['a']['owner'])->post("/pos/email/$id/assign", ['user_id' => $cashier->id, 'can_send' => 1]);
        $this->actingAs($cashier)->post("/pos/email/$id/send", ['to' => 'x@example.test', 'subject' => 'Hi', 'body' => 'Sample body', 'client_token' => str_repeat('b', 20)])->assertRedirect();
        $this->assertCount(1, $this->fake->sent);
        // The technician (not assigned) still sees nothing.
        $this->actingAs($this->s['a']['tech'])->get("/pos/email/$id/inbox/7")->assertNotFound();
    }

    public function test_other_shops_cannot_reach_a_mailbox_or_be_assigned_to_it(): void
    {
        $id = $this->connected('a');
        $b = $this->s['b']['owner'];
        foreach (["/pos/email/$id/inbox", "/pos/email/$id/inbox/7", "/pos/email/$id/inbox/7/attachments/0", "/pos/email/$id/settings", "/pos/email/$id/compose"] as $url) {
            $this->actingAs($b)->get($url)->assertNotFound();
        }
        foreach (["/pos/email/$id/disconnect", "/pos/email/$id/marketing", "/pos/email/$id/reconnect"] as $url) $this->actingAs($b)->post($url, ['on' => 1])->assertNotFound();
        $this->actingAs($b)->post("/pos/email/$id/send", ['to' => 'x@example.test', 'subject' => 'Hi', 'body' => 'x', 'client_token' => str_repeat('c', 20)])->assertNotFound();
        $this->actingAs($this->s['a']['owner'])->post("/pos/email/$id/assign", ['user_id' => $this->s['b']['cashier']->id, 'can_send' => 1])->assertSessionHasErrors('user_id');
        $this->assertSame(0, DB::table('ra_business_mailbox_users')->count());
        $this->assertSame([], $this->fake->sent);
        $this->assertSame('connected', DB::table('ra_business_mailboxes')->find($id)->status);
    }

    public function test_support_access_and_super_admin_sessions_cannot_read_shop_mail(): void
    {
        $id = $this->connected();
        $support = User::create(['name' => 'Support', 'email' => 'support@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->s['a']['shop'], 'ra_role' => 'owner', 'ra_status' => 'active']);
        DB::table('users')->where('id', $support->id)->update(['ra_support_grant_id' => 99]);
        $this->actingAs($support->fresh())->get("/pos/email/$id/inbox")->assertForbidden();
        $sa = User::create(['name' => 'SA', 'email' => 'sa@example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->actingAs($sa)->get("/pos/email/$id/inbox")->assertForbidden();
    }

    public function test_send_is_idempotent_validates_recipients_and_saves_a_sent_copy(): void
    {
        $id = $this->connected();
        $o = $this->s['a']['owner'];
        $this->actingAs($o)->post("/pos/email/$id/send", ['to' => 'bad-address', 'subject' => 'Hi', 'body' => 'x', 'client_token' => str_repeat('d', 20)])->assertSessionHasErrors('to');
        $this->actingAs($o)->post("/pos/email/$id/send", ['to' => '', 'subject' => 'Hi', 'body' => 'x', 'client_token' => str_repeat('d', 20)])->assertSessionHasErrors('to');
        $form = ['to' => 'one@example.test, two@example.test', 'cc' => 'three@example.test', 'subject' => "Quote\r\nBcc: evil@example.test", 'body' => 'Sample body', 'client_token' => str_repeat('d', 20)];
        $this->actingAs($o)->post("/pos/email/$id/send", $form)->assertRedirect();
        $this->actingAs($o)->post("/pos/email/$id/send", $form)->assertRedirect();
        $this->assertCount(1, $this->fake->sent, 'second submit of the same form sends nothing');
        $e = $this->fake->sent[0]['email'];
        $this->assertSame('hello@a.example', $e->getFrom()[0]->getAddress());
        $this->assertSame('Quote Bcc: evil@example.test', $e->getSubject());
        $this->assertSame([], $e->getBcc());
        $this->assertCount(2, $e->getTo());
        $this->assertSame('INBOX.Sent', $this->fake->appended[0][0]);
        $log = DB::table('ra_business_email_sends')->first();
        $this->assertSame('sent', $log->status);
        $this->assertSame(3, (int) $log->recipient_count);
        $this->assertNotNull(DB::table('ra_audit_logs')->where('action', 'business_email.sent')->first());
    }

    public function test_a_failed_send_can_be_retried_with_the_same_form(): void
    {
        $id = $this->connected();
        $o = $this->s['a']['owner'];
        $form = ['to' => 'one@example.test', 'subject' => 'Hello', 'body' => 'Sample body', 'client_token' => str_repeat('e', 20)];
        $this->fake->failSend = 'The outgoing mail (SMTP) server did not answer in time.';
        $this->actingAs($o)->post("/pos/email/$id/send", $form)->assertSessionHasErrors('body');
        $this->assertSame('failed', DB::table('ra_business_email_sends')->value('status'));
        $this->fake->failSend = null;
        $this->actingAs($o)->post("/pos/email/$id/send", $form)->assertRedirect();
        $this->assertCount(1, $this->fake->sent);
        $this->assertSame(1, DB::table('ra_business_email_sends')->count());
        $this->assertSame('sent', DB::table('ra_business_email_sends')->value('status'));
    }

    public function test_reply_threads_and_forward_carries_chosen_attachments(): void
    {
        $id = $this->connected();
        $o = $this->s['a']['owner'];
        $this->actingAs($o)->get("/pos/email/$id/compose?mode=replyall&folder=inbox&uid=7")->assertOk()
            ->assertSee('value="customer@example.test"', false)->assertSee('other@example.test')->assertSee('Re: Screen quote')->assertSee('&gt; how much?', false);
        $this->actingAs($o)->post("/pos/email/$id/send", ['to' => 'customer@example.test', 'subject' => 'Re: Screen quote', 'body' => 'It is £89.', 'mode' => 'reply', 'folder' => 'inbox', 'uid' => 7, 'client_token' => str_repeat('f', 20)])->assertRedirect();
        $h = $this->fake->sent[0]['email']->getHeaders();
        $this->assertStringContainsString('orig-7@example.test', $h->get('In-Reply-To')->getBodyAsString());
        $this->assertStringContainsString('<older@example.test> <orig-7@example.test>', $h->get('References')->getBodyAsString());

        $this->actingAs($o)->post("/pos/email/$id/send", ['to' => 'tech@example.test', 'subject' => 'Fwd: Screen quote', 'body' => 'See below', 'mode' => 'forward', 'folder' => 'inbox', 'uid' => 7,
            'forward_attachments' => ['0'], 'attachments' => [UploadedFile::fake()->createWithContent('notes.txt', 'sample notes')], 'client_token' => str_repeat('g', 20)])->assertRedirect();
        $names = array_map(fn ($p) => $p->getFilename(), $this->fake->sent[1]['email']->getAttachments());
        $this->assertEqualsCanonicalizing(['notes.txt', 'photo.jpg'], $names);

        $this->actingAs($o)->post("/pos/email/$id/send", ['to' => 'tech@example.test', 'subject' => 'Tool', 'body' => 'x',
            'attachments' => [UploadedFile::fake()->createWithContent('setup.exe', 'MZ')], 'client_token' => str_repeat('h', 20)])->assertSessionHasErrors('attachments');
        $this->assertCount(2, $this->fake->sent);
    }

    public function test_messages_are_shown_as_plain_text_and_attachments_download_safely(): void
    {
        $id = $this->connected();
        $o = $this->s['a']['owner'];
        $this->actingAs($o)->get("/pos/email/$id/inbox/7")->assertOk()->assertSee('how much?')->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('alert(1)');
        $r = $this->actingAs($o)->get("/pos/email/$id/inbox/7/attachments/0")->assertOk();
        $this->assertSame('JPEGDATA', $r->getContent());
        $this->assertSame('application/octet-stream', $r->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment;', $r->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
        $this->actingAs($o)->get("/pos/email/$id/inbox/7/attachments/5")->assertNotFound();
        $this->actingAs($o)->get("/pos/email/$id/inbox/999")->assertNotFound();
        $this->actingAs($o)->get("/pos/email/$id/drafts")->assertNotFound();
    }

    public function test_disconnect_forgets_the_password_and_stops_reading(): void
    {
        $id = $this->connected();
        $o = $this->s['a']['owner'];
        $this->actingAs($o)->post("/pos/email/$id/marketing", ['on' => 1]);
        $this->actingAs($o)->post("/pos/email/$id/disconnect")->assertRedirect('/pos/email');
        $row = DB::table('ra_business_mailboxes')->find($id);
        $this->assertNull($row->secret);
        $this->assertFalse((bool) $row->marketing_sender);
        $this->actingAs($o)->get("/pos/email/$id/inbox/7")->assertSessionHasErrors('mailbox');
        $this->actingAs($o)->get("/pos/email/$id/inbox")->assertOk()->assertSee('disconnected');
        // Reconnecting needs the password again and a passing login check.
        config(['ra_business_email.allow_private_hosts' => true]);
        $this->actingAs($o)->post("/pos/email/$id/reconnect", [])->assertSessionHasErrors('password');
        $this->actingAs($o)->post("/pos/email/$id/reconnect", ['password' => 'New-sample-pass-2'])->assertRedirect();
        $this->assertSame('connected', DB::table('ra_business_mailboxes')->find($id)->status);
    }

    public function test_drafts_are_private_and_encrypted(): void
    {
        $id = $this->connected();
        $o = $this->s['a']['owner'];
        $cashier = $this->s['a']['cashier'];
        $this->actingAs($o)->post("/pos/email/$id/assign", ['user_id' => $cashier->id, 'can_send' => 1]);
        $this->actingAs($cashier)->post("/pos/email/$id/send", ['action' => 'draft', 'to' => 'x@example.test', 'subject' => 'Draft one', 'body' => 'Secret sample words', 'client_token' => str_repeat('i', 20)])->assertRedirect();
        $d = DB::table('ra_business_email_drafts')->first();
        $this->assertStringNotContainsString('Secret sample words', $d->body);
        $this->assertSame([], $this->fake->sent);
        $this->actingAs($cashier)->get("/pos/email/$id/compose?draft={$d->id}")->assertOk()->assertSee('Secret sample words');
        $this->actingAs($o)->get("/pos/email/$id/compose?draft={$d->id}")->assertNotFound();
        $this->actingAs($cashier)->post("/pos/email/$id/send", ['draft_id' => $d->id, 'to' => 'x@example.test', 'subject' => 'Draft one', 'body' => 'Final', 'client_token' => str_repeat('j', 20)])->assertRedirect();
        $this->assertSame(0, DB::table('ra_business_email_drafts')->count());
        // Removing access deletes their drafts.
        $this->actingAs($cashier)->post("/pos/email/$id/send", ['action' => 'draft', 'subject' => 'Another', 'client_token' => str_repeat('k', 20)]);
        $this->actingAs($o)->post("/pos/email/$id/unassign/{$cashier->id}");
        $this->assertSame(0, DB::table('ra_business_email_drafts')->count());
    }

    public function test_newsletter_sends_from_the_marketing_mailbox_when_one_is_chosen(): void
    {
        config(['ra_newsletter.enabled' => true, 'ra_newsletter.send_enabled' => true]);
        $id = $this->connected();
        $o = $this->s['a']['owner'];
        RateLimiter::clear('newsletter-ip:'.hash('sha256', '203.0.113.9'));
        RaNewsletter::subscribe($this->s['a']['shop'], 'fan@example.test', true, 'website_footer', '203.0.113.9');
        $this->actingAs($o)->post("/pos/email/$id/marketing", ['on' => 1])->assertRedirect();
        $this->actingAs($o)->get('/pos/marketing/newsletter/compose')->assertSee('hello@a.example');
        $this->actingAs($o)->post('/pos/marketing/newsletter/send', ['subject' => 'Winter offers', 'body' => 'Sample offer text for testing.', 'confirm' => 1])->assertRedirect();
        $this->assertCount(1, $this->fake->sent);
        $e = $this->fake->sent[0]['email'];
        $this->assertSame('hello@a.example', $e->getFrom()[0]->getAddress());
        $this->assertSame('fan@example.test', $e->getTo()[0]->getAddress());
        $this->assertTrue($e->getHeaders()->has('List-Unsubscribe'));
        $this->assertSame([], app('mailer')->getSymfonyTransport()->messages()->all() ?? [], 'POS sender not used');
        // Shop B's newsletter is unaffected by shop A's mailbox.
        $this->assertNull(\App\Services\RaBusinessEmail::marketingMailbox($this->s['b']['shop']));
    }

    public function test_search_filters_the_folder_and_sanitises_the_search_text(): void
    {
        $id = $this->connected();
        $o = $this->s['a']['owner'];
        $this->actingAs($o)->get("/pos/email/$id/inbox?q=quote")->assertOk()->assertSee('Screen quote');
        $this->actingAs($o)->get("/pos/email/$id/inbox?q=battery")->assertOk()->assertDontSee('Screen quote')->assertSee('No emails match your search');
        $this->actingAs($o)->get("/pos/email/$id/inbox?q=".urlencode("x\"\r\nA1 LOGOUT"))->assertOk();
        $this->assertSame('x A1 LOGOUT', end($this->fake->searches));
        $this->actingAs($this->s['b']['owner'])->get("/pos/email/$id/inbox?q=quote")->assertNotFound();
    }

    public function test_dns_readiness_is_read_only_and_owner_only(): void
    {
        $id = $this->connected();
        \App\Services\RaBusinessEmail::$dnsResolver = function (string $name, int $type) {
            return match ([$name, $type]) {
                ['a.example', DNS_MX] => [['target' => 'mx1.mail.example.test']],
                ['a.example', DNS_TXT] => [['txt' => 'v=spf1 include:mail.example.test ~all'], ['txt' => 'other']],
                ['_dmarc.a.example', DNS_TXT] => [['txt' => 'v=DMARC1; p=none']],
                default => [],
            };
        };
        try {
            $this->actingAs($this->s['a']['owner'])->get("/pos/email/$id/settings?check_dns=1")->assertOk()
                ->assertSee('mx1.mail.example.test')->assertSee('v=spf1 include:mail.example.test ~all')->assertSee('v=DMARC1; p=none')
                ->assertSee('Not found for the')->assertSee('never changes DNS');
            $this->actingAs($this->s['a']['cashier'])->get("/pos/email/$id/settings?check_dns=1")->assertForbidden();
            $this->actingAs($this->s['b']['owner'])->get("/pos/email/$id/settings?check_dns=1")->assertNotFound();
        } finally {
            \App\Services\RaBusinessEmail::$dnsResolver = null;
        }
    }
}
