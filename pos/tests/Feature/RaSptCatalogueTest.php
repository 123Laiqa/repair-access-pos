<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Old dashboard catalogue: paging, brand > device > model filters, add/edit/delete and drag-to-reorder through SPT's API. Synthetic data only. */
class RaSptCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $cashier; private int $spt; private array $models = []; private array $brands = []; private bool $sptIgnoresOrder = false; private int $pageSize = 0;
    private const B1 = 'b00000000000000000000001', B2 = 'b00000000000000000000002', D1 = 'd00000000000000000000001', D2 = 'd00000000000000000000002', D3 = 'd00000000000000000000003';

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->spt = DB::table('ra_shops')->insertGetId(['name' => 'Sample SPT', 'slug' => 'sample-spt', 'contact_email' => 'spt@example.test', 'status' => 'approved'] + $now);
        $user = fn ($n, $role) => User::query()->forceCreate(['name' => $n, 'email' => "$n@example.test", 'password' => bcrypt('x'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $this->spt]);
        $this->owner = $user('catowner', 'owner');
        $this->cashier = $user('catcashier', 'cashier');
        config(['ra_spt.enabled' => true, 'ra_spt.writes_enabled' => true, 'ra_spt.shop_ids' => [$this->spt], 'ra_spt.base_url' => 'https://spt-api.example.test/api',
            'ra_spt.token' => 'synthetic-token', 'ra_spt.cache_seconds' => 0, 'ra_identity.mfa_enforce' => false]);
        $brand = fn ($id, $n) => ['_id' => $id, 'name' => $n];
        $models = &$this->models;
        // 25 phone models for Apple > iPhone (listed in reverse order to prove SPT's order is used), 3 for Apple > iPad, 2 for Samsung > Galaxy.
        for ($i = 1; $i <= 25; $i++) $models[] = ['_id' => sprintf('a%023d', $i), 'name' => "iPhone Sample $i", 'order' => 26 - $i, 'categories' => ['Display', 'Parts'], 'isActive' => true, 'brand' => $brand(self::B1, 'Apple'), 'device' => ['_id' => self::D1, 'name' => 'iPhone']];
        for ($i = 1; $i <= 3; $i++) $models[] = ['_id' => sprintf('c%023d', $i), 'name' => "iPad Sample $i", 'order' => $i, 'categories' => ['Parts'], 'brand' => $brand(self::B1, 'Apple'), 'device' => ['_id' => self::D2, 'name' => 'iPad']];
        for ($i = 1; $i <= 2; $i++) $models[] = ['_id' => sprintf('e%023d', $i), 'name' => "Galaxy Sample $i", 'order' => $i, 'categories' => ['Parts'], 'brand' => $brand(self::B2, 'Samsung'), 'device' => ['_id' => self::D3, 'name' => 'Galaxy']];
        $this->brands = [['_id' => self::B2, 'name' => 'Samsung', 'order' => 2, 'categories' => ['Parts']], ['_id' => self::B1, 'name' => 'Apple', 'order' => 1, 'categories' => ['Display', 'Parts']]];
        // A stateful fake: SPT's reorder sets order = position + 1, as SPT's controllers do.
        $apply = function (array &$rows, array $ids) { if ($this->sptIgnoresOrder) return; foreach ($rows as &$r) { $p = array_search($r['_id'], $ids, true); if ($p !== false) $r['order'] = $p + 1; } };
        Http::fake([
            'spt-api.example.test/api/models/reorder' => function (HttpRequest $r) use ($apply) { $apply($this->models, $r['orderedIds']); return Http::response(['success' => true]); },
            'spt-api.example.test/api/brands/reorder' => function (HttpRequest $r) use ($apply) { $apply($this->brands, $r['orderedIds']); return Http::response(['success' => true]); },
            'spt-api.example.test/api/models/'.sprintf('a%023d', 1) => Http::response(['success' => true, 'data' => $models[0]]),
            'spt-api.example.test/api/models*' => function (HttpRequest $r) {
                if (!$this->pageSize) return Http::response(['success' => true, 'data' => $this->models]);
                // Like live SPT's /models: one page per answer with a pagination block.
                parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
                $page = (int) ($q['page'] ?? 1); $size = (int) ($q['limit'] ?? $this->pageSize);
                return Http::response(['success' => true, 'data' => array_slice($this->models, ($page - 1) * $size, $size), 'pagination' => ['total' => count($this->models), 'page' => $page, 'pages' => (int) ceil(count($this->models) / $size)]]);
            },
            'spt-api.example.test/api/devices' => Http::response(['success' => true, 'data' => [['_id' => self::D1, 'name' => 'iPhone', 'brand' => $brand(self::B1, 'Apple'), 'order' => 1], ['_id' => self::D2, 'name' => 'iPad', 'brand' => $brand(self::B1, 'Apple'), 'order' => 2], ['_id' => self::D3, 'name' => 'Galaxy', 'brand' => $brand(self::B2, 'Samsung'), 'order' => 1]]]),
            'spt-api.example.test/api/brands/'.self::B1 => Http::response(['success' => true, 'data' => ['_id' => self::B1, 'name' => 'Apple']]),
            'spt-api.example.test/api/brands' => fn () => Http::response(['success' => true, 'data' => $this->brands]),
            'spt-api.example.test/api/products' => Http::response(['success' => true, 'data' => []]),
        ]);
    }

    public function test_page_two_opens_and_keeps_the_filters(): void
    {
        $r = $this->actingAs($this->owner)->get(route('ra.spt.page', 'models'))->assertOk()->assertSee('Models Management')->assertSee('Showing 1 to 10 of 30 models');
        $r->assertSee(route('ra.spt.page', ['models', 'page' => 2]), false);
        $this->actingAs($this->owner)->get(route('ra.spt.page', ['models', 'page' => 2]))->assertOk()->assertSee('Showing 11 to 20 of 30 models');
        $this->actingAs($this->owner)->get('/pos/app-management/spt/brands?page=2&q=a')->assertOk();
    }

    public function test_brand_then_device_filter_and_full_group_with_drag_handles(): void
    {
        // Apple: only Apple's devices are offered, and no Samsung models are listed.
        $r = $this->actingAs($this->owner)->get(route('ra.spt.page', ['models', 'brand' => self::B1]))->assertOk()->assertDontSee('Galaxy Sample 1')->assertSee('within each device')
            ->assertSee('data-group="'.self::D1.'"', false)->assertSee('data-group="'.self::D2.'"', false);
        $filter = substr($r->getContent(), strpos($r->getContent(), 'name="device"'), 600);
        $this->assertStringContainsString(self::D2, $filter);
        $this->assertStringNotContainsString(self::D3, $filter);
        // Apple > iPhone: the whole device on one page, in SPT's order, draggable.
        $r = $this->actingAs($this->owner)->get(route('ra.spt.page', ['models', 'brand' => self::B1, 'device' => self::D1]))->assertOk()
            ->assertDontSee('iPad Sample 1')->assertSee('Showing 1 to 25 of 25 models')->assertSee('data-spt-sortable', false)->assertSee('data-group="'.self::D1.'"', false);
        $r->assertSeeInOrder(['iPhone Sample 25', 'iPhone Sample 1']);
        // A device left over from another brand is dropped.
        $this->actingAs($this->owner)->get(route('ra.spt.page', ['models', 'brand' => self::B2, 'device' => self::D1]))->assertOk()->assertDontSee('iPhone Sample 1')->assertSee('Galaxy Sample 1');
        // Searching switches drag and drop off.
        $this->actingAs($this->owner)->get(route('ra.spt.page', ['models', 'brand' => self::B1, 'device' => self::D1, 'q' => 'Sample 2']))->assertOk()->assertDontSee('data-spt-sortable data-kind', false)->assertSee('Drag and drop is off while searching');
        // No filter at all: models are still draggable, each within its own device, with paging kept.
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'models'))->assertOk()->assertSee('data-spt-sortable data-kind="model"', false)
            ->assertSee('Showing 1 to 10 of 30 models')->assertSee('data-group="'.self::D3.'"', false);
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'devices'))->assertOk()->assertSee('data-spt-sortable data-kind="device"', false)->assertSee('within each brand');
        // Brands are always draggable (no search), in SPT's order.
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'brands'))->assertOk()->assertSee('data-spt-sortable', false)->assertSeeInOrder(['Apple', 'Samsung'])->assertSee('Add Brand');
    }

    public function test_reorder_sends_the_whole_group_to_spt(): void
    {
        $a = fn ($i) => sprintf('a%023d', $i);
        // Only the first three rows of the device are on the page (SPT order 25, 24, 23); moving the third to the top
        // keeps every other row of the device in its place.
        $this->actingAs($this->owner)->postJson(route('ra.spt.do', 'reorder'), ['kind' => 'model', 'group' => self::D1, 'ids' => [$a(23), $a(25), $a(24)]])
            ->assertOk()->assertJson(['ok' => true, 'message' => 'New order saved in SPT.']);
        $expected = array_merge([$a(23), $a(25), $a(24)], array_map($a, range(22, 1)));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/models/reorder') && $r['deviceId'] === self::D1 && $r['orderedIds'] === $expected);
        // After a refresh the new order is what the page shows.
        $this->actingAs($this->owner)->get(route('ra.spt.page', ['models', 'brand' => self::B1, 'device' => self::D1]))->assertSeeInOrder(['iPhone Sample 23<', 'iPhone Sample 25<', 'iPhone Sample 24<', 'iPhone Sample 22<', 'iPhone Sample 1<'], false);

        $this->actingAs($this->owner)->postJson(route('ra.spt.do', 'reorder'), ['kind' => 'brand', 'group' => '', 'ids' => [self::B2, self::B1]])->assertOk()->assertJson(['ok' => true]);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/brands/reorder') && $r['orderedIds'] === [self::B2, self::B1] && !isset($r['brandId']));
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'brands'))->assertSeeInOrder(['Samsung', 'Apple']);

        // SPT says OK but keeps the old order: the shop is told it was not saved.
        $this->sptIgnoresOrder = true;
        $this->actingAs($this->owner)->postJson(route('ra.spt.do', 'reorder'), ['kind' => 'brand', 'ids' => [self::B1, self::B2]])->assertStatus(422)
            ->assertJson(['message' => 'SPT answered but did not keep the new order. Nothing was changed.']);
        $this->sptIgnoresOrder = false;

        $this->actingAs($this->owner)->postJson(route('ra.spt.do', 'reorder'), ['kind' => 'model', 'ids' => [$a(2), $a(1)]])->assertStatus(422);
        $this->actingAs($this->owner)->postJson(route('ra.spt.do', 'reorder'), ['kind' => 'model', 'group' => self::D1, 'ids' => ['not-an-id', $a(2)]])->assertStatus(422);
        // A model from another device can't be slipped into this device's order.
        $this->actingAs($this->owner)->postJson(route('ra.spt.do', 'reorder'), ['kind' => 'model', 'group' => self::D1, 'ids' => [$a(2), sprintf('e%023d', 1)]])->assertStatus(422);
        $this->assertSame(2, DB::table('ra_audit_logs')->where('action', 'like', 'spt.%-reorder')->where('details', 'like', '%"ok":true%')->count());
    }

    public function test_a_paged_spt_list_is_read_in_full(): void
    {
        $this->pageSize = 12;
        $this->actingAs($this->owner)->get(route('ra.spt.page', ['models', 'brand' => self::B2]))->assertOk()->assertSee('Galaxy Sample 2')->assertSee('Showing 1 to 2 of 2 models');
        $this->actingAs($this->owner)->get(route('ra.spt.page', ['models', 'brand' => self::B1, 'device' => self::D1]))->assertOk()->assertSee('Showing 1 to 25 of 25 models');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/api/models?') && str_contains($r->url(), 'page=3'));
        // Reordering a device whose models sit on later SPT pages still works and is checked.
        $this->actingAs($this->owner)->postJson(route('ra.spt.do', 'reorder'), ['kind' => 'model', 'group' => self::D2, 'ids' => [sprintf('c%023d', 3), sprintf('c%023d', 1), sprintf('c%023d', 2)]])
            ->assertOk()->assertJson(['ok' => true, 'message' => 'New order saved in SPT.']);
    }

    public function test_add_edit_and_delete_go_to_spt_and_delete_needs_the_name(): void
    {
        $this->actingAs($this->owner)->post(route('ra.spt.do', 'model-save'), ['name' => 'iPhone Sample 99', 'brand' => self::B1, 'device' => self::D1, 'categories' => ['Display', 'Parts'], 'release_year' => '2025', 'active' => '1'])
            ->assertSessionHas('spt_ok', 'Model added in SPT.');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/models') && $r['device'] === self::D1 && $r['releaseYear'] === 2025 && $r['categories'] === ['Display', 'Parts']);
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['brand-save', self::B1]), ['name' => 'Apple', 'categories' => ['Parts'], 'active' => '0'])->assertSessionHas('spt_ok', 'Saved in SPT.');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/brands/'.self::B1) && $r['isActive'] === false && $r['categories'] === ['Parts']);
        // Missing category or parent: nothing sent.
        $this->actingAs($this->owner)->post(route('ra.spt.do', 'device-save'), ['name' => 'Watch', 'brand' => self::B1])->assertSessionHas('spt_error');
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/devices') && $r->method() === 'POST');
        // Delete: wrong name is refused, exact name deletes and unlinks the POS copy.
        DB::table('ra_switch_links')->insert(['ra_shop_id' => $this->spt, 'source_system' => 'spt', 'kind' => 'model', 'source_id' => self::B1, 'local_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['brand-delete', self::B1]), ['confirm_name' => 'apple'])->assertSessionHas('spt_error');
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'DELETE');
        $this->actingAs($this->owner)->post(route('ra.spt.do', ['brand-delete', self::B1]), ['confirm_name' => 'Apple'])->assertSessionHas('spt_ok', 'Brand deleted in SPT.');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/brands/'.self::B1));
        $this->assertSame(0, DB::table('ra_switch_links')->where('source_id', self::B1)->count());
        // Adding a product needs the "app users are told" tick; brand and device come from the model.
        $this->actingAs($this->owner)->post(route('ra.spt.do', 'product-save'), ['name' => 'Sample Screen', 'model' => sprintf('a%023d', 1), 'category' => 'Display', 'stock' => '3'])->assertSessionHas('spt_error');
        $this->actingAs($this->owner)->post(route('ra.spt.do', 'product-save'), ['name' => 'Sample Screen', 'model' => sprintf('a%023d', 1), 'category' => 'Display', 'stock' => '3', 'confirm' => '1'])->assertSessionHas('spt_ok', 'Product added in SPT.');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/products') && $r['brand'] === self::B1 && $r['device'] === self::D1 && $r['stock'] === 3);
    }

    public function test_writes_switch_and_roles_still_apply(): void
    {
        $this->actingAs($this->cashier)->post(route('ra.spt.do', 'model-save'), ['name' => 'X1', 'brand' => self::B1, 'device' => self::D1, 'categories' => ['Parts']])->assertForbidden();
        config(['ra_spt.writes_enabled' => false]);
        $this->actingAs($this->owner)->get(route('ra.spt.page', 'models'))->assertOk()->assertDontSee('Add Model')->assertDontSee('data-spt-sortable data-kind', false);
        $this->actingAs($this->owner)->post(route('ra.spt.do', 'reorder'), ['kind' => 'brand', 'ids' => [self::B2, self::B1]])->assertNotFound();
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() !== 'GET');
    }
}
