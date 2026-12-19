<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\BusinessEmail\MailConnector;
use App\Services\RaBusinessEmail;
use App\Services\RaPosMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class PosMailboxFakeConnector implements MailConnector
{
    public function verify(array $cfg): void {}
    public function send(array $cfg, Email $email): array { return ['<fake@example.test>', $email->toString()]; }
    public function folders(array $cfg): array { return ['INBOX', 'INBOX.Sent']; }
    public function list(array $cfg, string $folder, int $page, int $perPage, string $search = ''): array { return ['total' => 0, 'items' => []]; }
    public function message(array $cfg, string $folder, int $uid, bool $markSeen = true): ?array { return null; }
    public function attachment(array $cfg, string $folder, int $uid, string $id): ?array { return null; }
    public function appendSent(array $cfg, string $folder, string $raw): void {}
}

class RaPosMailboxTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_business_email.enabled' => true, 'ra_business_email.management_enabled' => true, 'ra_business_email.provisioning_enabled' => false,
            'ra_business_email.allow_private_hosts' => true, 'mail.default' => 'array']);
        $this->app->instance(MailConnector::class, new PosMailboxFakeConnector());
        $shop = RaShop::create(['name' => 'Alpha Phones', 'slug' => 'alpha-shop', 'contact_email' => 'a@example.test', 'status' => 'approved']);
        $this->shop = (int) $shop->id;
        $this->owner = User::create(['name' => 'Alpha Owner', 'email' => 'a-owner@example.test', 'password' => 'test-password-123456',
            'ra_shop_id' => $this->shop, 'ra_role' => 'owner', 'ra_status' => 'active']);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->shop, 'domain' => 'www.alpha-phones.test', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function connect(string $email): int
    {
        return app(RaBusinessEmail::class)->connect($this->owner, ['email' => $email, 'display_name' => 'Alpha', 'username' => $email,
            'password' => 'Sample-mail-pass-1', 'imap_host' => 'mail.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'mail.example.test', 'smtp_port' => 465, 'smtp_encryption' => 'ssl']);
    }

    public function test_switch_off_keeps_the_mailbox_list_first(): void
    {
        $this->connect('hello@alpha-phones.test');
        $this->actingAs($this->owner)->get('/pos/email')->assertOk()->assertDontSee('Back to inbox');
    }

    public function test_inbox_first_opens_the_pos_mailbox_and_settings_sit_behind_a_link(): void
    {
        config(['ra_business_email.inbox_first' => true]);
        $this->connect('hello@alpha-phones.test');
        $pos = $this->connect('pos@alpha-phones.test');
        $this->actingAs($this->owner)->get('/pos/email')->assertRedirect("/pos/email/$pos/inbox");
        $this->actingAs($this->owner)->get('/pos/email/settings')->assertOk()->assertSee('Mailbox settings')->assertSee('pos@alpha-phones.test');
        $this->actingAs($this->owner)->get("/pos/email/$pos/inbox")->assertOk()->assertSee('Compose')->assertSee('Settings');
    }

    public function test_inbox_first_with_nothing_connected_shows_the_settings_page(): void
    {
        config(['ra_business_email.inbox_first' => true]);
        $this->actingAs($this->owner)->get('/pos/email')->assertOk()->assertSee('pos@alpha-phones.test');
    }

    public function test_default_pos_address_is_asked_for_but_blocked_while_creation_is_off(): void
    {
        $this->assertNull(RaPosMailbox::requestDefault($this->shop), 'switch off: nothing asked');
        $this->assertSame(0, DB::table('ra_email_provision_requests')->count());

        config(['ra_business_email.default_pos_mailbox' => true]);
        $this->assertSame('pos@alpha-phones.test', RaPosMailbox::address($this->shop));
        $r1 = RaPosMailbox::requestDefault($this->shop);
        $r2 = RaPosMailbox::requestDefault($this->shop);
        $this->assertSame(['pos@alpha-phones.test', 'blocked'], [$r1->address, $r1->status]);
        $this->assertSame($r1->id, $r2->id);
        $this->assertSame(1, DB::table('ra_email_provision_requests')->count());
        $this->assertSame(0, DB::table('ra_business_mailboxes')->where('email', 'pos@alpha-phones.test')->count());

        $this->artisan('ra:email:default-mailbox', ['--shop' => $this->shop])->assertExitCode(0);
    }

    public function test_all_shops_apply_with_hosting_check_leaves_shops_it_cannot_create_alone(): void
    {
        config(['ra_business_email.default_pos_mailbox' => true, 'ra_hosting_setup.whm.token' => '']);
        $this->artisan('ra:email:default-mailbox', ['--hosting' => true])->expectsOutputToContain('would ask for pos@alpha-phones.test. [hosting not checked')->assertExitCode(0);
        $this->artisan('ra:email:default-mailbox', ['--hosting' => true, '--apply' => true])->expectsOutputToContain('pos@alpha-phones.test left alone')->assertExitCode(0);
        $this->assertSame(0, DB::table('ra_email_provision_requests')->count());
    }

    public function test_signup_never_fails_when_the_default_address_cannot_be_asked_for(): void
    {
        config(['ra_business_email.default_pos_mailbox' => true]);
        DB::table('ra_storefront_domains')->delete();
        RaPosMailbox::afterSignup($this->shop);
        $this->assertSame(0, DB::table('ra_email_provision_requests')->count());
    }
}
