<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** Owner, 22 Dec call: "Find a page" must show everything related to what is typed, including plugins, and take you there. */
final class RaFindPagesTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        config(['ra_starter_menus.enabled' => true, 'ra_platform_tools.features_catalogue' => true]);
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample', 'slug' => 'sample', 'contact_email' => 's@example.test', 'status' => 'approved', 'menu_style' => 'starter_retail', 'created_at' => now(), 'updated_at' => now()]);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['owner', 'manager', 'cashier', 'technician'] as $role) {
            $this->u[$role] = User::query()->forceCreate(['name' => ucfirst($role), 'email' => "$role@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
            if ($role !== 'owner') DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch, 'user_id' => $this->u[$role]->id, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function everythingOn(): void
    {
        foreach (glob(config_path('ra_*.php')) as $f) {
            $name = basename($f, '.php');
            foreach (['enabled', 'available', 'accounts_enabled', 'plans', 'ads_sample', 'promos', 'posts', 'stock_wizard', 'repair_price_grid', 'features_catalogue', 'integrations_directory', 'reviews_enabled',
                'imei_checks_enabled', 'woocommerce_enabled', 'google_ads.enabled', 'social.enabled', 'design.enabled', 'sms_enabled'] as $k)
                if (config("$name.$k") === false) config(["$name.$k" => true]);
        }
        // These change who may open the whole POS, not one page.
        foreach (['ra_portals.enabled', 'ra_identity.enabled'] as $k) config([$k => false]);
        foreach (array_keys(RaShopFeatures::DEFINITIONS) as $k) {
            DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->shop, 'feature' => $k, 'enabled' => 1]);
            DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => $k]);
        }
    }

    private function list(User $u): array
    {
        $this->app['auth']->forgetGuards();
        return $this->actingAs($u)->getJson(route('ra.find_pages'))->assertOk()->json('items');
    }

    private function deadLinks(): array
    {
        $bad = [];
        foreach ($this->u as $role => $u) foreach ($this->list($u) as $i) {
            $this->app['auth']->forgetGuards();
            $r = $this->actingAs($u)->get($i['url']);
            $code = $r->baseResponse->getStatusCode();
            if ($code >= 400) $bad[] = "$role {$i['label']} $code ".parse_url($i['url'], PHP_URL_PATH);
        }
        return $bad;
    }

    public function test_every_result_opens_for_the_person_who_sees_it_as_shops_are_today(): void
    {
        $this->assertSame([], $this->deadLinks());
    }

    public function test_every_result_opens_with_everything_switched_on(): void
    {
        $this->everythingOn();
        $this->assertSame([], $this->deadLinks());
    }

    public function test_google_brings_up_pages_and_plugins_with_their_state(): void
    {
        $items = collect($this->actingAs($this->u['owner'])->getJson(route('ra.find_pages'))->assertOk()->json('items'));
        $google = $items->filter(fn ($i) => str_contains(mb_strtolower($i['label']), 'google'));
        foreach (['Google reviews', 'Google Calendar', 'Google Drive and Sheets', 'Google listing for each branch'] as $l) $this->assertNotNull($google->firstWhere('label', $l), $l);
        $drive = $google->firstWhere('label', 'Google Drive and Sheets');
        $this->assertSame('Coming soon', $drive['state']);
        $this->assertStringContainsString('find=Google', $drive['url']);
        $this->get($drive['url'])->assertOk()->assertSee('<h3>Google Drive and Sheets</h3>', false);
        // A feature that is off is still found, with its state.
        $this->assertSame('Off', $items->filter(fn ($i) => $i['label'] === 'Gift cards' && $i['state'])->first()['state']);
        foreach (['manager', 'cashier', 'technician'] as $role)
            $this->assertCount(0, array_filter($this->list($this->u[$role]), fn ($i) => str_starts_with($i['where'], 'Plugin') || str_starts_with($i['where'], 'App')));
    }

    public function test_it_needs_a_sign_in(): void
    {
        $this->getJson(route('ra.find_pages'))->assertUnauthorized();
    }
}
