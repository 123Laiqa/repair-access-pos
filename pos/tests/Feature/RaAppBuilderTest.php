<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaAppBuilder;
use App\Services\RaThemeShop;
use App\Services\RaWebsiteSections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RaAppBuilderTest extends TestCase
{
    use RefreshDatabase;

    private const POS = 'https://staff.example.test/pos/mobile-builder';

    private const MOBILE = 'https://testmobileapp.example.test/app-preview';

    private User $owner;

    private User $manager;

    private int $shop;

    private int $branch;

    private array $draft = ['kind' => 'retail', 'services' => ['repair', 'buy', 'sell', 'accessories'], 'theme' => 'match@1', 'colour' => '#134571', 'platforms' => ['Android', 'iOS'], 'rights' => 'on', 'notes' => 'Use a compact heading', 'base' => 0];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample Workshop', 'slug' => 'sample-workshop', 'contact_email' => 'shop@example.test', 'status' => 'approved']);
        $this->branch = DB::table('ra_branches')->insertGetId(['name' => 'Test branch', 'ra_shop_id' => $this->shop, 'is_active' => 1]);
        DB::table('ra_storefront_domains')->insert(['domain' => 'example.test', 'ra_shop_id' => $this->shop, 'default_branch_id' => $this->branch]);
        $user = fn ($role) => User::query()->forceCreate(['name' => 'Sample', 'email' => uniqid().'@example.test', 'password' => bcrypt(bin2hex(random_bytes(20))), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->owner = $user('owner');
        $this->manager = $user('manager');
        config(['ra_mobile_builder' => ['enabled' => true, 'shop' => $this->shop, 'branch' => $this->branch, 'reviewer' => $this->manager->id,
            'verified_domain' => 'example.test', 'staff_host' => 'staff.example.test', 'retail' => true, 'trade' => false]]);
        $this->actingAs($this->owner);
    }

    private function capture(string $name, $response): void
    {
        if ($dir = getenv('RA_BUILDER_TEST_DIR')) {
            file_put_contents($dir.'/'.$name.'.html', $response->getContent());
        }
    }

    private function bindHost(): void
    {
        $this->post(self::POS.'/request', ['host' => 'testmobileapp.example.test', 'confirm' => 'on'])->assertRedirect();
        $this->assertDatabaseCount('ra_app_bindings', 1);
        config(['ra_mobile_builder.binding' => DB::table('ra_app_bindings')->value('id')]);
    }

    private function assignManager(): void
    {
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $this->manager->id]);
    }

    private function transition(string $status, int $id = 1)
    {
        return $this->post(self::POS.'/review', compact('status', 'id') + ['kind' => 'retail', 'confirm' => 'on', 'note' => 'Checked sample']);
    }

    public function test_private_preview_and_owner_confirmation(): void
    {
        config(['ra_portals.enabled' => true, 'ra_portals.staff_host' => 'staff.example.test', 'ra_portals.operator_host' => 'operator.example.test']);
        $this->get(self::POS)->assertOk()->assertSee('Match my website')->assertSee('Request preview setup');
        $this->post(self::POS.'/draft', $this->draft)->assertStatus(409);
        $this->bindHost();
        $this->post(self::POS.'/draft', $this->draft)->assertRedirect();
        $page = $this->get(self::POS)->assertOk()->assertSee('Submit App for Review');
        $this->capture('desktop', $page);
        $launch = $this->post(self::POS.'/launch', ['kind' => 'retail', 'id' => 1])->assertStatus(303);
        $url = $launch->headers->get('Location');
        $this->assertStringStartsWith(self::MOBILE.'#', $url);
        $code = parse_url($url, PHP_URL_FRAGMENT);
        auth()->logout();
        $this->get(self::MOBILE)->assertOk()->assertDontSee('Sample Workshop');
        $this->post('https://testmobileapp.example.test.attacker.test/app-preview', compact('code'))->assertNotFound();
        $this->post('http://testmobileapp.example.test/app-preview', compact('code'))->assertNotFound();
        $mobile = $this->post(self::MOBILE, compact('code'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('Submit App for Review')->assertSee('Sample Workshop');
        $this->capture('mobile', $mobile);
        $this->post(self::MOBILE, compact('code'))->assertForbidden();
        $this->postJson(self::POS.'/review')->assertUnauthorized();
        $this->actingAs($this->owner)->get(self::POS.'?kind=retail&confirm=1')->assertOk()->assertSee('Submit App for Review')->assertDontSee('Save new version');
        $this->get(self::POS.'?kind=retail&confirm=2')->assertStatus(409);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_queue_scope_idempotency_and_version_approval(): void
    {
        $this->bindHost();
        $this->post(self::POS.'/draft', $this->draft)->assertRedirect();
        $this->transition('submitted')->assertRedirect();
        $this->transition('submitted')->assertRedirect();
        $this->assertDatabaseCount('ra_app_events', 2);
        $this->transition('in review')->assertForbidden();
        $this->actingAs($this->manager)->get(self::POS)->assertForbidden();
        $this->assignManager();
        $this->get(self::POS)->assertOk()->assertSee('Use a compact heading')->assertSee('Developer request app-');
        $this->transition('in review')->assertRedirect();
        $this->transition('preview ready')->assertRedirect();
        $this->transition('approved')->assertForbidden();
        $this->actingAs($this->owner);
        $this->transition('changes requested')->assertRedirect();
        $this->post(self::POS.'/draft', ['base' => 1, 'theme' => 'studio@1'] + $this->draft)->assertRedirect();
        $this->transition('approved')->assertStatus(409);
        $this->transition('submitted', 2)->assertRedirect();
        $this->actingAs($this->manager);
        $this->transition('in review', 2)->assertRedirect();
        $this->transition('preview ready', 2)->assertRedirect();
        $this->actingAs($this->owner);
        $this->transition('approved', 2)->assertRedirect();
        $this->assertDatabaseHas('ra_app_events', ['revision' => 2, 'status' => 'approved', 'actor' => $this->owner->id]);
        $this->assertDatabaseMissing('ra_app_events', ['revision' => 1, 'status' => 'approved']);
    }

    public function test_pilot_host_branch_and_rollback(): void
    {
        $this->bindHost();
        $this->get('https://testmobileapp.example.test/pos/mobile-builder')->assertNotFound();
        $this->get('https://staff.example.test/app-preview')->assertNotFound();
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other', 'contact_email' => 'other@example.test', 'status' => 'approved']);
        $this->actingAs(User::query()->forceCreate(['name' => 'Sample', 'email' => uniqid().'@example.test', 'password' => bcrypt(bin2hex(random_bytes(20))), 'ra_role' => 'owner', 'ra_shop_id' => $other, 'ra_status' => 'active']))->get(self::POS)->assertForbidden();
        $this->actingAs($this->owner);
        $otherBranch = DB::table('ra_branches')->insertGetId(['name' => 'Other', 'ra_shop_id' => $this->shop, 'is_active' => 1]);
        $this->withSession(['ra_active_branch_id' => $otherBranch])->get(self::POS)->assertForbidden();
        $this->withSession(['ra_active_branch_id' => $this->branch]);
        DB::table('ra_storefront_domains')->update(['ra_shop_id' => $other]);
        $this->get(self::POS)->assertForbidden();
        config(['ra_mobile_builder.enabled' => false]);
        $this->get(self::POS)->assertNotFound();
        $this->get(self::MOBILE)->assertNotFound();
    }

    public function test_trade_and_disabled_services(): void
    {
        $this->bindHost();
        $trade = ['kind' => 'trade', 'theme' => 'bench@1', 'services' => ['parts', 'bulk', 'history']] + $this->draft;
        $this->postJson(self::POS.'/draft', $trade)->assertUnprocessable();
        config(['ra_mobile_builder.trade' => true, 'ra_trade_website.enabled' => true, 'ra_trade_website.bulk_enabled' => true, 'ra_trade_website.accounts_enabled' => true, 'ra_trade_website.parts_section_enabled' => true]);
        RaWebsiteSections::set($this->shop, 'parts', true);
        $this->postJson(self::POS.'/draft', $trade)->assertRedirect();
        $tradePage = $this->get(self::POS.'?kind=trade')->assertOk()->assertSee('Parts desk');
        $this->capture('trade', $tradePage);
        $url = $this->post(self::POS.'/launch', ['kind' => 'trade', 'id' => 1])->assertStatus(303)->headers->get('Location');
        $this->capture('parts', $this->post(self::MOBILE, ['code' => parse_url($url, PHP_URL_FRAGMENT)])->assertOk());
        config(['ra_trade_website.accounts_enabled' => false]);
        $this->post(self::POS.'/launch', ['kind' => 'trade', 'id' => 1])->assertStatus(409);
        RaWebsiteSections::set($this->shop, 'sell', false);
        $this->postJson(self::POS.'/draft', $this->draft)->assertUnprocessable();
    }

    public function test_snapshot_replay_expiry_and_staging_only(): void
    {
        $this->bindHost();
        DB::table('ra_theme_sites')->insert(['ra_shop_id' => $this->shop, 'theme_slug' => 'sample', 'version' => '1', 'subdomain' => 'sample',
            'created_by' => $this->owner->id, 'live_domain' => 'example.test', 'live_branding' => json_encode(['primary' => '#134571', 'font' => 'georgia'])]);
        $this->post(self::POS.'/draft', $this->draft)->assertRedirect();
        DB::table('ra_theme_sites')->update(['live_branding' => null]);
        $data = json_decode(DB::table('ra_app_revisions')->value('snapshot'), true);
        $this->assertStringContainsString('Georgia', $data['brand']['font']);
        $this->assertSame('match@1', $data['theme']);
        $url = $this->post(self::POS.'/launch', ['kind' => 'retail', 'id' => 1])->headers->get('Location');
        $this->travel(91)->seconds();
        $this->post(self::MOBILE, ['code' => parse_url($url, PHP_URL_FRAGMENT)])->assertForbidden();
        $this->post(self::POS.'/draft', $this->draft)->assertStatus(409);
        config(['ra_mobile_builder.binding' => 'different']);
        $this->transition('submitted')->assertStatus(409);
        config(['ra_mobile_builder.shop' => '1,2']);
        $this->get(self::POS)->assertNotFound();
        config(['ra_mobile_builder.shop' => $this->shop]);
        $env = app()['env'];
        try {
            app()['env'] = 'production';
            $this->get(self::POS)->assertNotFound();
        } finally {
            app()['env'] = $env;
        }
    }

    public function test_migration_reverses_only_builder_tables(): void
    {
        $this->bindHost();
        $migration = require database_path('migrations/2027_01_01_151000_mobile_builder.php');
        $migration->down();
        foreach (['ra_app_bindings', 'ra_app_revisions', 'ra_app_events'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertDatabaseHas('ra_storefront_domains', ['domain' => 'example.test', 'ra_shop_id' => $this->shop]);
        $migration->up();
    }

    public function test_concepts_persist_layout_and_reject_cross_mode_shortcuts(): void
    {
        $this->bindHost();
        $draft = ['theme' => 'care@2', 'services' => ['test', 'repair'], 'bottom' => ['repair', 'test']] + $this->draft;
        $this->postJson(self::POS.'/draft', $draft)->assertUnprocessable();
        config(['ra_mobile_builder.concepts' => true, 'ra_mobile_builder.trade' => true,
            'ra_trade_website.enabled' => true, 'ra_trade_website.bulk_enabled' => true,
            'ra_trade_website.accounts_enabled' => true, 'ra_trade_website.parts_section_enabled' => true]);
        RaWebsiteSections::set($this->shop, 'parts', true);
        $this->get(self::POS)->assertOk()->assertSee('Pocket Care')->assertSee('Test My Phone');
        $this->postJson(self::POS.'/draft', ['bottom' => ['parts']] + $draft)->assertUnprocessable();
        $this->postJson(self::POS.'/draft', ['bottom' => ['test', 'test']] + $draft)->assertUnprocessable();
        $this->postJson(self::POS.'/draft', ['kind' => 'trade', 'theme' => 'supply@2'] + $draft)->assertUnprocessable();
        $this->postJson(self::POS.'/draft', $draft)->assertRedirect();
        $payload = json_decode(DB::table('ra_app_revisions')->value('snapshot'), true);
        $this->assertSame(['repair', 'test'], $payload['bottom']);
        $this->assertSame(['test', 'repair'], $payload['services']);
        $url = $this->post(self::POS.'/launch', ['kind' => 'retail', 'id' => 1])->assertStatus(303)->headers->get('Location');
        $this->capture('saved', $this->post(self::MOBILE, ['code' => parse_url($url, PHP_URL_FRAGMENT)])->assertOk()->assertSee('Submit App for Review'));
        $this->capture('studio', $this->get(self::POS)->assertOk());
        $this->postJson(self::POS.'/draft', ['base' => 1, 'services' => ['repair'], 'bottom' => []] + $draft)->assertRedirect();
        $this->assertSame(['repair'], json_decode(DB::table('ra_app_revisions')->find(2)->snapshot, true)['services']);
        $builder = new RaAppBuilder($this->owner, $this->shop, $this->branch);
        $this->capture('concepts', response()->view('ra.mobile-builder.demo', [
            'brand' => ['name' => 'Field & Loop', 'font' => 'system-ui', 'colour' => '#2347b3', 'logo' => null],
            'choices' => ['retail' => $builder->services('retail'), 'trade' => $builder->services('trade')],
            'catalogue' => RaAppBuilder::CONCEPTS, 'items' => RaThemeShop::sampleItems(true), 'data' => null,
        ]));
    }
}
