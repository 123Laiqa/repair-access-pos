<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaPluginCards;
use App\Support\RaShopFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner, 30 Dec 2026: the Plugins page as cards, with prices, plans and staff requests. Synthetic data only. */
class RaPluginCardsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    /** @var array<string, User> */
    private array $u;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_starter_menus.enabled' => true, 'ra_platform_tools.features_catalogue' => true, 'ra_marketing.enabled' => true, 'ra_marketing.plans' => true, 'ra_keep_free.default' => false]);
        [$this->shop, $this->u] = $this->make('a');
        config(['ra_starter_menus.plugin_cards_shops' => (string) $this->shop]);
    }

    private function make(string $s): array
    {
        $shop = DB::table('ra_shops')->insertGetId(['name' => "Sample $s", 'slug' => "sample-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'menu_style' => 'starter_retail', 'created_at' => now(), 'updated_at' => now()]);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $out = [];
        foreach (['owner', 'manager', 'cashier', 'technician'] as $role) {
            $out[$role] = User::query()->forceCreate(['name' => ucfirst($role), 'email' => "$role-$s@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
            if ($role !== 'owner') DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $out[$role]->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        return [$shop, $out];
    }

    private function plan(string $key, ?int $price, string $service = 'SEO', string $name = 'Sample plan'): int
    {
        return DB::table('ra_marketing_plans')->insertGetId(['key' => $key, 'service' => $service, 'name' => $name, 'summary' => 'Sample', 'features' => "First point\nSecond point", 'price_pence' => $price, 'sort' => 50, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function card(string $html, string $id): string
    {
        $this->assertSame(1, preg_match('~<article class="pl-card" id="'.preg_quote($id, '~').'".*?</article>~s', $html, $m), $id);
        return $m[0];
    }

    public function test_every_feature_and_app_is_a_card_with_points_and_free_or_its_price(): void
    {
        $html = $this->actingAs($this->u['owner'])->get('/pos/manage-features')->assertOk()->getContent();
        $states = RaShopFeatures::states($this->shop);
        foreach (array_merge(...array_values(RaShopFeatures::GROUPS)) as $k) {
            $card = $this->card($html, "pl-$k");
            $this->assertGreaterThanOrEqual(2, substr_count($card, '<li>'), "$k explains itself in points");
            $this->assertStringContainsString('Works with ', $card, $k);
            $this->assertStringContainsString($states[$k]['entitled'] ? ($k === 'growth-centre' ? 'Prices inside' : '>Free<') : 'Not in your plan', $card, $k);
        }
        foreach (\App\Support\RaIntegrationsDirectory::groups($this->shop) as $items) foreach ($items as $i) $this->assertStringContainsString('<h3>'.e($i['name']).'</h3>', $html);
        foreach (\App\Support\RaPlugins::pages($this->u['owner']) as $l) $this->assertStringContainsString('href="'.e($l['href']).'"', $html, $l['text'].' is still reachable');
    }

    public function test_plans_show_the_saved_price_and_one_without_a_price_is_said_so_and_cannot_be_chosen(): void
    {
        $paid = $this->plan('sample-seo', 1234, 'Sample service', 'Sample one'); $none = $this->plan('sample-none', null, 'No price service', 'Sample two'); $ai = $this->plan('agent-sample', 4900, 'Repair Agent plans', 'Sample AI');
        $html = $this->actingAs($this->u['owner'])->get('/pos/manage-features')->assertOk()->getContent();
        $card = $this->card($html, "pl-plan-plan-$paid");
        $this->assertStringContainsString('£12.34 a month', $card); $this->assertStringContainsString('marketing plan', $card); $this->assertStringContainsString('Second point', $card);
        $card = $this->card($html, "pl-plan-plan-$none");
        $this->assertStringContainsString('Price to be confirmed', $card); $this->assertStringNotContainsString('<button', $card);
        $this->assertStringContainsString('ai plan', $this->card($html, "pl-plan-agent-$ai"));
        $ways = DB::table('ra_marketing_plans')->whereNotNull('delivery')->where('active', true)->orderBy('sort')->orderBy('id')->get()->groupBy('service')->first();
        $card = $this->card($html, 'pl-plan-plan-'.$ways->first()->id);
        $this->assertSame($ways->count(), substr_count($card, 'data-plan='), 'AI, Human and AI + Human sit on one card'); $this->assertStringContainsString('ai plan', $card);
        $this->post('/pos/plugins/get', ['kind' => 'plan', 'item' => (string) $none])->assertSessionHasErrors('plugin');
        $this->assertSame(0, DB::table('ra_marketing_plan_requests')->count());
        $this->post('/pos/plugins/get', ['kind' => 'plan', 'item' => (string) $paid])->assertRedirect(route('ra.features.shop'));
        $this->assertDatabaseHas('ra_marketing_plan_requests', ['ra_shop_id' => $this->shop, 'plan_id' => $paid, 'status' => 'requested', 'price_pence' => 1234]);
        // Super Admin changes the price: the card follows.
        DB::table('ra_marketing_plans')->where('id', $ai)->update(['price_pence' => 5500]);
        $this->assertStringContainsString('£55 a month', $this->card($this->get('/pos/manage-features')->getContent(), "pl-plan-agent-$ai"));
        $found = collect(\App\Services\RaSearchIndex::for($this->u['cashier']))->pluck('label')->all();
        $this->assertContains('AI plans', $found); $this->assertContains('Marketing plans', $found); $this->assertContains('Plugins', $found);
    }

    public function test_staff_ask_the_owner_answers_and_only_then_it_is_on(): void
    {
        $this->actingAs($this->u['cashier'])->get('/pos')->assertOk()->assertSee('/pos/manage-features');
        $html = $this->get('/pos/manage-features')->assertOk()->getContent();
        $this->assertStringNotContainsString('role="switch"', $html); $this->assertStringNotContainsString('/pos/plugins/get', $html); $this->assertStringNotContainsString('/pos/plugins/managers', $html);
        $this->assertStringContainsString('Send to the owner', $this->card($html, 'pl-gift-cards'));
        $this->post('/pos/plugins/get', ['kind' => 'feature', 'item' => 'gift-cards'])->assertForbidden();
        $this->post(route('ra.features.preference', 'gift-cards'), ['enabled' => 1])->assertForbidden();
        $this->post('/pos/plugins/managers', ['on' => 1])->assertForbidden();
        $this->post('/pos/plugins/ask', ['kind' => 'feature', 'item' => 'gift-cards', 'note' => 'Customers <b>ask</b>'])->assertRedirect();
        $this->actingAs($this->u['technician'])->post('/pos/plugins/ask', ['kind' => 'feature', 'item' => 'gift-cards'])->assertRedirect();
        $this->assertSame(1, DB::table('ra_plugin_requests')->count(), 'asked for once');
        $id = (int) DB::table('ra_plugin_requests')->value('id');
        $this->assertFalse(RaShopFeatures::allows($this->shop, 'gift-cards'));
        $this->assertDatabaseHas('ra_user_notifications', ['user_id' => $this->u['owner']->id, 'kind' => 'plugin']);
        $this->post("/pos/plugins/requests/$id", ['yes' => 1, 'price' => 'Free'])->assertForbidden();
        $this->actingAs($this->u['manager'])->post("/pos/plugins/requests/$id", ['yes' => 1, 'price' => 'Free'])->assertForbidden();
        $this->actingAs($this->u['owner'])->get('/pos/manage-features')->assertSee('Your staff asked for this')->assertSee('Customers &lt;b&gt;ask', false);
        $this->post("/pos/plugins/requests/$id", ['yes' => 1, 'price' => 'Free'])->assertRedirect();
        $this->assertTrue(RaShopFeatures::allows($this->shop, 'gift-cards'));
        $this->assertDatabaseHas('ra_plugin_requests', ['id' => $id, 'status' => 'approved', 'decided_by' => $this->u['owner']->id]);
        $this->assertDatabaseHas('ra_user_notifications', ['user_id' => $this->u['cashier']->id, 'kind' => 'plugin']);
        // Answered once only.
        $this->post("/pos/plugins/requests/$id", ['yes' => 0, 'price' => 'Free']);
        $this->assertSame('approved', DB::table('ra_plugin_requests')->where('id', $id)->value('status'));
    }

    public function test_the_owner_says_no_or_the_price_has_moved_and_nothing_is_bought(): void
    {
        $p = $this->plan('sample-seo', 1000, 'Sample service');
        $this->actingAs($this->u['technician'])->post('/pos/plugins/ask', ['kind' => 'plan', 'item' => (string) $p])->assertRedirect();
        $id = (int) DB::table('ra_plugin_requests')->value('id');
        DB::table('ra_marketing_plans')->where('id', $p)->update(['price_pence' => 9900]);
        $this->actingAs($this->u['owner'])->post("/pos/plugins/requests/$id", ['yes' => 1, 'price' => '£10 a month'])->assertSessionHasErrors('plugin');
        $this->assertSame('waiting', DB::table('ra_plugin_requests')->value('status'));
        $this->get('/pos/manage-features')->assertSee('£99 a month');
        $this->post("/pos/plugins/requests/$id", ['yes' => 0, 'price' => '£99 a month']);
        $this->assertSame('declined', DB::table('ra_plugin_requests')->value('status'));
        $this->assertSame(0, DB::table('ra_marketing_plan_requests')->count());
        $this->actingAs($this->u['technician'])->post('/pos/plugins/ask', ['kind' => 'plan', 'item' => (string) $p]);
        $this->assertSame(1, DB::table('ra_plugin_requests')->where('status', 'waiting')->count(), 'can ask again after a no');
    }

    public function test_managers_buy_only_while_the_owner_allows_it(): void
    {
        $p = $this->plan('sample-seo', 1000, 'Sample service'); $m = $this->u['manager'];
        $this->actingAs($m)->post('/pos/plugins/get', ['kind' => 'plan', 'item' => (string) $p])->assertForbidden();
        $this->actingAs($this->u['owner'])->post('/pos/plugins/managers', ['on' => 1])->assertRedirect();
        $this->actingAs($m)->get('/pos/manage-features')->assertOk()->assertSee('/pos/plugins/get')->assertDontSee('/pos/plugins/managers');
        $this->post('/pos/plugins/get', ['kind' => 'plan', 'item' => (string) $p])->assertRedirect();
        $this->assertDatabaseHas('ra_marketing_plan_requests', ['plan_id' => $p, 'requested_by' => $m->id]);
        $this->post('/pos/plugins/get', ['kind' => 'feature', 'item' => 'loyalty-points'])->assertRedirect();
        $this->assertTrue(RaShopFeatures::states($this->shop)['loyalty-points']['preferred']);
        $this->post('/pos/plugins/get', ['kind' => 'app', 'item' => 'SumUp'])->assertForbidden();
        $this->actingAs($this->u['cashier'])->post('/pos/plugins/get', ['kind' => 'feature', 'item' => 'gift-cards'])->assertForbidden();
        $this->actingAs($this->u['owner'])->post('/pos/plugins/managers', ['on' => 0]);
        $this->actingAs($m)->post('/pos/plugins/get', ['kind' => 'feature', 'item' => 'gift-cards'])->assertForbidden();
    }

    public function test_websites_and_paid_services_use_the_saved_price_and_a_missing_one_cannot_be_bought(): void
    {
        DB::table('ra_platform_products')->update(['active' => 0]);
        $a = DB::table('ra_platform_products')->where('code', 'retail_website')->value('id'); $b = DB::table('ra_platform_products')->where('code', 'retail_app')->value('id');
        DB::table('ra_platform_products')->where('id', $a)->update(['active' => 1, 'setup_fee_pence' => 5000, 'annual_fee_pence' => 12000]);
        DB::table('ra_platform_products')->where('id', $b)->update(['active' => 1, 'setup_fee_pence' => 0, 'annual_fee_pence' => 0]);
        $html = $this->actingAs($this->u['owner'])->get('/pos/manage-features')->getContent();
        $this->assertStringContainsString('£50 set-up, then £120 a year', $this->card($html, "pl-product-$a"));
        $this->assertStringContainsString('Price to be confirmed', $this->card($html, "pl-product-$b"));
        $this->assertStringNotContainsString('<button', $this->card($html, "pl-product-$b"));
        $this->post('/pos/plugins/get', ['kind' => 'product', 'item' => (string) $b])->assertSessionHasErrors('plugin');
        config(['ra_keep_free.default' => true]); DB::table('ra_platform_flags')->where('key', 'keep_free')->delete();
        $this->post('/pos/plugins/get', ['kind' => 'product', 'item' => (string) $a])->assertRedirect(route('ra.features.shop', ['bought' => 1]));
        $this->assertDatabaseHas('ra_platform_subscriptions', ['ra_shop_id' => $this->shop, 'ra_platform_product_id' => $a, 'status' => 'active', 'annual_fee_pence' => 0]);
        $this->assertStringContainsString('✓ On', $this->card($this->get('/pos/manage-features')->assertSee('Everything is free for now')->getContent(), "pl-product-$a"));
    }

    public function test_other_shops_and_the_phone_app_keep_the_page_they_had(): void
    {
        [$other, $o] = $this->make('b');
        $this->actingAs($o['owner'])->get('/pos/manage-features')->assertOk()->assertDontSee('pl-price');
        $this->actingAs($o['cashier'])->get('/pos/manage-features')->assertForbidden();
        $this->post('/pos/plugins/ask', ['kind' => 'feature', 'item' => 'gift-cards'])->assertNotFound();
        // Another shop's request can't be answered.
        config(['ra_starter_menus.plugin_cards_shops' => 'all']);
        $this->actingAs($this->u['cashier'])->post('/pos/plugins/ask', ['kind' => 'feature', 'item' => 'gift-cards']);
        $id = (int) DB::table('ra_plugin_requests')->value('id');
        $this->actingAs($o['owner'])->get('/pos/manage-features')->assertDontSee('Your staff asked');
        $this->post("/pos/plugins/requests/$id", ['yes' => 1, 'price' => 'Free'])->assertNotFound();
        $this->assertFalse(RaShopFeatures::allows($other, 'gift-cards'));
        // Inside the phone app the cards are off.
        $r = \Illuminate\Http\Request::create('/pos'); $r->setLaravelSession($s = app('session')->driver()); $s->put(\App\Services\RaAppWeb::SESSION, 1); app()->instance('request', $r);
        $this->assertTrue(\App\Services\RaAppWeb::inside());
        $this->assertFalse(RaPluginCards::on($this->u['owner'])); $this->assertFalse(RaPluginCards::on($this->u['cashier']));
    }
}
