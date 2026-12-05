<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaCrmPortal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BusinessServicesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $shop = RaShop::create(['name' => 'Shop A', 'slug' => 'shop-a', 'contact_email' => 'a@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Owner A', 'email' => 'oa@example.test', 'password' => 'example-secure-password-1234', 'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->cashier = User::create(['name' => 'Cash A', 'email' => 'ca@example.test', 'password' => 'example-secure-password-1234', 'ra_shop_id' => $shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
    }

    private function configure(): void
    {
        config(['services.crm' => ['url' => 'https://crm.test', 'installation' => 'pos-a', 'secret' => 'sekret-123', 'timeout' => 2]]);
    }

    private function me(): array
    {
        return ['data' => ['client' => ['id' => 'uuid', 'name' => '5G Connect'], 'user' => ['name' => 'Owner A', 'all_branches' => true], 'branches' => [['id' => 1, 'name' => 'Smethwick'], ['id' => 2, 'name' => 'Halifax']]]];
    }

    public function test_hidden_when_not_configured(): void
    {
        config(['services.crm' => ['url' => null, 'installation' => null, 'secret' => null]]);
        $this->actingAs($this->owner)->get('/pos/business-services')->assertNotFound();
    }

    public function test_cashier_cannot_open_it(): void
    {
        $this->configure();
        $this->actingAs($this->cashier)->get('/pos/business-services')->assertForbidden();
    }

    public function test_token_is_signed_and_scoped(): void
    {
        $this->configure();
        [$body, $sig] = explode('.', app(RaCrmPortal::class)->token($this->owner));
        $this->assertSame(rtrim(strtr(base64_encode(hash_hmac('sha256', $body, 'sekret-123', true)), '+/', '-_'), '='), $sig);
        $p = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        $this->assertSame('pos-a', $p['iss']);
        $this->assertSame($this->owner->ra_shop_id, $p['shop_id']);
        $this->assertTrue($p['all_branches']);
        $this->assertLessThanOrEqual(300, $p['exp'] - $p['iat']);
    }

    public function test_page_lists_services_and_requests(): void
    {
        $this->configure();
        Http::fake([
            'crm.test/api/v1/portal/me' => Http::response($this->me()),
            'crm.test/api/v1/portal/services*' => Http::response(['data' => [['id' => 1, 'type' => 'website', 'name' => 'Shop website', 'status' => 'active', 'domain' => 'shop1.example', 'branch' => null, 'starts_on' => null, 'renews_on' => '2027-01-01']]]),
            'crm.test/api/v1/portal/tickets*' => Http::response(['data' => [['id' => 'T-000007', 'subject' => 'Banner change', 'category' => 'storefront_change', 'priority' => 'normal', 'status' => 'in progress', 'branch' => null, 'created_at' => now()->toIso8601String(), 'updated_at' => now()->toIso8601String()]]]),
        ]);
        $this->actingAs($this->owner)->get('/pos/business-services')->assertOk()
            ->assertSee('Shop website')->assertSee('T-000007')->assertSee('in progress')->assertSee('5G Connect');
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->header('Authorization')[0] ?? '', 'Bearer '));
    }

    public function test_crm_outage_does_not_break_the_page_and_uses_last_copy(): void
    {
        $this->configure();
        Http::fake([
            'crm.test/api/v1/portal/me' => Http::sequence()->push($this->me())->pushStatus(503),
            'crm.test/api/v1/portal/services*' => Http::sequence()->push(['data' => []])->pushStatus(503),
            'crm.test/api/v1/portal/tickets*' => Http::sequence()->push(['data' => []])->pushStatus(503),
        ]);
        $this->actingAs($this->owner)->get('/pos/business-services')->assertOk();
        $this->actingAs($this->owner)->get('/pos/business-services')->assertOk()->assertSee('last copy we have');
    }

    public function test_crm_unreachable_with_no_copy_shows_message(): void
    {
        $this->configure();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('down'));
        $this->actingAs($this->owner)->get('/pos/business-services')->assertOk()->assertSee('be reached right now')->assertSee('not affected');
    }

    public function test_submit_success_and_honest_failure(): void
    {
        $this->configure();
        $key = (string) \Illuminate\Support\Str::uuid();
        Http::fake(['crm.test/api/v1/portal/tickets' => Http::sequence()->pushStatus(503)->push(['data' => ['id' => 'T-000009']], 201)]);
        $form = ['subject' => 'Banner', 'description' => 'Change it', 'category' => 'storefront_change', 'idempotency_key' => $key];
        $this->actingAs($this->owner)->from('/pos/business-services')->post('/pos/business-services/requests', $form)
            ->assertRedirect('/pos/business-services')->assertSessionHasErrors('crm')->assertSessionHasInput('idempotency_key', $key);
        $this->actingAs($this->owner)->post('/pos/business-services/requests', $form)->assertRedirect(route('ra.business.show', 'T-000009'));
        Http::assertSent(fn (HttpRequest $r) => ($r->header('Idempotency-Key')[0] ?? null) === $key);
    }

    public function test_disabled_portal_message(): void
    {
        $this->configure();
        Http::fake(['crm.test/*' => Http::response(['error' => ['code' => 'portal_disabled']], 403)]);
        $this->actingAs($this->owner)->get('/pos/business-services')->assertOk()->assertSee('turned off for this shop');
    }

    public function test_approval_page_and_exact_version_decision(): void
    {
        $this->configure();
        $asset = ['data' => ['id' => 5, 'title' => 'Black Friday banner', 'type' => 'banner', 'channel' => 'instagram', 'status' => 'waiting for your approval', 'awaiting_decision_on_version' => 2,
            'versions' => [['number' => 2, 'text' => 'NEW caption', 'file_url' => null, 'decisions' => []], ['number' => 1, 'text' => 'old', 'decisions' => [['by' => 'Owner A (shop)', 'decision' => 'changes_requested', 'comment' => 'bigger']]]], 'publications' => []]];
        Http::fake([
            'crm.test/api/v1/portal/assets/5' => Http::response($asset),
            'crm.test/api/v1/portal/assets/5/versions/2/decisions' => Http::sequence()->push(['error' => ['code' => 'conflict']], 409)->push(['data' => []], 201),
        ]);
        $this->actingAs($this->owner)->get('/pos/business-services/approvals/5')->assertOk()->assertSee('NEW caption')->assertSee('Approve version 2');
        $this->actingAs($this->owner)->from('/pos/business-services/approvals/5')->post('/pos/business-services/approvals/5/versions/2', ['decision' => 'changes_requested'])->assertSessionHasErrors('comment');
        $this->actingAs($this->owner)->from('/pos/business-services/approvals/5')->post('/pos/business-services/approvals/5/versions/2', ['decision' => 'approved'])->assertSessionHasErrors('crm');
        $this->actingAs($this->owner)->post('/pos/business-services/approvals/5/versions/2', ['decision' => 'approved'])->assertRedirect(route('ra.business'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/assets/5/versions/2/decisions') && $r['decision'] === 'approved');
    }
}
