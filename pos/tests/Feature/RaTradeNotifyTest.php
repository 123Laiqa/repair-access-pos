<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaTradeNotify;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Brief 14 Dec (03:39): trader alerts about new products and price changes. Synthetic recipients only; nothing is emailed or pushed. */
class RaTradeNotifyTest extends TestCase
{
    use RefreshDatabase;

    protected RaShop $trader; protected User $traderOwner; protected RaShop $gold; protected RaShop $plain; protected RaShop $unrelated;
    protected array $u = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['ra_trade_invites.enabled' => true, 'ra_trade_invites.buying' => true, 'ra_trade_invites.notify' => true]);
        $this->trader = $this->makeShop('Sample Alert Trader', 'trade');
        $this->traderOwner = $this->user('owner', $this->trader->id);
        $this->gold = $this->makeShop('Sample Gold Shop', 'retail');
        $this->plain = $this->makeShop('Sample Plain Shop', 'retail');
        $this->unrelated = $this->makeShop('Sample Unrelated Shop', 'retail');
        foreach ([$this->gold, $this->plain, $this->unrelated] as $s) foreach (['owner', 'manager', 'cashier'] as $r) $this->u[$s->id][$r] = $this->user($r, $s->id);
        foreach ([[$this->gold, 'gold', true], [$this->plain, null, false]] as [$s, $tier, $devices]) {
            DB::table('ra_trade_shop_links')->insert(['trader_shop_id' => $this->trader->id, 'ra_shop_id' => $s->id, 'pos_enabled' => true, 'kind' => 'supplier', 'tier' => $tier,
                'offer_parts' => true, 'offer_accessories' => true, 'offer_devices' => $devices, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->product('P-1', 'Parts', 1000, 800);
    }

    protected function makeShop(string $name, string $mode): RaShop
    {
        return RaShop::create(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => Str::slug($name).'@example.test', 'status' => 'approved', 'business_mode' => $mode]);
    }

    protected function user(string $role, int $shop): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    protected function product(string $sku, ?string $category, int $price, ?int $trade, array $extra = []): int
    {
        return DB::table('ra_products')->insertGetId($extra + ['ra_shop_id' => $this->trader->id, 'sku' => $sku, 'name' => 'Item '.$sku, 'category' => $category, 'price_pence' => $price,
            'trade_price_pence' => $trade, 'cost_pence' => 0, 'vat_bps' => 2000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function settings(array $in)
    {
        return $this->actingAs($this->traderOwner)->post('/pos/invited-shops/alerts', $in + ['audience' => 'all', 'channels' => ['browser']]);
    }

    public function test_off_by_default_and_nothing_is_sent(): void
    {
        $this->assertSame('off', RaTradeNotify::settings($this->trader->id)->mode);
        $this->product('P-2', 'Parts', 2000, 1500);
        $this->assertSame([], app(RaTradeNotify::class)->scan());
        $this->assertSame(0, app(RaTradeNotify::class)->send($this->trader->id, 'manual'));
        $this->assertSame(0, DB::table('ra_trade_notifications')->count());
        config(['ra_trade_invites.notify' => false]);
        $this->actingAs($this->traderOwner)->get('/pos/invited-shops/alerts')->assertNotFound();
        $this->actingAs($this->u[$this->gold->id]['owner'])->get('/pos/supplier-alerts')->assertNotFound();
    }

    public function test_manual_alerts_reach_only_linked_shop_admins_and_only_what_they_can_order(): void
    {
        $this->settings(['mode' => 'manual'])->assertSessionHasNoErrors();   // switching on starts from current prices
        $this->actingAs($this->traderOwner)->get('/pos/invited-shops/alerts')->assertOk()->assertSee('No new products or price changes');
        DB::table('ra_products')->where('sku', 'P-1')->update(['trade_price_pence' => 700]);
        $this->product('PH-1', null, 30000, 25000, ['serialized' => true]);   // a device: only the gold shop is offered devices
        $this->assertSame([], app(RaTradeNotify::class)->scan(), 'manual mode is never sent by the scan');
        $this->actingAs($this->traderOwner)->get('/pos/invited-shops/alerts')->assertOk()->assertSee('Send alert now')->assertSee('£8.00 → £7.00');

        $this->actingAs($this->traderOwner)->post('/pos/invited-shops/alerts/send')->assertSessionHas('message', 'Alert sent to 2 linked shops.');
        $this->assertSame(0, DB::table('ra_trade_notifications')->where('ra_shop_id', $this->unrelated->id)->count(), 'unrelated shops never receive alerts');
        $gold = json_decode(DB::table('ra_trade_notifications')->where('ra_shop_id', $this->gold->id)->value('items'), true);
        $plain = json_decode(DB::table('ra_trade_notifications')->where('ra_shop_id', $this->plain->id)->value('items'), true);
        $this->assertSame(['P-1', 'PH-1'], array_column($gold, 'sku'));
        $this->assertSame(['P-1'], array_column($plain, 'sku'), 'devices are not announced to a shop that cannot order them');
        // Owners only by default.
        $to = DB::table('ra_trade_notification_deliveries')->pluck('user_id')->all();
        $this->assertEqualsCanonicalizing([$this->u[$this->gold->id]['owner']->id, $this->u[$this->plain->id]['owner']->id], $to);

        $this->actingAs($this->u[$this->gold->id]['owner'])->get('/pos/trade-supplier')->assertOk()->assertSee('Supplier Alerts <span class="pill pending">1</span>', false);
        $this->actingAs($this->u[$this->gold->id]['owner'])->get('/pos/supplier-alerts')->assertOk()->assertSee('Sample Alert Trader: 1 new product, 1 price change')->assertSee('£8.00 → £7.00');
        $this->actingAs($this->u[$this->unrelated->id]['owner'])->get('/pos/supplier-alerts')->assertOk()->assertSee('No alerts yet');
        $this->actingAs($this->u[$this->gold->id]['cashier'])->get('/pos/supplier-alerts')->assertOk()->assertSee('No alerts yet');

        // Pressing send again sends nothing new.
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops/alerts/send')->assertSessionHas('message', 'Nothing new to send.');
        $this->assertSame(2, DB::table('ra_trade_notifications')->count());
        Mail::assertNothingOutgoing();
    }

    public function test_automatic_alerts_tiers_roles_and_channels(): void
    {
        $this->settings(['mode' => 'automatic', 'audience' => 'tiers', 'tiers' => ['gold', 'vip'], 'channels' => ['browser', 'mobile'], 'roles' => ['manager']])->assertSessionHasNoErrors();
        $this->settings(['mode' => 'automatic', 'audience' => 'tiers', 'tiers' => []])->assertSessionHasErrors('tiers');
        $this->product('A-1', 'Accessories', 500, null);
        $this->assertSame([$this->trader->id => 1], app(RaTradeNotify::class)->scan());
        $this->assertSame([$this->gold->id], DB::table('ra_trade_notifications')->pluck('ra_shop_id')->map(fn ($v) => (int) $v)->all(), 'only the Gold shop');
        $d = DB::table('ra_trade_notification_deliveries')->orderBy('user_id')->orderBy('channel')->get(['user_id', 'channel', 'status']);
        $owner = $this->u[$this->gold->id]['owner']->id; $manager = $this->u[$this->gold->id]['manager']->id;
        $this->assertSame([[$owner, 'browser', 'recorded'], [$owner, 'mobile', 'sandbox'], [$manager, 'browser', 'recorded'], [$manager, 'mobile', 'sandbox']],
            $d->map(fn ($r) => [(int) $r->user_id, $r->channel, $r->status])->all());
        $this->assertSame([$this->trader->id => 0], app(RaTradeNotify::class)->scan(), 'a repeated scan sends nothing');
        // The trader moves the plain shop into Gold: it receives the next change.
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops/'.$this->plain->id.'/tier', ['tier' => 'gold'])->assertSessionHasNoErrors();
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops/'.$this->unrelated->id.'/tier', ['tier' => 'gold'])->assertNotFound();
        DB::table('ra_products')->where('sku', 'A-1')->update(['price_pence' => 600]);
        app(RaTradeNotify::class)->scan();
        $this->assertSame(1, DB::table('ra_trade_notifications')->where('ra_shop_id', $this->plain->id)->count());
        $this->assertSame(2, DB::table('ra_trade_notifications')->where('ra_shop_id', $this->gold->id)->count());
    }

    public function test_only_trader_managers_can_change_alerts(): void
    {
        $this->actingAs($this->u[$this->gold->id]['owner'])->get('/pos/invited-shops/alerts')->assertForbidden();
        $cashier = $this->user('cashier', $this->trader->id);
        $this->actingAs($cashier)->post('/pos/invited-shops/alerts', ['mode' => 'automatic', 'audience' => 'all'])->assertForbidden();
        $this->assertSame('off', RaTradeNotify::settings($this->trader->id)->mode);
    }
}
