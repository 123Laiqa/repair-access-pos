<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaStorefrontThemes;
use App\Services\RaThemeShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** "Your website look" (owner request 26 Dec 2026): one design per shop, matched to its current website, shown only to that shop. */
class RaOwnLookThemesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_storefront_themes.enabled' => true, 'ra_storefront_themes.shop_enabled' => true, 'ra_storefront_themes.own_look_enabled' => true]);
    }

    /** Designs made before their shop had a POS (30 Dec 2026). */
    private const NEW = ['own-rose-lab', 'own-silver-neon', 'own-ember-navy', 'own-coral-bench'];

    private function owner(int $shop): User
    {
        DB::table('ra_shops')->insert(['id' => $shop, 'name' => "Sample $shop", 'slug' => "sample-$shop", 'contact_email' => "s$shop@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branches')->insert(['ra_shop_id' => $shop, 'name' => 'Sample High St', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        return User::query()->forceCreate(['name' => 'O', 'email' => "o$shop@look.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
    }

    private function looks(): array
    {
        return array_values(array_filter(RaStorefrontThemes::all(), fn ($t) => !empty($t['look'])));
    }

    public function test_there_is_one_complete_design_per_shop_and_none_while_the_switch_is_off(): void
    {
        $this->assertCount(23, $this->looks(), 'the four without a shop are hidden');
        $this->nameNewShops();
        $looks = $this->looks();
        $this->assertCount(27, $looks);
        $shops = array_merge(...array_column($looks, 'only_shops'));
        $this->assertCount(27, array_unique($shops));
        $kit = file_get_contents(resource_path('storefront-themes/_own-look.js'));
        foreach (['http://', 'https://', 'fetch(', 'localStorage', 'eval('] as $no) $this->assertStringNotContainsString($no, $kit);
        foreach (['RK.must()', 'RK.help()', 'RK.legal()', 'newsletterSection()'] as $need) $this->assertStringContainsString($need, $kit);
        foreach ($looks as $t) {
            $html = RaStorefrontThemes::template($t);
            $this->assertStringContainsString('const LOOK={', $html, $t['slug']);
            $this->assertStringContainsString('.o-finder{', $html, $t['slug']);
            $this->assertNotFalse(@getimagesize($t['dir'].'/thumb-desktop.jpg'), $t['slug']);
            $this->assertNotFalse(@getimagesize($t['dir'].'/thumb-mobile.jpg'), $t['slug']);
            // Public repository, and no claims a shop has not made in its POS: no web addresses, ratings, counts or finance offers.
            $own = file_get_contents($t['dir'].'/look.js');
            $this->assertDoesNotMatchRegularExpression('~https?:|www\.|\.co\.uk|klarna|walk.?in|\d+\+|\d,\d{3}|★|guarantee~i', $own, $t['slug']);
        }
        config(['ra_storefront_themes.own_look_enabled' => false]);
        $this->assertSame([], $this->looks());
    }

    /** Owner, 26 Dec 2026: every new design has the same menu, same items and same places. A design may only colour it. */
    public function test_every_design_keeps_the_standard_menu(): void
    {
        $standard = file_get_contents(resource_path('views/ra/website/dedicated-shop.html'));
        $this->assertSame(1, preg_match('/function header\(\)\{return `.*`\}/', $standard, $m));
        foreach (['class="topstrip"', 'class="maintabs"', 'Our store', 'Check status', 'My account', 'Basket', 'class="wrap navinner"', 'id="mega"'] as $part) $this->assertStringContainsString($part, $m[0]);
        $this->nameNewShops();
        $this->assertCount(27, $this->looks());
        foreach ($this->looks() as $t) {
            $html = RaStorefrontThemes::template($t);
            $this->assertStringContainsString($m[0], $html, $t['slug']);
            $this->assertSame(1, substr_count($html, 'function header()'), $t['slug'].' draws its own header');
            $this->assertDoesNotMatchRegularExpression('/\.(topstrip|headrow|maintabs|headtools|navrow|navinner|storehead|statushead)[^{}]*\{[^}]*(display|position|order|visibility)\s*:/', file_get_contents($t['dir'].'/skin.css'), $t['slug'].' moves or hides part of the menu');
        }
    }

    /** A shop that calls a type "Phone" or "iPads" fills the menu's own item instead of adding a second one beside an empty one. */
    public function test_a_shops_own_type_names_go_under_the_standard_menu_items(): void
    {
        $html = file_get_contents(resource_path('views/ra/website/dedicated-shop.html'));
        $this->assertSame(1, preg_match('/const SAME_CAT=.*?;\nconst standardCat=.*?;\n/s', $html, $m));
        $this->assertStringContainsString('item.cat=standardCat(item.channel,item.cat);', $html);
        $cases = [['repair', 'Phone', 'Mobile Phones'], ['repair', 'iPads', 'Tablets'], ['repair', 'Tablets and iPads', 'Tablets'], ['buy', 'Gaming Consoles', 'Gaming'],
            ['sell', 'mobile phones', 'Mobile Phones'], ['accessories', 'Phone Cases', 'Cases'], ['accessories', 'Cables & Adapters', 'Cables'],
            ['repair', 'Drones', 'Drones'], ['accessories', 'Stands & Mounts', 'Stands & Mounts'], ['repair', '', '']];
        $js = $m[0].'console.log(JSON.stringify('.json_encode($cases).'.map(c=>standardCat(c[0],c[1]))))';
        $node = trim((string) shell_exec('command -v node'));
        if ($node === '') $this->markTestSkipped('Node is not here.');
        $this->assertSame(array_column($cases, 2), json_decode((string) shell_exec($node.' -e '.escapeshellarg($js)), true));
    }

    public function test_only_the_shop_it_was_made_for_can_see_or_use_a_design(): void
    {
        $look = $this->looks()[0];
        $mine = $this->owner($look['only_shops'][0]);
        $other = $this->owner(9001);
        $path = "/pos/website/themes/{$look['slug']}/{$look['version']}";

        $cards = array_values(RaThemeShop::catalogue(true, (int) $mine->ra_shop_id));
        $this->assertSame($look['slug'], $cards[0]['slug'], 'the shop sees its own design first');
        $this->assertCount(1, array_filter($cards, fn ($c) => !empty($c['only_shops'])));
        $this->actingAs($mine)->get('/pos/website/themes')->assertOk()->assertSee('Your website look')->assertSee('Made for your shop.');
        $this->actingAs($mine)->get($path.'/thumb')->assertOk();
        $this->actingAs($mine)->get($path.'/preview')->assertOk()->assertSee('const LOOK=', false);

        $this->actingAs($other)->get('/pos/website/themes')->assertOk()->assertDontSee('Your website look');
        foreach (['/thumb', '/preview', '/use'] as $p) $this->actingAs($other)->get($path.$p)->assertNotFound();
        $this->actingAs($other)->post('/pos/website/themes/choose', ['theme' => $look['slug'], 'version' => $look['version']])->assertNotFound();
        $this->assertSame(0, DB::table('ra_shop_themes')->count());
        $this->get("/theme-demo/{$look['slug']}/{$look['version']}")->assertNotFound();

        // Even a row written by hand never puts it on another shop's website.
        config(['ra_storefront_themes.publish_enabled' => true]);
        foreach ([9001 => false, $look['only_shops'][0] => true] as $shop => $shown) {
            DB::table('ra_shop_themes')->insert(['ra_shop_id' => $shop, 'published_theme' => $look['slug'], 'published_version' => $look['version'], 'created_at' => now(), 'updated_at' => now()]);
            $this->assertSame($shown, RaStorefrontThemes::publishedTemplate($shop) !== null);
        }
    }

    public function test_super_admin_sees_which_shop_each_design_is_for(): void
    {
        $look = $this->looks()[0];
        $this->owner($look['only_shops'][0]);
        $admin = User::query()->forceCreate(['name' => 'A', 'email' => 'a@look.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'super_admin', 'ra_status' => 'active', 'ra_shop_id' => null]);
        $this->actingAs($admin)->get('/admin/theme-catalogue')->assertOk()->assertSee('Only for Sample '.$look['only_shops'][0]);
    }

    private function nameNewShops(): void
    {
        config(['ra_storefront_themes.own_look_shops' => 'own-rose-lab:9101, own-silver-neon:9102,own-ember-navy:9103,own-coral-bench:9104']);
    }

    public function test_a_design_made_before_its_shop_is_hidden_until_the_shop_is_named(): void
    {
        $slugs = fn () => array_column($this->looks(), 'slug');
        // A wrong, empty or doubled entry shows it to nobody, and never moves a design that already belongs to a shop.
        foreach (['', '0', 'own-rose-lab', 'own-rose-lab:0', 'own-rose-lab:x', 'own-rose-lab:9101:2', 'own-rose-lab:9101,own-rose-lab:9102', 'own-coral-beam:9101'] as $value) {
            config(['ra_storefront_themes.own_look_shops' => $value]);
            $this->assertSame([], array_values(array_intersect($slugs(), self::NEW)), $value);
        }
        foreach ($this->looks() as $t) $this->assertNotContains(9101, $t['only_shops'], $t['slug']);

        $mine = $this->owner(9101);
        $other = $this->owner(9102);
        $path = '/pos/website/themes/own-rose-lab/1.0.0';
        $this->actingAs($mine)->get($path.'/preview')->assertNotFound();
        config(['ra_storefront_themes.own_look_shops' => 'own-rose-lab:9101']);
        $this->assertSame(['own-rose-lab'], array_values(array_intersect($slugs(), self::NEW)));
        $this->actingAs($mine)->get('/pos/website/themes')->assertOk()->assertSee('Your website look');
        $this->actingAs($mine)->get($path.'/preview')->assertOk()->assertSee('const LOOK=', false);
        foreach (['/thumb', '/preview', '/use'] as $p) $this->actingAs($other)->get($path.$p)->assertNotFound();
        $this->actingAs($other)->post('/pos/website/themes/choose', ['theme' => 'own-rose-lab', 'version' => '1.0.0'])->assertNotFound();
        config(['ra_storefront_themes.own_look_enabled' => false]);
        $this->actingAs($mine)->get($path.'/preview')->assertNotFound();
    }

    /** Contact bar, stages, own pictures and social links are only in the designs that ask for them. */
    public function test_the_extra_sections_stay_out_of_the_first_designs(): void
    {
        $this->nameNewShops();
        $plus = file_get_contents(resource_path('storefront-themes/_own-look-plus.js'));
        foreach (['http://', 'fetch(', 'localStorage', 'eval('] as $no) $this->assertStringNotContainsString($no, $plus);
        foreach ($this->looks() as $t) {
            $new = in_array($t['slug'], self::NEW, true);
            $html = RaStorefrontThemes::template($t);
            $this->assertSame($new, str_contains($html, 'OL.links='), $t['slug']);
            $this->assertSame($new, str_contains($html, '.o-stages{'), $t['slug']);
            $css = RaThemeShop::css($t, ['logo_url' => 'https://example.test/logo.png', 'primary' => null, 'font' => 'theme']);
            $this->assertSame($new, str_contains($css, 'font-size:0'), $t['slug'].' wide logo');
            $this->assertStringNotContainsString('font-size:0', RaThemeShop::css($t, ['logo_url' => null, 'primary' => null, 'font' => 'theme']), 'without a logo the name stays');
        }
    }

    public function test_the_page_gets_only_the_links_the_shop_shows(): void
    {
        $this->nameNewShops();
        $mine = $this->owner(9101);
        DB::table('ra_shops')->where('id', 9101)->update(['whatsapp_url' => 'https://wa.me/441632960000']);
        foreach ([['facebook', 'https://facebook.com/sample', 1], ['instagram', 'https://instagram.com/hidden-sample', 0], ['tiktok', 'javascript:alert(1)', 1]] as [$c, $u, $v]) {
            DB::table('ra_shop_social_links')->insert(['ra_shop_id' => 9101, 'channel' => $c, 'url' => $u, 'visible' => $v, 'created_at' => now(), 'updated_at' => now()]);
        }
        $html = $this->actingAs($mine)->get('/pos/website/themes/own-rose-lab/1.0.0/preview')->assertOk()->getContent();
        $this->assertStringContainsString('facebook.com\/sample', $html);
        $this->assertStringContainsString('wa.me\/441632960000', $html);
        $this->assertStringNotContainsString('hidden-sample', $html);
        $this->assertStringNotContainsString('javascript:alert', $html);
        // A design without a place for them does not receive them.
        $old = array_values(array_filter($this->looks(), fn ($t) => empty($t['look_plus'])))[0];
        $older = $this->owner($old['only_shops'][0]);
        DB::table('ra_shop_social_links')->insert(['ra_shop_id' => $older->ra_shop_id, 'channel' => 'facebook', 'url' => 'https://facebook.com/older-sample', 'visible' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($older)->get("/pos/website/themes/{$old['slug']}/{$old['version']}/preview")->assertOk()->assertDontSee('older-sample', false);
    }
}
