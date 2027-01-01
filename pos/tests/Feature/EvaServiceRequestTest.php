<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Eva\ReservedMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EvaServiceRequestTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/pos/ai-feature-chat/service';
    private const INPUT = ['category' => 'app', 'message' => 'Please add a repair progress screen to my app.'];
    private User $owner;
    private ReservedMessages $fake;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        config(['ra_ai_feature_chat.shops' => '24,25', 'ra_ai_feature_chat.service_trial' => true,
            'services.crm.url' => 'https://crm.example.test', 'services.crm.secret' => 'fixture',
            'services.crm.installation' => 'test', 'ra_starter_menus.enabled' => true, 'ra_layouts.repair_shops' => 'all']);
        foreach ([24, 25] as $shop) {
            DB::table('ra_shops')->insert(['id' => $shop, 'name' => "Sample $shop", 'slug' => "sample-$shop",
                'contact_email' => "$shop@example.test", 'status' => 'approved', 'menu_style' => 'starter_retail']);
        }
        $this->owner = $this->person(24, 'owner');
        $this->actingAs($this->owner);
        $this->fake = new class implements ReservedMessages {
            public array $calls = [];
            public string $type = 'text';
            public bool $stop = false;

            public function messages(int $shop, string $requestId, array $payload): array
            {
                abort_if($this->stop, 429);
                $this->calls[] = [$shop, $requestId, $payload];
                return ['stop_reason' => 'end_turn', 'content' => [['type' => $this->type, 'text' => 'Show repair progress.']]];
            }
        };
        app()->instance(ReservedMessages::class, $this->fake);
    }

    private function person(int $shop, string $role): User
    {
        return User::forceCreate(['name' => 'Sample', 'email' => uniqid().'@example.test', 'password' => bcrypt('fixture'),
            'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function preview(array $extra = []): string
    {
        return $this->postJson(self::BASE.'/preview', $extra + self::INPUT)->assertOk()
            ->assertJsonPath('summary', 'Show repair progress.')->assertSee('AI answers need verification')->json('id');
    }

    private function confirm(string $id, array $extra = [])
    {
        return $this->postJson(self::BASE."/$id/confirm", $extra + ['confirmation' => 'yes']);
    }

    public function test_review_receipt_and_scoped_status(): void
    {
        Http::fakeSequence()->push(['data' => ['id' => 'T-24']], 201)
            ->push(['data' => ['id' => 'T-24', 'status' => 'resolved', 'invoice' => 'private']])
            ->pushStatus(503)->push(['data' => ['id' => 'T-25', 'status' => 'open']]);
        $id = $this->preview();
        foreach (['preview', "$id/confirm"] as $path) {
            $this->assertSame('person', \App\Services\Connector\Requests::needs($this->owner, 'POST', self::BASE.'/'.$path));
        }
        $this->assertSame([24, $id], array_slice($this->fake->calls[0], 0, 2));
        $this->assertSame(self::INPUT['message'], $this->fake->calls[0][2]['messages'][0]['content']);
        $this->getJson(self::BASE."/$id")->assertNotFound();
        foreach (['no', true, 1, null] as $no) $this->confirm($id, ['confirmation' => $no])->assertStatus(422);
        $this->confirm($id, ['message' => 'changed'])->assertStatus(422);
        Http::assertNothingSent();
        $this->assertDatabaseMissing('ra_audit_logs', ['action' => 'eva.service_received']);
        $this->confirm($id)->assertOk()->assertJsonPath('ref', 'T-24');
        $this->confirm($id)->assertOk()->assertJsonPath('ref', 'T-24');
        Http::assertSentCount(1);
        $this->get('/pos/ai-feature-chat')->assertOk()->assertSee('Check T-24');
        Http::assertSent(fn ($r) => $r->url() === 'https://crm.example.test/api/v1/portal/tickets'
            && $r->hasHeader('Idempotency-Key', $id) && $r['category'] === 'app'
            && str_contains($r['description'], self::INPUT['message']) && !str_contains($r['description'], 'Show repair progress.'));
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'eva.service_received')->count());
        $this->actingAs($this->person(25, 'owner'))->getJson(self::BASE."/$id")->assertNotFound();
        $this->actingAs($this->owner)->getJson(self::BASE."/$id")->assertExactJson(['ref' => 'T-24', 'status' => 'resolved']);
        $this->getJson(self::BASE."/$id")->assertStatus(502);
        $this->getJson(self::BASE."/$id")->assertStatus(502);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_connector_reads_only_the_receipt_and_cannot_confirm(): void
    {
        Http::fakeSequence()->push(['data' => ['id' => 'T-24']])
            ->push(['data' => ['id' => 'T-24', 'status' => 'open', 'internal_notes' => 'private']]);
        $id = $this->preview();
        $link = (object) ['id' => 17, 'active_branch_id' => null];
        $path = self::BASE."/$id";
        $attempt = \App\Services\Connector\Runner::run($this->owner, $link, 'POST', "$path/confirm", ['confirmation' => 'yes'], ['json' => true]);
        $this->assertSame(403, $attempt['status']);
        Http::assertNothingSent();
        $this->confirm($id)->assertOk();
        $reply = \App\Services\Connector\Runner::run($this->owner, $link, 'GET', $path, [], ['json' => true]);
        $this->assertSame(['ref' => 'T-24', 'status' => 'open'], $reply['json']);
    }

    public function test_permissions_tampering_and_expiry(): void
    {
        Http::fake();
        $id = $this->preview();
        foreach ([24, 25] as $shop) {
            $this->actingAs($this->person($shop, 'owner'));
            $this->confirm($id)->assertNotFound();
        }
        $this->actingAs($this->person(24, 'manager'));
        $this->confirm($id)->assertForbidden();
        $this->actingAs($this->owner);
        DB::table('users')->where('id', $this->owner->id)->update(['ra_role' => 'manager']);
        $this->confirm($id)->assertForbidden();
        DB::table('users')->where('id', $this->owner->id)->update(['ra_role' => 'owner']);
        $this->travel(11)->minutes();
        $this->confirm($id)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_disabled_untrusted_and_stopped(): void
    {
        Http::fake();
        config(['ra_ai_feature_chat.service_trial' => false]);
        $this->postJson(self::BASE.'/preview', self::INPUT)->assertNotFound();
        config(['ra_ai_feature_chat.service_trial' => true]);
        foreach ([['shop_id' => 25], ['category' => 'billing'], ['message' => 'bank balance'], ['layout' => 'unknown']] as $bad) {
            $this->postJson(self::BASE.'/preview', $bad + self::INPUT)->assertStatus(422);
        }
        $this->assertSame([], $this->fake->calls);
        $this->fake->type = 'tool_use';
        $this->postJson(self::BASE.'/preview', self::INPUT)->assertStatus(502);
        $this->fake->stop = true;
        $this->postJson(self::BASE.'/preview', self::INPUT)->assertStatus(429);
        Http::assertNothingSent();
    }

    public function test_retry_and_layout_proposal(): void
    {
        Http::fakeSequence()->pushStatus(503)->push(['data' => ['id' => 'T-26']]);
        $this->get('/pos/ai-feature-chat')->assertOk()->assertSee('Send for review');
        $layout = \App\Services\RaShopLayouts::offered(24, 'ra_layouts2.list')[0];
        $id = $this->preview(['category' => 'storefront_change', 'layout' => $layout]);
        $this->confirm($id)->assertStatus(502);
        $this->confirm($id)->assertOk();
        foreach (Http::recorded() as [$r]) {
            $this->assertTrue($r->hasHeader('Idempotency-Key', $id));
            $this->assertStringContainsString("Proposed layout: $layout", $r['description']);
        }
        $this->assertDatabaseMissing('ra_shop_layouts', ['ra_shop_id' => 24]);
        $this->preview(['category' => 'other']);
    }
}
