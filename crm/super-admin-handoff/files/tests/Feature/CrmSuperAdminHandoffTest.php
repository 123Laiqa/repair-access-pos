<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CrmSuperAdminHandoff as H;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class CrmSuperAdminHandoffTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $admin;
    private User $otherOwner;
    private string $origin = 'https://crm.example.test';
    private string $pos = 'https://operator.example.test';
    private string $secret = '1234567890abcdef1234567890abcdef1234567890abcdef1234567890abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        $make = fn ($email, $role) => tap(User::create(['name' => 'Synthetic', 'email' => $email, 'password' => 'Synthetic-only', 'status' => 'active']), function ($u) use ($role) {
            DB::table('role_assignments')->insert(['user_id' => $u->id, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->owner = $make('owner@example.test', 'owner');
        $this->admin = $make('admin@example.test', 'admin');
        $this->otherOwner = $make('other@example.test', 'owner');
        config(['ra_crm_super_admin.enabled' => true, 'ra_crm_super_admin.crm_origin' => $this->origin,
            'ra_crm_super_admin.operator_origin' => $this->pos, 'ra_crm_super_admin.crm_owner_id' => $this->owner->id,
            'ra_crm_super_admin.pos_owner_id' => 222, 'ra_crm_super_admin.crm_owner_email_sha256' => hash('sha256', $this->owner->email), 'ra_crm_super_admin.secret' => $this->secret]);
        Http::preventStrayRequests();
    }

    public function test_only_exact_active_owner_gets_menu_and_signed_grant(): void
    {
        $token = str_repeat('b', 64);
        Http::fake([$this->pos.H::ISSUE_PATH => Http::response(['code' => $token, 'expires_at' => now()->timestamp + 180], 201)]);
        $this->get($this->origin.'/crm-super-admin')->assertRedirect();
        foreach ([$this->admin, $this->otherOwner] as $u) {
            $this->actingAs($u)->get($this->origin.'/crm-super-admin')->assertForbidden();
            $this->get($this->origin.'/')->assertOk()->assertDontSee('Super Admin');
            $this->post($this->origin.'/crm-super-admin', ['destination' => 'dashboard'])->assertForbidden();
        }
        Http::assertNothingSent();
        $this->actingAs($this->owner)->get($this->origin.'/')->assertOk()->assertSee('Super Admin');
        $this->get($this->origin.'/crm-super-admin')->assertOk()->assertSee('Master catalogue');
        $this->post($this->origin.'/crm-super-admin', ['destination' => 'catalogue'])->assertOk()
            ->assertSee($token)->assertSee($this->pos.H::ENTER_PATH)->assertHeader('Cache-Control', 'no-store, private');
        Http::assertSentCount(1);
        Http::assertSent(function ($r) {
            $body = $r->body(); $p = json_decode($body, true);
            return $r->url() === $this->pos.H::ISSUE_PATH && $r->method() === 'POST'
                && hash_equals(hash_hmac('sha256', H::PURPOSE."\nPOST\n".H::ISSUE_PATH."\n".hash('sha256', $body), $this->secret), $r->header('X-RA-Owner-Handoff-Signature')[0])
                && $p['purpose'] === H::PURPOSE && $p['audience'] === $this->pos && $p['issuer'] === $this->origin
                && $p['crm_owner_id'] === (string) $this->owner->id && $p['pos_owner_id'] === '222'
                && $p['role'] === 'owner' && $p['tenant'] === null && $p['destination'] === 'catalogue'
                && preg_match('/^[a-f0-9]{64}$/D', $p['nonce']);
        });
    }

    public function test_no_grant_for_wrong_role_status_disabled_wrong_origin_and_arbitrary_targets(): void
    {
        Http::fake();
        $this->actingAs($this->owner);
        $this->post($this->origin.'/crm-super-admin', ['destination' => '/admin'])->assertUnprocessable();
        $this->post($this->origin.'/crm-super-admin', ['destination' => 'https://arbitrary.example.test'])->assertUnprocessable();
        $this->post('https://other.example.test/crm-super-admin', ['destination' => 'dashboard'])->assertForbidden();
        config(['ra_crm_super_admin.enabled' => false]);
        $this->get($this->origin.'/crm-super-admin')->assertForbidden();
        config(['ra_crm_super_admin.enabled' => true, 'ra_crm_super_admin.operator_origin' => 'http://operator.example.test']);
        $this->post($this->origin.'/crm-super-admin', ['destination' => 'dashboard'])->assertForbidden();
        config(['ra_crm_super_admin.operator_origin' => $this->pos]);
        $this->owner->update(['email' => 'changed@example.test']);
        $this->post($this->origin.'/crm-super-admin', ['destination' => 'dashboard'])->assertForbidden();
        $this->owner->update(['email' => 'owner@example.test', 'status' => 'suspended']);
        $this->post($this->origin.'/crm-super-admin', ['destination' => 'dashboard'])->assertForbidden();
        $this->owner->update(['status' => 'active']);
        DB::table('role_assignments')->where('user_id', $this->owner->id)->update(['role' => 'admin']);
        $this->post($this->origin.'/crm-super-admin', ['destination' => 'dashboard'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_tenant_linked_identity_does_not_issue_even_with_owner_role(): void
    {
        // Synthetic extension of the stand-in: tenant account must fail closed even if mislabelled as an owner.
        \Illuminate\Support\Facades\Schema::table('users', fn ($t) => $t->unsignedBigInteger('tenant_id')->nullable());
        DB::table('users')->where('id', $this->owner->id)->update(['tenant_id' => 31]);
        $this->actingAs($this->owner);
        Http::fake();
        $this->post($this->origin.'/crm-super-admin', ['destination' => 'dashboard'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_remote_redirect_or_malformed_response_never_shows_code(): void
    {
        $this->actingAs($this->owner);
        Http::fake([$this->pos.H::ISSUE_PATH => Http::response([], 302, ['Location' => 'https://arbitrary.example.test'])]);
        $this->post($this->origin.'/crm-super-admin', ['destination' => 'dashboard'])->assertStatus(503);
        Http::assertSentCount(1);
        Http::fake([$this->pos.H::ISSUE_PATH => Http::response(['code' => 'arbitrary', 'expires_at' => now()->timestamp + 180], 201)]);
        $this->post($this->origin.'/crm-super-admin', ['destination' => 'dashboard'])->assertStatus(503);
    }
}
