<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\Hosting\RaHostingDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

/** Work mailboxes for our own team, asked for by the CRM server (owner, 30 Dec 2026). The hosting is faked. */
class RaStaffMailboxTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'sample-crm-secret';
    private array $boxes = ['support@repairagent.uk' => 'kept', 'dana@repairagent.uk' => 'old'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.crm.installation' => 'sample-pos', 'services.crm.secret' => self::SECRET, 'ra_staff_mail.enabled' => true]);
        $m = Mockery::mock(RaHostingDriver::class); $boxes = &$this->boxes;
        $m->shouldReceive('findDomain')->with('repairagent.uk')->andReturn([['user' => 'sample', 'suspended' => false, 'main_domain' => 'repairagent.uk']]);
        $m->shouldReceive('mailboxes')->andReturnUsing(function () use (&$boxes) { return array_keys($boxes); });
        $m->shouldReceive('addMailbox')->andReturnUsing(function ($u, $l, $d, $p) use (&$boxes) { if (str_contains($p, 'refuse')) throw new \RuntimeException('weak '.$p); $boxes["$l@$d"] = $p; });
        $m->shouldReceive('setMailboxPassword')->andReturnUsing(function ($u, $l, $d, $p) use (&$boxes) { $boxes["$l@$d"] = $p; });
        $this->app->instance(RaHostingDriver::class, $m);
    }

    private function crm(string $path, array $body, string $secret = self::SECRET)
    {
        $path = '/api/v1/staff-mailboxes'.$path; $json = json_encode($body + ['by' => 'Taylor']); $ts = (string) time();
        return $this->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_RA_INSTALLATION' => 'sample-pos', 'HTTP_X_RA_TIMESTAMP' => $ts,
            'HTTP_X_RA_SIGNATURE' => hash_hmac('sha256', "$ts\nPOST\n$path\n".hash('sha256', $json), $secret)], $json);
    }

    public function test_only_the_crm_can_ask_and_only_when_switched_on(): void
    {
        $this->assertFalse((require base_path('config/ra_staff_mail.php'))['enabled']);
        $new = ['name' => 'dania', 'password' => 'Sample-pass-12345'];
        $this->postJson('/api/v1/staff-mailboxes', $new)->assertUnauthorized();
        $this->crm('', $new, 'wrong')->assertUnauthorized();
        $shop = RaShop::create(['name' => 'Sample', 'slug' => 'mail', 'contact_email' => 'a@example.test', 'status' => 'approved'])->id;
        $this->actingAs(User::create(['name' => 'O', 'email' => 'o@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => 'owner', 'ra_status' => 'active']))->postJson('/api/v1/staff-mailboxes', $new)->assertUnauthorized();
        config(['ra_staff_mail.enabled' => false]);
        $this->crm('', $new)->assertNotFound(); $this->crm('/password', $new)->assertNotFound();
        $this->assertCount(2, $this->boxes);
    }

    /** Laravel leaves its web form guard off in tests, so it is switched on here: the CRM's call has no form token, only its signature. */
    public function test_the_signed_call_gets_past_the_web_form_guard_and_nothing_else_does(): void
    {
        $guard = new class($this->app, $this->app['encrypter']) extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken { protected function runningUnitTests() { return false; } };
        $this->app->instance(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, $guard);
        $this->crm('', ['name' => 'dania', 'password' => 'Sample-pass-12345'])->assertOk();
        $this->crm('/password', ['name' => 'nobody', 'password' => 'Newer-pass-12345'])->assertNotFound();
        $this->crm('', ['name' => 'zoe', 'password' => 'Sample-pass-12345'], 'wrong')->assertUnauthorized();
        $this->post('/login', ['email' => 'a@example.test', 'password' => 'x'])->assertStatus(419);
    }

    public function test_a_new_mailbox_is_made_once_and_its_password_is_never_kept_or_sent_back(): void
    {
        $r = $this->crm('', ['name' => 'dania', 'password' => 'Sample-pass-12345'])->assertOk()->assertExactJson(['address' => 'dania@repairagent.uk']);
        $this->assertSame('Sample-pass-12345', $this->boxes['dania@repairagent.uk']);
        $this->crm('', ['name' => 'dana', 'password' => 'Sample-pass-12345'])->assertStatus(409); $this->assertSame('old', $this->boxes['dana@repairagent.uk']);
        $log = DB::table('ra_audit_logs')->where('action', 'staff_mailbox.created')->pluck('details')->all();
        $this->assertSame([['address' => 'dania@repairagent.uk', 'by' => 'Taylor']], array_map(fn ($d) => json_decode($d, true), $log));
        $this->crm('', ['name' => 'zed', 'password' => 'refuse-this-one-1'])->assertStatus(422)->assertDontSee('refuse-this'); $this->assertArrayNotHasKey('zed@repairagent.uk', $this->boxes);
    }

    public function test_a_password_is_changed_only_for_a_staff_mailbox_that_exists(): void
    {
        $this->crm('/password', ['name' => 'dana', 'password' => 'Newer-pass-12345'])->assertOk(); $this->assertSame('Newer-pass-12345', $this->boxes['dana@repairagent.uk']);
        $this->crm('/password', ['name' => 'nobody', 'password' => 'Newer-pass-12345'])->assertNotFound();
        foreach (['support', 'postmaster'] as $n) foreach (['', '/password'] as $p) $this->crm($p, ['name' => $n, 'password' => 'Newer-pass-12345'])->assertStatus(422);
        $this->assertSame('kept', $this->boxes['support@repairagent.uk']);
        foreach (['Dana', 'a@b', '../x', 'a b', '', 'x..y'] as $n) $this->crm('', ['name' => $n, 'password' => 'Newer-pass-12345'])->assertStatus(422);
        $this->crm('/password', ['name' => 'dana', 'password' => 'short'])->assertStatus(422);
    }
}
