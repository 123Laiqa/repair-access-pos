<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Sound alerts: stable event ids, shop/branch defaults, per-person choices, tenant and branch scope. Synthetic data only. */
class RaSoundAlertsTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $high; private RaBranch $market; private User $owner; private User $cashier; private int $repair; private int $marketRepair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Sound Shop', 'slug' => 'sound-shop', 'contact_email' => 'snd@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Snd Owner', 'email' => 'snd-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->cashier = User::create(['name' => 'Snd Cashier', 'email' => 'snd-cashier@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->high = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        $this->market = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Market Hall', 'is_active' => true]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->high->id, 'user_id' => $this->cashier->id]);
        $this->repair = $this->makeRepair($this->shop->id, $this->high->id);
        $this->marketRepair = $this->makeRepair($this->shop->id, $this->market->id);
    }

    private function makeRepair(int $shop, int $branch): int
    {
        $customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Sam Sample', 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_customer_id' => $customer,
            'device_brand' => 'Sample', 'device_model' => 'Phone 1', 'fault' => 'Screen', 'status' => 'received', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function event(int $repair, ?int $by, string $from = 'received', string $to = 'in_progress'): int
    {
        return DB::table('ra_repair_events')->insertGetId(['ra_repair_id' => $repair, 'user_id' => $by, 'old_status' => $from, 'new_status' => $to, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function on(?int $shop = null): void
    {
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $shop ?? $this->shop->id, 'feature' => 'sound-alerts', 'enabled' => true]);
    }

    private function feed(User $u, ?array $cursor = null)
    {
        $qs = $cursor === null ? '' : '?' . http_build_query(['after' => $cursor]);
        return $this->actingAs($u)->getJson('/pos/sounds/feed' . $qs);
    }

    public function test_off_by_default_and_old_order_sound_button_kept(): void
    {
        $this->feed($this->owner)->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/account/sounds')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/settings/sounds')->assertNotFound();
        $page = $this->actingAs($this->owner)->get('/pos/manage-features')->assertOk();
        // Without website order alerts there is no order poller, so no order-sound toggle either.
        $page->assertDontSee('data-ra-sound=', false)->assertDontSee('data-order-sound class=', false);
        foreach (['retail-website', 'website-order-alerts'] as $f) {
            DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => \App\Support\RaShopFeatures::DEFAULT_PLAN, 'feature' => $f]);
        }
        $this->actingAs($this->owner)->get('/pos/manage-features')->assertOk()
            ->assertDontSee('data-ra-sound=', false)->assertSee('data-order-sound class=', false);
    }

    public function test_first_check_plays_no_backlog_then_each_new_event_has_a_stable_id(): void
    {
        $this->on();
        $this->event($this->repair, $this->cashier->id);
        $first = $this->feed($this->owner)->assertOk()->assertJsonPath('events', [])->json('cursor');
        $this->assertArrayHasKey('repair-update', $first);

        $mine = $this->event($this->repair, $this->owner->id);           // caused by me: no sound
        $note = $this->event($this->repair, $this->cashier->id, 'in_progress', 'in_progress'); // no status change
        $new = $this->event($this->repair, $this->cashier->id);
        $res = $this->feed($this->owner, $first)->assertOk();
        $this->assertSame(['repair-update:' . $new], array_column($res->json('events'), 'id'));
        $this->assertFalse($res->json('events.0.sound')); // repair updates are silent by default
        // The same cursor gives the same ids (a retry cannot invent a second event); the next cursor gives none.
        $this->assertSame(['repair-update:' . $new], array_column($this->feed($this->owner, $first)->json('events'), 'id'));
        $this->feed($this->owner, $res->json('cursor'))->assertJsonPath('events', []);
        // Read in the inbox: no sound later.
        DB::table('ra_repair_notification_reads')->insert(['ra_shop_id' => $this->shop->id, 'user_id' => $this->owner->id, 'ra_repair_event_id' => $new, 'read_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->feed($this->owner, $first)->assertJsonPath('events', []);
        unset($mine, $note);
    }

    public function test_shop_branch_and_personal_choices_in_order(): void
    {
        $this->on();
        $cursor = $this->feed($this->owner)->json('cursor');
        $high = $this->event($this->repair, $this->cashier->id);
        $market = $this->event($this->marketRepair, $this->cashier->id);
        $sounds = fn () => collect($this->feed($this->owner, $cursor)->json('events'))->pluck('sound', 'id')->all();

        $this->actingAs($this->owner)->post('/pos/settings/sounds', ['shop' => ['repair-update' => 1, 'website-order' => 1, 'complaint' => 1, 'trade-job' => 0],
            'branch' => [$this->market->id => ['repair-update' => 'off']]])->assertRedirect('/pos/settings/sounds')->assertSessionHasNoErrors();
        $this->assertSame(['repair-update:' . $high => true, 'repair-update:' . $market => false], $sounds());

        $this->actingAs($this->owner)->post('/pos/account/sounds', ['muted' => 0, 'volume' => 'high', 'events' => ['repair-update' => 'on']])->assertSessionHasNoErrors();
        $this->assertSame(['repair-update:' . $high => true, 'repair-update:' . $market => true], $sounds());
        $this->assertSame('high', $this->feed($this->owner, $cursor)->json('volume'));

        $this->actingAs($this->owner)->post('/pos/account/sounds', ['muted' => 1, 'volume' => 'high', 'events' => ['repair-update' => 'on']]);
        $this->assertSame(['repair-update:' . $high => false, 'repair-update:' . $market => false], $sounds());
        $this->assertTrue($this->feed($this->owner, $cursor)->json('muted'));

        // Back to "shop default" for me; a branch set back to "Same as shop" follows the shop again.
        $this->actingAs($this->owner)->post('/pos/account/sounds', ['muted' => 0, 'volume' => 'low', 'events' => ['repair-update' => 'default']]);
        $this->actingAs($this->owner)->post('/pos/settings/sounds', ['shop' => ['repair-update' => 1], 'branch' => [$this->market->id => ['repair-update' => 'shop']]]);
        $this->assertSame(['repair-update:' . $high => true, 'repair-update:' . $market => true], $sounds());
        $this->assertSame(0, DB::table('ra_sound_defaults')->where('ra_branch_id', $this->market->id)->count());
        $this->assertSame(2, DB::table('ra_audit_logs')->where('action', 'sound.defaults_changed')->count());
    }

    public function test_branch_scope_roles_and_other_shops(): void
    {
        $this->on();
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other-snd', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $otherBranch = RaBranch::create(['ra_shop_id' => $other->id, 'name' => 'Other Branch', 'is_active' => true]);
        $otherOwner = User::create(['name' => 'O Owner', 'email' => 'o-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $otherRepair = $this->makeRepair($other->id, $otherBranch->id);

        $cursor = $this->feed($this->cashier)->assertOk()->json('cursor');
        $this->assertArrayNotHasKey('trade-job', $cursor); // cashiers do not see trade notifications
        $high = $this->event($this->repair, $this->owner->id);
        $this->event($this->marketRepair, $this->owner->id);   // cashier not in Market Hall
        $this->event($otherRepair, $otherOwner->id);           // another shop
        $this->assertSame(['repair-update:' . $high], array_column($this->feed($this->cashier, $cursor)->json('events'), 'id'));

        // The other shop has not switched sound alerts on.
        $this->feed($otherOwner)->assertNotFound();
        // Only the owner sets shop defaults, and only for their own branches.
        $this->actingAs($this->cashier)->get('/pos/settings/sounds')->assertForbidden();
        $this->actingAs($this->cashier)->post('/pos/settings/sounds', ['shop' => ['repair-update' => 1]])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/settings/sounds', ['shop' => ['repair-update' => 1], 'branch' => [$otherBranch->id => ['repair-update' => 'on']]])->assertForbidden();
        $this->assertSame(0, DB::table('ra_sound_defaults')->count());
        // A cursor naming unknown kinds or junk is ignored, not an error.
        $this->actingAs($this->cashier)->getJson('/pos/sounds/feed?after[nope]=1&after[repair-update]=x')->assertOk()->assertJsonPath('events', []);
    }

    public function test_stock_requests_reach_approvers_then_the_requesting_branch_once(): void
    {
        $this->on();
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->shop->id, 'feature' => 'stock-requests', 'enabled' => true]);
        $manager = User::create(['name' => 'Snd Manager', 'email' => 'snd-mgr@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->market->id, 'user_id' => $manager->id]);
        $req = DB::table('ra_stock_requests')->insertGetId(['ra_shop_id' => $this->shop->id, 'request_token' => str_repeat('a', 32), 'reference' => 'SR-1',
            'requesting_branch_id' => $this->high->id, 'source_branch_id' => $this->market->id, 'state' => 'requested', 'created_by' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $log = fn (string $action, User $by) => DB::table('ra_audit_logs')->insertGetId(['ra_shop_id' => $this->shop->id, 'actor_id' => $by->id, 'action' => $action,
            'details' => json_encode(['request_id' => $req]), 'created_at' => now(), 'updated_at' => now()]);
        $start = fn (User $u) => $this->feed($u)->assertOk()->json('cursor');
        [$cm, $cc] = [$start($manager), $start($this->cashier)];
        $created = $log('stock.request.created', $this->cashier);
        $approved = $log('stock.request.approved', $manager);
        $ids = fn (User $u, $c) => array_column(array_filter($this->feed($u, $c)->json('events'), fn ($e) => $e['kind'] === 'stock-request'), 'id');
        $this->assertSame(['stock-request:' . $created], $ids($manager, $cm));      // Market Hall approver: the new request only
        $this->assertSame(['stock-request:' . $approved], $ids($this->cashier, $cc)); // High Street requester: the approval only
        $this->assertTrue(collect($this->feed($manager, $cm)->json('events'))->firstWhere('id', 'stock-request:' . $created)['sound']);
    }

    public function test_a_branch_given_later_plays_no_backlog(): void
    {
        $this->on();
        $cursor = $this->feed($this->cashier)->json('cursor');
        $this->event($this->marketRepair, $this->owner->id);                       // Market Hall: not the cashier's yet
        $cursor = $this->feed($this->cashier, $cursor)->assertJsonPath('events', [])->json('cursor');
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->market->id, 'user_id' => $this->cashier->id]);
        $this->feed($this->cashier, $cursor)->assertJsonPath('events', []);       // older Market Hall events stay silent
        $new = $this->event($this->marketRepair, $this->owner->id);
        $this->assertSame(['repair-update:' . $new], array_column($this->feed($this->cashier, $cursor)->json('events'), 'id'));
    }

    public function test_pages_render_and_header_swaps_old_button_for_sound_settings(): void
    {
        $this->on();
        $this->actingAs($this->owner)->get('/pos/account/sounds')->assertOk()
            ->assertSee('Enable sound')->assertSee('Test sound')->assertSee('Shop default (off)')->assertSee('Shop and branch defaults')
            ->assertSee('data-ra-sound=', false)->assertDontSee('data-order-sound class=', false);
        $this->actingAs($this->owner)->get('/pos/settings/sounds')->assertOk()->assertSee('Market Hall')->assertSee('Same as shop');
        $this->actingAs($this->cashier)->get('/pos/account/sounds')->assertOk()->assertDontSee('Shop and branch defaults');
        $this->actingAs($this->owner)->post('/pos/account/sounds', ['muted' => 0, 'volume' => 'loud'])->assertSessionHasErrors('volume');
    }
}
