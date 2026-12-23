<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Customers\RaCustomerSources as Sources;
use App\Services\Platform\RaAuditTrail;
use App\Services\RaCustomerRecords;
use App\Services\RaSearchIndex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** All pages screen, a shop's own customer sources and Super Admin's activity log. */
final class RaAllPagesTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $other;
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        config(['ra_starter_menus.enabled' => true]);
        foreach (['shop' => 'sample', 'other' => 'other'] as $p => $slug) $this->$p = DB::table('ra_shops')->insertGetId(['name' => ucfirst($slug), 'slug' => $slug, 'contact_email' => "$slug@example.test", 'status' => 'approved', 'menu_style' => 'starter_retail', 'created_at' => now(), 'updated_at' => now()]);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['owner', 'manager', 'cashier', 'technician', 'super_admin'] as $role) {
            $this->u[$role] = User::query()->forceCreate(['name' => ucfirst($role), 'email' => "$role@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $role === 'super_admin' ? null : $this->shop]);
            if (in_array($role, ['manager', 'cashier', 'technician'], true)) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch, 'user_id' => $this->u[$role]->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->u['foreign'] = User::query()->forceCreate(['name' => 'Foreign', 'email' => 'foreign@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->other]);
    }

    private function on(?int $shop = null): void
    {
        DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $shop ?? $this->shop, 'feature' => 'all-pages'], ['enabled' => 1]);
        Sources::forget($shop ?? $this->shop);
    }

    private function as(string $who): self
    {
        $this->app['auth']->forgetGuards();
        return $this->actingAs($this->u[$who]);
    }

    public function test_it_is_off_until_the_shop_switches_it_on(): void
    {
        $this->as('owner')->get(route('ra.all-pages'))->assertForbidden();
        $this->as('owner')->get(route('ra.customer-sources'))->assertForbidden();
        $this->as('owner')->post(route('ra.customer-sources.add'), ['name' => 'Leaflet'])->assertForbidden();
        $this->assertSame(RaCustomerRecords::STAFF_SOURCES, Sources::choices($this->shop));
        $labels = array_column($this->as('owner')->getJson(route('ra.find_pages'))->json('items'), 'label');
        $this->assertNotContains('How customers find you', $labels);
    }

    public function test_every_role_gets_its_own_list_and_every_link_opens(): void
    {
        $this->on();
        $n = [];
        foreach (['owner', 'manager', 'cashier', 'technician'] as $role) {
            $html = $this->as($role)->get(route('ra.all-pages'))->assertOk()->getContent();
            $groups = RaSearchIndex::pages($this->u[$role], '/pos/all-pages');
            $n[$role] = $groups->sum(fn ($g) => count($g));
            foreach ($groups->flatten(1) as $i) {
                $this->assertStringContainsString('href="'.e($i['url']).'"', $html);
                $this->assertNull($i['state']);
                $code = $this->as($role)->get($i['url'])->baseResponse->getStatusCode();
                $this->assertLessThan(400, $code, "$role {$i['label']} {$i['url']}");
            }
        }
        $this->assertGreaterThan($n['cashier'], $n['owner']);
        $this->assertGreaterThan(20, $n['owner']);
        $this->as('super_admin')->get(route('ra.all-pages'))->assertForbidden();
    }

    public function test_super_admin_sees_every_admin_page_and_each_opens(): void
    {
        $bad = [];
        $this->as('super_admin')->get(route('ra.admin.all-pages'))->assertOk()->assertSee('Trade invoice drafts')->assertSee('Wholesale image review')->assertSee('Activity log')->assertSee('Domains (eNom)');
        foreach (RaSearchIndex::pages($this->u['super_admin'])->flatten(1) as $i) {
            $code = $this->as('super_admin')->get($i['url'])->baseResponse->getStatusCode();
            if ($code >= 400) $bad[] = "{$i['label']} $code ".parse_url($i['url'], PHP_URL_PATH);
        }
        $this->assertSame([], $bad);
        foreach (['owner', 'cashier'] as $r) foreach (['ra.admin.all-pages', 'ra.admin.activity'] as $n) $this->as($r)->get(route($n))->assertForbidden();
    }

    public function test_a_shop_changes_its_own_answers_and_old_customers_keep_theirs(): void
    {
        $this->on();
        $this->on($this->other);
        foreach (['cashier', 'technician'] as $r) $this->as($r)->post(route('ra.customer-sources.add'), ['name' => 'Leaflet'])->assertForbidden();
        $this->as('manager')->post(route('ra.customer-sources.add'), ['name' => ' Leaflet '])->assertRedirect();
        $this->assertSame('Leaflet', Sources::choices($this->shop)['own_1']);
        $this->as('owner')->post(route('ra.customer-sources.add'), ['name' => 'leaflet'])->assertSessionHasErrors('name');
        $this->as('owner')->post(route('ra.customer-sources.add'), ['name' => 'Website'])->assertSessionHasErrors('name');
        $this->as('owner')->post(route('ra.customer-sources.save', 'social'), ['name' => 'Facebook or Instagram', 'show' => 1])->assertRedirect();
        $this->as('owner')->post(route('ra.customer-sources.save', 'nope'), ['name' => 'X', 'show' => 1])->assertNotFound();
        // Another shop has the standard list and cannot touch this shop's answer.
        $this->assertSame(RaCustomerRecords::STAFF_SOURCES, Sources::choices($this->other));
        $this->as('foreign')->post(route('ra.customer-sources.save', 'own_1'), ['name' => 'Mine', 'show' => 1])->assertNotFound();

        $new = fn (string $name, string $src) => ['name' => $name, 'phone' => '0770090'.random_int(1000, 9999), 'customer_source' => $src];
        $this->as('owner')->get(route('ra.customers'))->assertOk()->assertSee('Leaflet')->assertSee('Facebook or Instagram');
        $this->as('owner')->post(route('ra.customers.create'), $new('Ann Sample', 'own_1'))->assertSessionHasNoErrors();
        $this->assertSame('own_1', DB::table('ra_customers')->where('name', 'Ann Sample')->value('first_source'));
        $this->as('foreign')->post(route('ra.customers.create'), $new('Bob Sample', 'own_1'))->assertSessionHasErrors('customer_source');

        $this->as('owner')->post(route('ra.customer-sources.save', 'own_1'), ['name' => 'Leaflet'])->assertRedirect(); // hide
        $this->assertArrayNotHasKey('own_1', Sources::choices($this->shop));
        $this->as('owner')->post(route('ra.customers.create'), $new('Cat Sample', 'own_1'))->assertSessionHasErrors('customer_source');
        $this->as('owner')->get(route('ra.customer-sources'))->assertOk()->assertSee('1 customer');
        $this->assertSame('Leaflet', RaCustomerRecords::sourceLabel('own_1', $this->shop));
        $this->as('owner')->get(route('ra.customers'))->assertOk();

        // Switched off: the standard answers come back and Ann's answer is still readable.
        DB::table('ra_feature_preferences')->where('ra_shop_id', $this->shop)->where('feature', 'all-pages')->update(['enabled' => 0]);
        Sources::forget($this->shop);
        $this->assertSame(RaCustomerRecords::STAFF_SOURCES, Sources::choices($this->shop));
        $this->assertSame('Leaflet', RaCustomerRecords::sourceLabel('own_1', $this->shop));
        $this->assertSame('Social media', RaCustomerRecords::sourceLabel('social', $this->shop));
        $this->assertSame('Unknown', RaCustomerRecords::sourceLabel('own_1', $this->other));
    }

    public function test_one_answer_always_stays_and_there_is_a_limit(): void
    {
        $this->on();
        foreach (array_keys(RaCustomerRecords::STAFF_SOURCES) as $i => $k) {
            $r = $this->as('owner')->post(route('ra.customer-sources.save', $k), ['name' => RaCustomerRecords::STAFF_SOURCES[$k]]);
            $i < 5 ? $r->assertSessionHasNoErrors() : $r->assertSessionHasErrors('name');
        }
        foreach (range(1, Sources::MAX_OWN) as $i) Sources::add($this->shop, "Own $i");
        $this->as('owner')->post(route('ra.customer-sources.add'), ['name' => 'One more'])->assertSessionHasErrors('name');
    }

    public function test_the_activity_log_filters_and_hides_private_details(): void
    {
        $log = fn (?int $shop, string $a, array $d, $at = null) => DB::table('ra_audit_logs')->insert(['actor_id' => $this->u['owner']->id, 'ra_shop_id' => $shop, 'action' => $a, 'details' => json_encode($d), 'created_at' => $at ?? now(), 'updated_at' => now()]);
        $log($this->shop, 'stock.adjusted', ['quantity' => 7, 'customer_email' => 'private@example.test', 'api_token' => 'sk-private', 'contact' => '07700900123', 'seen' => 'x@y.test', 'nested' => ['a' => 1]]);
        $log($this->other, 'repair.opened', ['stage' => 'booked']);
        $log(null, 'platform.flag_changed', ['flag' => 'keep']);
        $log($this->shop, 'stock.counted', ['quantity' => 3], now()->subDays(30));
        $page = fn (array $q = []) => $this->as('super_admin')->get(route('ra.admin.activity', $q))->assertOk();
        $page()->assertSee('Adjusted')->assertSee('Opened')->assertSee('Quantity: 7')->assertDontSee('Counted')->assertDontSee('private@example.test')->assertDontSee('sk-private')->assertDontSee('07700900123')->assertDontSee('x@y.test');
        $page(['shop' => $this->other])->assertSee('Opened')->assertDontSee('Adjusted');
        $page(['shop' => 'platform'])->assertSee('Flag changed')->assertDontSee('Opened');
        $page(['q' => 'stock adjusted'])->assertSee('Quantity: 7')->assertDontSee('Opened');
        $page(['person' => 'nobody'])->assertSee('Nothing recorded');
        $page(['from' => now()->subDays(40)->toDateString(), 'to' => now()->subDays(20)->toDateString()])->assertSee('Counted')->assertDontSee('Adjusted');
        $this->as('super_admin')->get(route('ra.admin.activity', ['shop' => "1 or 1"]))->assertSessionHasErrors('shop');
        $this->assertSame([], RaAuditTrail::details('not json'));
    }
}
