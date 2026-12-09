<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaPrivacyLock;
use App\Services\RaTotp;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner-only Privacy Lock and the Soft Access restore (Q-LCK-1, Q-LCK-2). Synthetic data only. */
class RaPrivacyLockTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaShop $other; private User $owner; private User $manager; private User $otherOwner;
    private User $staffA; private User $staffB; private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        RaPrivacyLock::flush();
        config(['mail.default' => 'array']);
        $this->travelTo('2027-03-01 10:00:00');
        $this->shop = RaShop::create(['name' => 'Lock Shop', 'slug' => 'lock-shop', 'contact_email' => 'lock@example.test', 'phone' => '01000 000000', 'status' => 'approved']);
        $this->other = RaShop::create(['name' => 'Other Shop', 'slug' => 'lock-other', 'contact_email' => 'other@example.test', 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        RaBranch::create(['ra_shop_id' => $this->other->id, 'name' => 'Market', 'is_active' => true]);
        $mk = fn ($e, $shop, $role) => User::create(['name' => $e, 'email' => "$e@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        $this->owner = $mk('lock-owner', $this->shop->id, 'owner');
        $this->manager = $mk('lock-manager', $this->shop->id, 'manager');
        $this->otherOwner = $mk('other-owner', $this->other->id, 'owner');
        $this->staffA = $mk('sa-staff-a', null, 'super_admin');
        $this->staffB = $mk('sa-staff-b', null, 'super_admin');
        $this->secret = RaTotp::newSecret();
        $this->owner->forceFill(['mfa_secret' => $this->secret, 'mfa_enabled_at' => now(), 'mfa_last_step' => 0])->save();
    }

    /** @return array<int, array{to: string, subject: string, body: string}> */
    private function sent(): array
    {
        return array_values(array_map(fn ($m) => ['to' => $m->getEnvelope()->getRecipients()[0]->getAddress(), 'subject' => $m->getOriginalMessage()->getSubject(),
            'body' => $m->getOriginalMessage()->getTextBody()], iterator_to_array(app('mailer')->getSymfonyTransport()->messages())));
    }

    private function code(int $offsetSteps = 0): string
    {
        return RaTotp::code($this->secret, intdiv(now()->getTimestamp(), 30) + $offsetSteps);
    }

    private function dbSession(int $user, string $id): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user, 'ip_address' => null, 'user_agent' => 'test', 'payload' => '', 'last_activity' => now()->getTimestamp()]);
    }

    private function grant(int $shop, string $status = 'approved'): int
    {
        return DB::table('ra_support_access_grants')->insertGetId(['ra_shop_id' => $shop, 'crm_installation' => 'test', 'crm_case_ref' => 'CASE-' . uniqid(), 'request_key' => uniqid('k', true),
            'staff_crm_id' => 1, 'staff_name' => 'Support', 'staff_email' => 'support@example.test', 'branch_ids' => '[]', 'reason' => 'Synthetic', 'status' => $status,
            'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function lock(bool $websiteOffline = false)
    {
        return $this->actingAs($this->owner)->post(route('ra.privacy_lock.lock'), ['confirm_name' => 'lock shop', 'password' => 'test-password-123456',
            'code' => $this->code(), 'understood' => '1'] + ($websiteOffline ? ['website_offline' => '1'] : []));
    }

    private function apiKey(int $shop): string
    {
        $token = 'ra122_' . rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
        DB::table('ra_api_clients')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => null, 'name' => 'Lock test', 'token_hash' => hash('sha256', $token), 'scope' => 'branches:read', 'created_at' => now(), 'updated_at' => now()]);

        return $token;
    }

    public function test_only_the_owner_sees_the_lock_page_with_its_impact(): void
    {
        $this->dbSession($this->manager->id, 'sess-m');
        $this->grant($this->shop->id);
        $this->actingAs($this->owner)->get(route('ra.privacy_lock'))->assertOk()
            ->assertSee('Lock POS now')->assertSee('signed-in session will be ended')->assertSee('Your public website stays online');
        $this->actingAs($this->manager)->get(route('ra.privacy_lock'))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('ra.privacy_lock'))->assertForbidden();
        $this->actingAs($this->manager)->get(route('ra.admin.privacy_locks'))->assertForbidden();
    }

    public function test_wrong_password_code_or_name_does_not_lock(): void
    {
        $base = ['confirm_name' => 'Lock Shop', 'password' => 'test-password-123456', 'code' => $this->code(), 'understood' => '1'];
        $this->actingAs($this->owner)->post(route('ra.privacy_lock.lock'), ['password' => 'wrong-password'] + $base)->assertSessionHasErrors('password');
        $this->actingAs($this->owner)->post(route('ra.privacy_lock.lock'), ['code' => '000000'] + $base)->assertSessionHasErrors('password');
        $this->actingAs($this->owner)->post(route('ra.privacy_lock.lock'), ['confirm_name' => 'Other Shop'] + $base)->assertSessionHasErrors('confirm_name');
        $this->actingAs($this->owner)->post(route('ra.privacy_lock.lock'), array_diff_key($base, ['understood' => 1]))->assertSessionHasErrors('understood');
        $this->assertSame(0, DB::table('ra_shop_locks')->count());
        $this->assertSame(2, DB::table('ra_audit_logs')->where('action', 'privacy_lock.reauth_failed')->count());
    }

    public function test_lock_ends_sessions_and_support_and_blocks_the_whole_shop_only(): void
    {
        $this->dbSession($this->manager->id, 'sess-m');
        $this->dbSession($this->otherOwner->id, 'sess-o');
        $mine = $this->grant($this->shop->id);
        $theirs = $this->grant($this->other->id);

        $this->lock()->assertOk()->assertSee('POS unavailable');

        $lock = DB::table('ra_shop_locks')->first();
        $this->assertSame((int) $this->shop->id, (int) $lock->active_shop_id);
        $this->assertSame(1, (int) $lock->sessions_ended);
        $this->assertSame(1, (int) $lock->grants_revoked);
        $this->assertFalse(DB::table('sessions')->where('id', 'sess-m')->exists());
        $this->assertTrue(DB::table('sessions')->where('id', 'sess-o')->exists());
        $this->assertSame('revoked', DB::table('ra_support_access_grants')->where('id', $mine)->value('status'));
        $this->assertSame('approved', DB::table('ra_support_access_grants')->where('id', $theirs)->value('status'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'privacy_lock.locked')->where('ra_shop_id', $this->shop->id)->exists());
        $this->assertGuest();

        // Anyone in the shop is signed out with a neutral page; nothing about the shop is shown.
        $this->actingAs($this->manager)->get('/pos/inventory')->assertStatus(423)->assertSee('POS unavailable')->assertDontSee('Lock Shop');
        $this->assertGuest();
        $this->actingAs($this->owner)->getJson('/pos/inventory')->assertStatus(423)->assertExactJson(['message' => 'POS unavailable.']);
        // Another shop and Soft Access staff are unaffected.
        $this->actingAs($this->otherOwner)->get(route('ra.desktop.index'))->assertOk();
        $this->actingAs($this->staffA)->get(route('ra.admin.privacy_locks'))->assertOk()->assertSee('Lock Shop');
        // Data is untouched.
        $this->assertSame(2, DB::table('users')->where('ra_shop_id', $this->shop->id)->where('ra_status', 'active')->count());
        $mail = $this->sent();
        $this->assertEqualsCanonicalizing(['lock-owner@example.test', 'lock@example.test'], array_column($mail, 'to'));
        $this->assertNotContains('lock-manager@example.test', array_column($mail, 'to'));
        $this->assertStringContainsString('Nothing has been deleted', $mail[0]['body']);
    }

    public function test_lock_is_single_and_a_reused_code_is_refused(): void
    {
        $code = $this->code();
        $this->actingAs($this->owner)->post(route('ra.privacy_lock.lock'), ['confirm_name' => 'Lock Shop', 'password' => 'test-password-123456', 'code' => $code, 'understood' => '1'])->assertOk();
        RaPrivacyLock::flush();
        // The same authenticator code cannot be replayed.
        $this->assertSame(1, DB::table('ra_shop_locks')->count());
        try {
            app(RaPrivacyLock::class)->lock($this->owner->fresh(), 'test-password-123456', $code, false, null);
            $this->fail('Replayed code accepted');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('password', $e->errors());
        }
        $this->assertSame(1, DB::table('ra_shop_locks')->count());
    }

    public function test_website_stays_online_by_default_and_goes_offline_only_when_chosen(): void
    {
        $token = $this->apiKey($this->shop->id);
        $this->lock()->assertOk();
        $this->withHeaders(['Authorization' => 'Bearer ' . $token])->getJson('/api/v1/branches')->assertOk();
        StorefrontTenant::use($this->shop->id);
        $this->assertSame((int) $this->shop->id, StorefrontTenant::shop());
        StorefrontTenant::reset();

        // Restore, then lock again with the website box ticked.
        DB::table('ra_shop_locks')->update(['status' => 'restored', 'active_shop_id' => null, 'restored_at' => now()]);
        RaPrivacyLock::flush();
        $this->travel(1)->minutes();
        $this->lock(true)->assertOk();
        $this->withHeaders(['Authorization' => 'Bearer ' . $token])->getJson('/api/v1/branches')->assertStatus(503)->assertExactJson(['message' => 'Service unavailable.']);
        try {
            StorefrontTenant::use($this->shop->id);
            $this->fail('Locked website served');
        } catch (HttpResponseException $e) {
            $this->assertSame(503, $e->getResponse()->getStatusCode());
        } finally {
            StorefrontTenant::reset();
        }
        // Another shop's website is unaffected.
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->apiKey($this->other->id)])->getJson('/api/v1/branches')->assertOk();
    }

    public function test_restore_needs_callback_verification_and_a_second_staff_member(): void
    {
        $this->lock()->assertOk();
        $id = (int) DB::table('ra_shop_locks')->value('id');

        $this->actingAs($this->staffA)->get(route('ra.admin.privacy_locks.show', $id))->assertOk()->assertSee('01000 000000');
        // Restore before verification is refused.
        $this->actingAs($this->staffA)->post(route('ra.admin.privacy_locks.restore', $id), ['confirm' => '1'])->assertSessionHasErrors('restore');
        // Callback must be confirmed.
        $this->actingAs($this->staffA)->post(route('ra.admin.privacy_locks.verify', $id), ['callback_note' => 'Called', 'method' => 'mfa', 'code' => $this->code(1)])->assertSessionHasErrors('callback_confirmed');
        // A wrong code is refused and audited.
        $this->actingAs($this->staffA)->post(route('ra.admin.privacy_locks.verify', $id), ['callback_confirmed' => '1', 'callback_note' => 'Called', 'method' => 'mfa', 'code' => '123456'])->assertSessionHasErrors('code');
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'privacy_lock.verification_failed')->exists());
        // The owner's authenticator code read over the callback verifies.
        $this->actingAs($this->staffA)->post(route('ra.admin.privacy_locks.verify', $id), ['callback_confirmed' => '1', 'callback_note' => 'Called 10:05, spoke to owner', 'method' => 'mfa', 'code' => $this->code(1)])->assertSessionHasNoErrors();
        $this->assertSame('verified', DB::table('ra_shop_locks')->value('status'));
        // The same person cannot approve their own verification.
        $this->actingAs($this->staffA)->post(route('ra.admin.privacy_locks.restore', $id), ['confirm' => '1'])->assertSessionHasErrors('restore');
        $this->assertNotNull(DB::table('ra_shop_locks')->value('active_shop_id'));
        // Shop members cannot restore.
        RaPrivacyLock::flush();
        $this->actingAs($this->otherOwner)->post(route('ra.admin.privacy_locks.restore', $id), ['confirm' => '1'])->assertForbidden();
        // A second staff member restores.
        $this->actingAs($this->staffB)->post(route('ra.admin.privacy_locks.restore', $id), ['confirm' => '1'])->assertRedirect(route('ra.admin.privacy_locks'));
        $row = DB::table('ra_shop_locks')->first();
        $this->assertNull($row->active_shop_id);
        $this->assertSame('restored', $row->status);
        $this->assertSame($this->staffB->id, (int) $row->restored_by);
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'privacy_lock.restored')->exists());
        RaPrivacyLock::flush();
        $this->actingAs($this->manager)->get(route('ra.desktop.index'))->assertOk();
    }

    public function test_emailed_code_expires_and_limits_attempts(): void
    {
        $this->lock()->assertOk();
        $id = (int) DB::table('ra_shop_locks')->value('id');
        $verify = fn ($code) => $this->actingAs($this->staffA)->post(route('ra.admin.privacy_locks.verify', $id), ['callback_confirmed' => '1', 'callback_note' => 'Called', 'method' => 'email_code', 'code' => $code]);

        $verify('111111')->assertSessionHasErrors('code'); // none sent yet
        $this->actingAs($this->staffA)->post(route('ra.admin.privacy_locks.email_code', $id))->assertSessionHasNoErrors();
        $codeMail = collect($this->sent())->firstWhere('subject', 'Your Repair Access restore code');
        $this->assertSame('lock-owner@example.test', $codeMail['to']); // owner accounts only, not the shop contact address
        $this->assertSame(1, preg_match('/code is (\d{6})/', $codeMail['body'], $m));
        $code = $m[1];
        $this->assertStringNotContainsString($code, (string) DB::table('ra_shop_locks')->value('email_code_hash'));

        $wrong = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) $verify($wrong)->assertSessionHasErrors('code');
        $this->assertSame(5, (int) DB::table('ra_shop_locks')->value('email_code_attempts'));
        $verify($code)->assertSessionHasErrors('code'); // locked out until a new code is sent
        $this->assertSame('locked', DB::table('ra_shop_locks')->value('status'));

        DB::table('ra_shop_locks')->where('id', $id)->update(['email_code_attempts' => 0, 'email_code_expires_at' => now()->subMinute()]);
        $verify($code)->assertSessionHasErrors('code'); // expired

        DB::table('ra_shop_locks')->where('id', $id)->update(['email_code_expires_at' => now()->addMinutes(15)]);
        $verify($code)->assertSessionHasNoErrors();
        $row = DB::table('ra_shop_locks')->first();
        $this->assertSame('verified', $row->status);
        $this->assertSame('email_code', $row->verification_method);
        $this->assertNull($row->email_code_hash);
    }
}
