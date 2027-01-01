<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaShopLayouts as L;
use App\Support\RaLayoutLook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner, 23 Dec: fifty layouts whose menu, till, repairs and first page really sit in different places. Synthetic data only. */
class RaLayoutTwoTest extends TestCase
{
    use RefreshDatabase;

    private const ALLOWED = [
        'bar' => ['side', 'drawer', 'rail', 'top', 'bottom', 'home', 'right'], 'act' => ['none', 'book', 'sale', 'both'], 'find' => ['center', 'left', 'right'], 'start' => ['overview', 'checkout', 'repairs'],
        'sale' => ['tiles', 'desk', 'form'], 'groups' => ['rail', 'left', 'tabs', 'chips', 'bottom', 'right', 'drill', 'select', 'none'], 'tile' => ['plain', 'edge', 'solid', 'photo', 'compact', 'round', 'list'],
        'cust' => ['top', 'under', 'main'], 'pay' => ['one', 'save', 'icon', 'bar', 'methods', 'now'], 'at' => ['over', 'under', 'bottom', 'side', 'top'], 'hide' => [true, false], 'pad' => ['none', 'products', 'basket'],
        'lines' => ['rows', 'table'], 'search' => ['products', 'basket', 'bar'], 'basket_left' => [true, false], 'work_tabs' => [true, false], 'jobs' => ['table', 'dense', 'rows', 'cards', 'board', 'split', 'grouped', 'track'],
        'stages' => ['left', 'right', 'tabs', 'chips', 'cards', 'select'], 'totals' => [true, false], 'panel' => ['none', 'history', 'job'], 'job' => ['right', 'left', 'top'],
    ];
    private const HOME = ['buttons', 'counts', 'jobs', 'attention', 'sales', 'unpaid', 'low', 'diary', 'chart', 'team', 'find', 'groups', 'fixing', 'lanes'];

    private int $shop; private User $owner; private User $cashier; private User $tech; private int $other; private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_starter_menus.enabled' => true, 'ra_layouts.repair_shops' => 'all']);
        [$this->other] = $this->make('b');
        [$this->shop, $this->owner, $this->cashier, $this->tech, $this->branch] = $this->make('a');
    }

    public function test_disposable_staff_previews(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        [$shop, $owner, $cashier, $tech, $branch] = $this->make('demo', 24);
        foreach (['Braided cable', 'Charging dock', 'Glass protector', 'Wallet case', 'Travel adapter', 'Earbuds', 'Power bank'] as $i => $name) {
            $product = DB::table('ra_products')->insertGetId([
                'ra_shop_id' => $shop, 'name' => $name, 'sku' => "DEMO-$i", 'category' => 'Accessories',
                'price_pence' => 800 + 300 * $i, 'serialized' => 0, 'is_active' => 1,
            ]);
            DB::table('ra_stocks')->insert([
                'ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'quantity' => 5,
            ]);
        }
        $restricted = DB::table('ra_branches')->insertGetId([
            'ra_shop_id' => $shop, 'name' => 'Restricted desk', 'is_active' => 1,
        ]);
        $saved = L::saved($shop);
        foreach (require __DIR__.'/staff-preview.php' as $key => $recipe) {
            $this->assertArrayNotHasKey($key, config('ra_layouts.list'));
            config([
                "ra_layouts.list.$key" => $recipe + ['type' => 'any', 'features' => []],
                "ra_layouts2.list.$key" => $recipe,
            ]);
            $look = RaLayoutLook::parts($recipe['look']);
            foreach ([$look['bar'], $look['accent']] as $colour) {
                $this->assertGreaterThanOrEqual(4.5, RaLayoutLook::contrast($colour, RaLayoutLook::ink($colour)));
            }
            $this->assertGreaterThanOrEqual(4.5, RaLayoutLook::contrast($look['link'], '#ffffff'));
            $this->actingAs($owner)->post('/pos/layouts/try', ['layout' => $key])->assertRedirect();
            $this->assertSame($key, L::trying($shop));
            $this->assertSame($saved, L::saved($shop));
            foreach (['home' => '', 'checkout' => '/checkout', 'repairs' => '/repairs', 'stock' => '/products'] as $page => $path) {
                $html = $this->get('/pos'.$path)->assertOk()->assertSee($recipe['name'])
                    ->assertDontSee('Clear case b')->assertDontSee('model b')->getContent();
                if ($page === 'checkout') {
                    foreach (['ra-sale-form', 'ra-cart-search', 'ra-complete-sale', 'ra-cart-total'] as $id) {
                        $this->assertSame(1, substr_count($html, 'id="'.$id.'"'));
                    }
                }
                if ($page === 'stock') $this->assertStringContainsString('Clear case demo', $html);
                if ($page === 'repairs') $this->assertStringContainsString('ready model demo', $html);
                if (getenv('STAFF_PREVIEW_EXPORT') === '1') {
                    file_put_contents(storage_path("framework/testing/$key-$page.html"), $html);
                }
            }
            $lookup = $this->getJson("/pos/checkout/lookup?branch_id=$branch&q=Clear&mode=search")
                ->assertOk()->assertJsonPath('items.0.name', 'Clear case demo');
            if (getenv('STAFF_PREVIEW_EXPORT') === '1') {
                file_put_contents(storage_path("framework/testing/$key-lookup.json"), $lookup->getContent());
            }
            $this->post('/pos/layouts/try', [])->assertRedirect();
            $this->assertNull(L::trying($shop));
            $this->assertSame($saved, L::key($shop));

            // Simulate an assigned layout only inside this transaction, for staff role checks.
            DB::beginTransaction();
            DB::table('ra_shop_layouts')->insert([
                'ra_shop_id' => $shop, 'layout' => $key, 'edition' => 2, 'menus' => '[]',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ([$cashier, $tech] as $staff) {
                $this->actingAs($staff)->post('/pos/layouts/try', ['layout' => $key])->assertNotFound();
                $this->assertFalse(\App\Support\RaActiveBranch::set($staff, $restricted));
                $this->assertSame($branch, \App\Support\RaActiveBranch::id($staff));
                $this->assertSame($key, L::for($staff)['key']);
            }
            $this->actingAs($tech)->get('/pos/repairs')->assertOk()->assertSee('pending model demo')
                ->assertDontSee('ready model demo')->assertDontSee('model b');
            $this->actingAs($cashier)->get('/pos/checkout')->assertOk()->assertSee('Clear case demo')
                ->assertDontSee('Clear case b')->assertDontSee('Restricted desk');
            DB::rollBack();
        }
        $this->assertSame($saved, L::saved($shop));
    }

    private function make(string $s, ?int $id = null): array
    {
        $t = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(($id ? ['id' => $id] : []) + ['name' => "Sample $s", 'slug' => "sample-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'menu_style' => 'starter_retail'] + $t);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => "Branch $s", 'is_active' => 1] + $t);
        $u = fn ($role) => User::query()->forceCreate(['name' => ucfirst($role)." $s", 'email' => "$role-$s@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        [$o, $c, $te] = [$u('owner'), $u('cashier'), $u('technician')];
        foreach ([$c, $te] as $p) DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $p->id] + $t);
        foreach (['Clear case' => 'Cases', 'Fast plug' => 'Power'] as $n => $cat) {
            $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => "$n $s", 'sku' => "$n-$s", 'category' => $cat, 'price_pence' => 1200, 'serialized' => 0, 'is_active' => 1] + $t);
            DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $p, 'quantity' => 1] + $t);
        }
        $cu = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop, 'name' => "Person $s"] + $t);
        foreach (['pending', 'waiting_parts', 'in_progress', 'ready', 'collected'] as $i => $st) DB::table('ra_repairs')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_customer_id' => $cu, 'device_brand' => 'Sample', 'device_model' => "$st model $s",
            'fault' => 'Screen', 'status' => $st, 'quote_pence' => 5000, 'assigned_to' => $i === 0 ? $te->id : null, 'due_date' => $i === 1 ? now()->subDays(3)->toDateString() : null] + $t);
        return [$shop, $o, $c, $te, $branch];
    }

    private function use(string $key, int $edition = 2): void
    {
        DB::table('ra_shop_layouts')->updateOrInsert(['ra_shop_id' => $this->shop], ['layout' => $key, 'edition' => $edition, 'menus' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_every_recipe_uses_known_places_our_own_fonts_and_readable_colours(): void
    {
        $list = config('ra_layouts2.list'); $pages = array_merge(array_keys(config('ra_layouts.pages')), ['overview', 'checkout', 'repairs', 'stock', 'website', 'marketing', 'mailbox', 'settings', 'features', 'price-grid', 'trade', 'app-dashboard', 'whatsapp', 'whatsapp-offers']);
        $this->assertCount(52, $list);
        $this->assertSame([], array_diff(array_keys($list), array_keys(config('ra_layouts.list'))));
        foreach (array_keys($list) as $k) {
            $l = L::def($k);
            $this->assertTrue($l['two'], $k);
            foreach (self::ALLOWED as $place => $ok) $this->assertContains($l[$place], $ok, "$k $place");
            $this->assertSame([], array_diff($l['menu'], $pages), "$k menu");
            $this->assertSame([], array_diff($l['tabs'], ['popular', 'all', 'pad']), "$k tabs");
            $this->assertSame([], array_diff($l['cols_jobs'], array_keys(\App\Services\RaLayoutPages::COLUMNS)), "$k columns");
            $this->assertSame([], array_diff($l['acts'], ['discount', 'customer', 'keep', 'clear', 'returns', 'book', 'past', 'gift']), "$k acts");
            foreach ($l['home'] as $row) foreach ($row as $b) $this->assertContains(explode(':', $b)[0], self::HOME, "$k home");
            $p = RaLayoutLook::parts($l['look']);
            $this->assertFileExists(resource_path("pos-fonts/{$p['font']}.woff2"));
            $this->assertGreaterThanOrEqual(4.5, RaLayoutLook::contrast($p['link'], '#ffffff'), "$k link on white");
            $this->assertGreaterThanOrEqual(4.5, RaLayoutLook::contrast($p['link'], RaLayoutLook::mix($p['link'], '#ffffff', .88)), "$k link on its tint");
            $this->assertGreaterThanOrEqual(4.5, RaLayoutLook::contrast('#56636f', $p['page']), "$k quiet text");
            foreach ([$p['bar'], $p['accent']] as $c) $this->assertGreaterThanOrEqual(4.5, RaLayoutLook::contrast($c, RaLayoutLook::ink($c)), "$k $c");
            foreach (RaLayoutLook::tiles($l['look']) as $c) $this->assertGreaterThanOrEqual(4.5, RaLayoutLook::contrast($c, '#ffffff'), "$k tile $c");
        }
    }

    public function test_no_two_layouts_are_the_same_screens_in_other_colours(): void
    {
        $places = ['bar', 'show', 'start', 'home', 'sale', 'groups', 'tile', 'cols', 'tabs', 'cust', 'pay', 'at', 'acts', 'pad', 'lines', 'search', 'basket_left', 'work_tabs', 'jobs', 'stages', 'panel', 'job', 'cols_jobs', 'menu', 'find', 'act', 'totals', 'hide'];
        $main = ['bar', 'start', 'home', 'sale', 'groups', 'jobs', 'stages', 'pay', 'basket_left', 'panel', 'search', 'tabs'];
        $all = array_combine($k = array_keys(config('ra_layouts2.list')), array_map(fn ($x) => L::def($x), $k));
        foreach ($k as $i => $a) foreach (array_slice($k, $i + 1) as $b) {
            $this->assertGreaterThanOrEqual(3, count(array_filter($places, fn ($p) => $all[$a][$p] !== $all[$b][$p])), "$a and $b");
            $this->assertGreaterThanOrEqual(2, count(array_filter($main, fn ($p) => $all[$a][$p] !== $all[$b][$p])), "$a and $b: menu, till, repairs or first page");
        }
    }

    public function test_every_layout_opens_the_daily_pages_for_each_role_with_one_sale_form_and_only_this_shops_records(): void
    {
        foreach (array_keys(config('ra_layouts2.list')) as $k) {
            $this->use($k);
            foreach ([$this->owner, $this->cashier] as $u) {
                $html = $this->actingAs($u)->get('/pos/checkout')->assertOk()->assertSee('class="l2 ', false)->assertDontSee('Clear case b')->getContent();
                foreach (['id="ra-sale-form"', 'id="ra-cart-search"', 'id="ck-tiles"', 'id="ck-pay"', 'id="ra-complete-sale"', 'id="ra-tendered"', 'id="ra-save-draft"', 'id="ra-checkout-customer"', 'id="ra-cart-items"', 'id="ra-cart-total"'] as $id)
                    $this->assertSame(1, substr_count($html, $id), "$k $id");
                $this->get('/pos')->assertOk()->assertDontSee('Person b')->assertDontSee('model b');
                $html = $this->get('/pos/repairs')->assertOk()->assertSee('ready model a')->assertDontSee('model b')->getContent();
                // A finished job may show in the customer's history beside the list, never in the open list itself.
                $this->assertStringNotContainsString('collected model a', preg_replace('/<aside class="l2-panel".*?<\/aside>/s', '', $html), $k);
            }
            $this->actingAs($this->tech)->get('/pos/repairs')->assertOk()->assertSee('pending model a')->assertDontSee('ready model a')->assertDontSee('spent');
            $this->get('/pos')->assertOk()->assertDontSee('ready model a')->assertDontSee('Sales today')->assertDontSee('Takings');
        }
    }

    public function test_the_repairs_list_filters_by_stage_searches_and_shows_only_a_job_this_person_may_see(): void
    {
        $this->use('till'); $this->actingAs($this->owner);
        $this->get('/pos/repairs?stage=late')->assertSee('waiting_parts model a')->assertDontSee('ready model a');
        $this->get('/pos/repairs?stage=done')->assertSee('collected model a')->assertDontSee('pending model a');
        $this->get('/pos/repairs?q=ready+model')->assertSee('ready model a')->assertDontSee('pending model a');
        $this->get('/pos/repairs?q=%25')->assertDontSee('ready model a');
        $this->get('/pos/repairs?status=ready')->assertSee('ready model a')->assertDontSee('pending model a');
        $this->use('job-order');
        $id = fn ($m) => DB::table('ra_repairs')->where('device_model', $m)->value('id');
        $panel = fn ($id) => substr($h = $this->get("/pos/repairs?job=$id")->assertOk()->getContent(), strpos($h, 'id="l2-job"'));
        $this->assertStringContainsString('ready model a', $panel($id('ready model a')));
        $this->assertStringContainsString('Pick a repair', $panel($id('ready model b')));
        $this->actingAs($this->tech);
        $this->assertStringContainsString('Pick a repair', $panel($id('ready model a')));
    }

    public function test_the_side_panel_moves_a_job_on_with_the_ordinary_status_check(): void
    {
        $this->use('job-order');
        $id = DB::table('ra_repairs')->where('device_model', 'in_progress model a')->value('id');
        $this->actingAs($this->owner)->get("/pos/repairs?job=$id")->assertSee('Move to Ready');
        $this->patch(route('ra.repairs.status', \App\Support\RaRepairSlug::key($id)), ['status' => 'ready'])->assertRedirect();
        $this->assertSame('ready', DB::table('ra_repairs')->where('id', $id)->value('status'));
    }

    public function test_popular_buttons_come_from_this_shops_own_sales(): void
    {
        $t = ['created_at' => now(), 'updated_at' => now()];
        foreach ([$this->shop, $this->other] as $s) {
            $p = DB::table('ra_products')->where('ra_shop_id', $s)->orderByDesc('id')->first(); $b = DB::table('ra_branches')->where('ra_shop_id', $s)->value('id');
            $sale = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $s, 'ra_branch_id' => $b, 'user_id' => $this->owner->id, 'payment_method' => 'cash', 'status' => 'completed', 'subtotal_pence' => 1200, 'vat_pence' => 0, 'total_pence' => 1200, 'paid_pence' => 1200] + $t);
            DB::table('ra_sale_lines')->insert(['ra_sale_id' => $sale, 'ra_product_id' => $p->id, 'product_name' => $p->name, 'quantity' => 1, 'sku' => 'X', 'unit_pence' => 1200, 'line_pence' => 1200, 'vat_bps' => 0, 'vat_pence' => 0] + $t);
        }
        $mine = (int) DB::table('ra_products')->where('ra_shop_id', $this->shop)->max('id');
        $this->assertSame([$mine], \App\Services\RaLayoutPages::popular($this->shop, [$this->branch]));
    }

    public function test_trying_a_layout_is_only_on_the_owners_screen_and_writes_nothing(): void
    {
        $this->use('till');
        $before = [DB::table('ra_shop_layouts')->get()->toJson(), DB::table('ra_audit_logs')->count(), DB::table('ra_feature_preferences')->get()->toJson()];
        $this->actingAs($this->owner)->post('/pos/layouts/try', ['layout' => 'job-order'])->assertRedirect(route('ra.repairs'));
        $this->get('/pos/repairs')->assertOk()->assertSee('l2k-job-order', false)->assertSee('You are trying Job Order');
        $this->assertSame($before, [DB::table('ra_shop_layouts')->get()->toJson(), DB::table('ra_audit_logs')->count(), DB::table('ra_feature_preferences')->get()->toJson()]);
        // The same browser signed in as somebody else sees the shop's own layout.
        $this->actingAs($this->cashier)->get('/pos/repairs')->assertSee('l2k-till', false)->assertDontSee('You are trying');
        $this->post('/pos/layouts/try', ['layout' => 'counter'])->assertNotFound();
        $this->actingAs($this->owner)->post('/pos/layouts/try')->assertRedirect(route('ra.layouts'));
        $this->get('/pos/repairs')->assertSee('l2k-till', false);
        $this->post('/pos/layouts/try', ['layout' => 'standard'])->assertSessionHasErrors('layout');
    }

    public function test_a_shop_keeps_its_old_version_until_the_owner_takes_the_new_one(): void
    {
        $this->use('till', 1);
        $this->actingAs($this->owner)->get('/pos/checkout')->assertOk()->assertDontSee('id="l2-look"', false)->assertSee('ra-cart-search');
        $this->get('/pos/layouts')->assertSee('Till Express has a new version')->assertSee('Use the new version');
        $this->post('/pos/layouts', ['layout' => 'till'])->assertRedirect('/pos/layouts');
        $this->assertSame(2, (int) DB::table('ra_shop_layouts')->where('ra_shop_id', $this->shop)->value('edition'));
        $this->get('/pos/checkout')->assertSee('id="l2-look"', false);
        $this->get('/pos/layouts')->assertDontSee('has a new version');
        $this->post('/pos/layouts', ['layout' => 'standard']);
        $this->get('/pos/checkout')->assertDontSee('id="l2-look"', false);
    }

    public function test_only_listed_fonts_are_served(): void
    {
        $this->actingAs($this->owner)->get('/pos/layout-font/figtree.woff2')->assertOk()->assertHeader('Content-Type', 'font/woff2');
        $this->get('/pos/layout-font/readme.woff2')->assertNotFound();
    }
}
