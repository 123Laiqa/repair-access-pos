<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentPro\EvaVoice;
use App\Services\Spt\RaSptDashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Http};
use Tests\TestCase;

/** Eva and a shop's own old dashboard (owner, 26 Dec 2026): practised on made-up records first, and never told to other shops. */
class RaEvaOldDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $test; private User $real; private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        [$this->test, $this->real, $this->other] = [$this->owner('test'), $this->owner('real'), $this->owner('other')];
        $all = implode(',', [$this->test->ra_shop_id, $this->real->ra_shop_id, $this->other->ra_shop_id]);
        config(['ra_spt.enabled' => true, 'ra_spt.writes_enabled' => true, 'ra_spt.shop_ids' => [(string) $this->real->ra_shop_id], 'ra_spt.sample_shop_ids' => [(string) $this->test->ra_shop_id, (string) $this->real->ra_shop_id],
            'ra_agent_pro.enabled' => true, 'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => $all, 'ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => $all, 'ra_eva_hands.shops' => $all]);
    }

    private function owner(string $n): User
    {
        $shop = RaShop::create(['name' => "Sample $n", 'slug' => "old-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::forceCreate(['name' => "Sample $n", 'email' => "$n-owner@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => 'owner', 'ra_status' => 'active']);
    }

    public function test_the_practice_copy_has_every_page_saves_stock_and_never_calls_out(): void
    {
        $base = '/pos/app-management/spt';
        $this->actingAs($this->test)->get($base)->assertOk()->assertSee('Practice copy');
        foreach (array_keys(RaSptDashboard::PAGES) as $p) if ($p !== 'dashboard') $this->get("$base/$p")->assertOk()->assertSee('Practice copy');
        $html = $this->get("$base/products?q=iPhone+14+battery")->assertOk()->assertSee('iPhone 14 Battery')->assertDontSee('iPhone 13 Battery')->getContent();
        $this->assertSame(1, preg_match('#do/product-edit/([a-f0-9]{24})#', $html, $m));
        $this->assertSame(1, preg_match('/name="version" value="([^"]+)"/', $html, $v));
        $edit = ['name' => 'iPhone 14 Battery', 'sku' => 'SAMPLE-104', 'active' => '1', 'version' => $v[1], 'stock' => '45'];
        $this->post("$base/do/product-edit/{$m[1]}", $edit)->assertSessionHas('spt_ok');
        $this->get("$base/products?q=iPhone+14+battery")->assertSee('value="45"', false);
        $this->travel(2)->seconds();
        // A page opened before the change can't write over it.
        $this->post("$base/do/product-edit/{$m[1]}", ['stock' => '3'] + $edit)->assertSessionHas('spt_error');
        // The steps that only make sense with the real service are not there.
        foreach (['sync', 'copy-to-pos', 'website'] as $p) $this->get("$base/$p")->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_the_practice_copy_is_for_the_named_shop_and_never_replaces_the_real_one(): void
    {
        $this->assertFalse(RaSptDashboard::practice((int) $this->real->ra_shop_id));
        $this->assertTrue(RaSptDashboard::opens((int) $this->real->ra_shop_id));
        $this->actingAs($this->test)->get('/pos/app-management/spt/products')->assertOk();
        $this->actingAs($this->real)->get('/pos/app-management/spt/products')->assertOk()->assertDontSee('Practice copy')->assertDontSee('SAMPLE-1');
        $this->actingAs($this->other)->get('/pos/app-management/spt/products')->assertNotFound();
        config(['ra_spt.sample_shop_ids' => []]);
        $this->actingAs($this->test)->get('/pos/app-management/spt/products')->assertNotFound();
        $this->assertSame([], (require base_path('config/ra_spt.php'))['sample_shop_ids']);
    }

    public function test_eva_knows_it_only_where_the_shop_has_it(): void
    {
        $said = fn (User $u) => json_encode(EvaVoice::setup($u, 'x', 'live'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        foreach ([$this->test, $this->real] as $u) {
            $this->assertSame('/pos/app-management/spt/products?q=', EvaVoice::pages($u)['Old dashboard: Products']['find']);
            foreach (["This shop's old dashboard", 'Old dashboard: Products', 'What is the new total?'] as $t) $this->assertStringContainsString($t, $said($u));
        }
        $this->assertSame([], preg_grep('/^Old dashboard/', array_keys(EvaVoice::pages($this->other))));
        $this->assertStringNotContainsString('old dashboard', strtolower(str_replace('price pages and Old dashboard pages', '', $said($this->other))));
        $cashier = User::forceCreate(['name' => 'Sample till', 'email' => 'till@example.test', 'password' => bcrypt('x'), 'ra_shop_id' => $this->test->ra_shop_id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->assertSame([], preg_grep('/^Old dashboard/', array_keys(EvaVoice::pages($cashier))));
        // With the real shop's switch off she has no hands there, so she is not told how to change it.
        config(['ra_eva_hands.shops' => (string) $this->test->ra_shop_id]);
        $this->assertStringNotContainsString('What is the new total?', $said($this->real));
    }

    public function test_messages_deleting_and_adding_products_are_the_persons_own(): void
    {
        $hit = fn (string $list, string $path) => (bool) array_filter(config("ra_eva_hands.$list"), fn ($x) => preg_match('#^'.$x.'$#', $path));
        $id = str_repeat('a', 24); $do = '/pos/app-management/spt/do';
        foreach (["$do/product-save", "$do/product-delete/$id", "$do/brand-delete/$id", "$do/broadcast", "$do/reorder", "$do/customer-status/$id", "$do/device-reject/$id", '/pos/app-management/spt/sync/now'] as $p) $this->assertTrue($hit('person_only', $p), $p);
        foreach (["$do/product-edit/$id", "$do/product-save/$id", "$do/price-set/$id", "$do/order-status/$id"] as $p) { $this->assertFalse($hit('person_only', $p), $p); $this->assertFalse($hit('routine', $p), $p); }
        // The boxes that tell app users are marked, so her tools leave them alone. App prices are the one exception (owner, 26 Dec
        // 14:20Z): that box is ticked with the person's spoken yes, and only on the price form.
        $html = $this->actingAs($this->test)->get('/pos/app-management/spt/product-pricing')->assertOk()->getContent();
        $this->assertStringContainsString('name="confirm" data-agreed', $html); $this->assertSame(1, substr_count((string) file_get_contents(resource_path('views/ra/spt/_page.blade.php')), 'name="confirm" data-agreed'));
        foreach (['_page', '_crud'] as $v) $this->assertSame(0, preg_match('/name="confirm(_name)?"(?! data-(person|agreed))/', (string) file_get_contents(resource_path("views/ra/spt/$v.blade.php"))));
    }
}
