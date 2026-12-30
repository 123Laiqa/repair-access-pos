<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaTradeConditions;
use App\Services\StorefrontCatalogue;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaSellKeyReviewTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'testweb.phonelabs.co.uk';

    private const ORIGIN = 'https://pos-origin.phonelabsburnley.co.uk';

    private int $branch;

    private int $device;

    private int $case;

    private int $offer;

    private int $actor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_exchange.enabled' => true, 'ra_exchange.reconcile' => false, 'ra_phone_trade.shops' => '3', 'ra_financial.actions_enabled' => true, 'ra_stripe.mode' => 'test']);
        config(['ra_postcode.local_enabled' => true, 'ra_postcode.local_shops' => '3',
            'ra_postcode.collection_payment_enabled' => true, 'ra_postcode.repair_website_payment_enabled' => true,
            'ra_postcode.inline_elements_enabled' => true, 'ra_postcode.inline_elements_pairs' => self::HOST.'=3']);
        RaFrontendSites::forgetInstalled();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $tenant = ['ra_shop_id' => 3];
        DB::table('ra_shops')->insert(['id' => 3, 'name' => 'Pilot', 'slug' => 'pilot', 'contact_email' => 'pilot@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId($tenant + ['id' => 4, 'name' => 'Main', 'is_active' => 1] + $now);
        $site = $tenant + ['default_branch_id' => $this->branch] + $now;
        DB::table('ra_frontend_sites')->insert($site + ['host' => self::HOST, 'slug' => 'pilot', 'secret' => Crypt::encryptString('local-only'),
            'status' => 'active', 'storefront_enabled' => true, 'preview_only' => false, 'assets_version' => 1]);
        DB::table('ra_storefront_domains')->insert($site + ['domain' => self::HOST]);
        $this->actor = User::query()->forceCreate($tenant + ['name' => 'Owner', 'email' => 'owner@example.test', 'password' => bcrypt('test'), 'ra_role' => 'owner', 'ra_status' => 'active'])->id;
        $type = DB::table('ra_device_types')->insertGetId($tenant + ['name' => 'Phone'] + $now);
        $brand = DB::table('ra_device_brands')->insertGetId($tenant + ['device_type_id' => $type, 'name' => 'Example'] + $now);
        $model = DB::table('ra_catalog_devices')->insertGetId($tenant + ['device_type_id' => $type, 'device_brand_id' => $brand,
            'device_type' => 'Phone', 'brand' => 'Example', 'model' => 'Example Phone', 'active' => 1] + $now);
        $conditions = app(RaTradeConditions::class);
        $good = $conditions->save(3, $this->actor, ['name' => 'Good', 'bullets' => 'Works fully', 'scope_mode' => 'global', 'scopes' => []]);
        $this->offer = DB::table('ra_sell_valuations')->insertGetId($tenant + ['device_id' => $model, 'storage_gb' => 128, 'offer_pence' => 9000,
            'publish_website' => true, 'active' => 1] + $conditions->valuationFields(3, $model, $good, ['storage_gb' => 128, 'memory_gb' => null, 'colour' => '']) + $now);
        foreach (['buy' => 10000, 'accessories' => 1200] as $channel => $price) {
            $id = DB::table('ra_products')->insertGetId($tenant + ['sku' => $channel, 'name' => $channel === 'buy' ? 'Example Phone' : 'Matching case',
                'price_pence' => $price, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'publish_website' => true] + $now);
            $cat = DB::table('ra_catalog_categories')->insertGetId($tenant + ['name' => $channel === 'buy' ? 'Mobile Phones' : 'Cases', 'channel' => $channel, 'active' => true] + $now);
            DB::table('ra_catalog_product_details')->insert($tenant + ['product_id' => $id, 'category_id' => $cat, 'channel' => $channel, 'device_id' => $channel === 'buy' ? $model : null] + $now);
            DB::table('ra_stocks')->insert($tenant + ['ra_branch_id' => $this->branch, 'ra_product_id' => $id, 'quantity' => 1] + $now);
            if ($channel === 'buy') {
                $this->device = $id;
            } else {
                $this->case = $id;
            }
        }
        DB::table('ra_accessory_model_links')->insert($tenant + ['product_id' => $this->case, 'device_id' => $model]);
        DB::table('ra_payment_method_settings')->insert($tenant + ['mode' => 'test', 'method' => 'pay_at_store', 'enabled' => 1] + $now);
        DB::table('ra_workflow_payment_methods')->insert($tenant + ['workflow' => 'buy', 'method' => 'pay_at_store', 'allowed' => 1] + $now);
    }

    protected function tearDown(): void
    {
        StorefrontTenant::reset();
        parent::tearDown();
    }

    private function signed(string $method, string $uri, string $host = self::HOST): array
    {
        $ts = (string) time();
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, $host, $method, $uri, '203.0.113.9'), 'local-only');

        return ['X-RA-Site' => $host, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9', 'Origin' => 'https://'.$host];
    }

    public function test_empty_sell_navigation(): void
    {
        if (! getenv('RA_EXCHANGE_BROWSER')) {
            $this->markTestSkipped('Requires Playwright');
        }
        DB::table('ra_sell_valuations')->where('id', $this->offer)->update(['condition_variant_key' => str_repeat('a', 64)]);
        $get = function ($uri) {
            $this->flushHeaders();

            return $this->withHeaders($this->signed('GET', $uri))->get(self::ORIGIN.$uri)->assertOk();
        };
        $html = $get('/')->getContent();
        $catalogue = $get('/shop-catalogue.php')->json();
        $this->assertSame([], $this->listed());
        $process = proc_open(['node', base_path('tests/browser/empty-sell.cjs')], [['pipe', 'r'], STDOUT, STDERR], $pipes);
        fwrite($pipes[0], json_encode(compact('html', 'catalogue'), JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $this->assertSame(0, proc_close($process));
    }

    private function table()
    {
        return DB::table('ra_sell_valuations')->orderBy('id');
    }

    private function startReview(): void
    {
        $this->actingAs(User::findOrFail($this->actor));
        $this->table()->where('id', $this->offer)->update(['condition_variant_key' => str_repeat('a', 64)]);
        config(['ra_exchange.enabled' => false, 'ra_exchange.sell_key_review' => true]);
    }

    private function extra(array $changes = []): int
    {
        $row = (array) $this->table()->first();
        unset($row['id']);

        return $this->table()->insertGetId($changes + ['storage_gb' => 256, 'condition_variant_key' => str_repeat('b', 64)] + $row);
    }

    private function preview(array $ids): array
    {
        $url = route('ra.sell.conditions.keys');
        $page = $this->get($url)->assertOk()->assertSee('Example Phone')->assertSee('Works fully')->assertSee('£90.00');
        $confirm = $this->post($url, ['action' => 'select', 'ticket' => $page->viewData('ticket'), 'ids' => $ids])->assertOk();

        return ['ids' => $ids, 'action' => 'apply', 'confirmed' => 1, 'ticket' => $confirm->viewData('ticket')];
    }

    private function listed(): array
    {
        StorefrontTenant::use(3, $this->branch, self::HOST);
        try {
            return array_values(array_filter(array_column(StorefrontCatalogue::items(), 'id'), fn ($id) => str_starts_with($id, 'sell-')));
        } finally {
            StorefrontTenant::reset();
        }
    }

    public function test_owner_batch_and_undo(): void
    {
        $this->startReview();
        $other = $this->extra();
        $this->extra(['ra_shop_id' => 19, 'condition_variant_key' => str_repeat('a', 64)]);
        $before = $this->table()->get();
        $url = route('ra.sell.conditions.keys');
        $body = $this->preview([$this->offer, $other]);
        $this->assertSame([], $this->listed());
        $this->assertEquals($before, $this->table()->get());
        $this->post($url, ['ticket' => 'invalid'] + $body)->assertStatus(409);
        $this->post($url, ['ids' => [$other]] + $body)->assertStatus(409);
        $this->post($url, ['confirmed' => 0] + $body)->assertSessionHasErrors('confirmed');
        $this->assertEquals($before, $this->table()->get());
        $this->post($url, $body)->assertRedirect($url);
        $this->assertEqualsCanonicalizing(['sell-'.$this->offer, 'sell-'.$other], $this->listed());
        $this->post($url, $body)->assertStatus(409);
        $this->assertDatabaseCount('ra_sell_key_reviews', 1);
        $after = $this->table()->get();
        foreach ($before as $i => $v) {
            if ($v->ra_shop_id === 3) {
                $after[$i]->condition_variant_key = $v->condition_variant_key;
            }
            $this->assertEquals($v, $after[$i]);
        }
        $history = $this->get($url)->assertOk()->viewData('history')[0];
        $undo = ['action' => 'undo', 'ticket' => $history['ticket'], 'batch' => $history['id'], 'confirmed' => 1];
        $this->table()->where('id', $other)->update(['offer_pence' => 9001]);
        $this->post($url, $undo)->assertStatus(409);
        $this->table()->where('id', $other)->update(['offer_pence' => 9000]);
        $this->post($url, $undo)->assertRedirect($url);
        $this->post($url, $undo)->assertStatus(409);
        $this->post($url, $body)->assertStatus(409);
        $this->assertEquals($before, $this->table()->get());
        $this->assertSame([], $this->listed());
        $this->assertSame(2, DB::table('ra_audit_logs')->whereIn('action', ['sell_key_review', 'sell_key_undo'])->count());
    }

    public function test_conflicts_and_publication_gates(): void
    {
        $this->startReview();
        $url = route('ra.sell.conditions.keys');
        $blocked = $this->extra(['active' => 0]);
        $this->extra(['storage_gb' => 512, 'ask_quote' => 1, 'condition_variant_key' => str_repeat('c', 64)]);
        $this->extra(['storage_gb' => 64, 'publish_website' => 0, 'condition_variant_key' => str_repeat('d', 64)]);
        $page = $this->get($url)->assertOk()->assertSee('Inactive or in Junk')->assertSee('Quote only')->assertSee('Website off');
        $this->post($url, ['action' => 'select', 'ids' => [$this->offer, $blocked], 'ticket' => $page->viewData('ticket')])->assertStatus(409);
        $body = $this->preview([$this->offer]);
        $this->table()->where('id', $blocked)->update(['storage_gb' => 128]);
        $this->get($url)->assertSee('Duplicate variant');
        $this->post($url, $body)->assertStatus(409);
        $this->table()->where('id', $blocked)->update(['condition_variant_key' => null, 'trade_condition_id' => null, 'condition' => ' GOOD ', 'condition_review' => 'unmapped']);
        $this->get($url)->assertSee('Unresolved legacy price');
        $this->post($url, $body)->assertStatus(409);
        $key = $this->get($url)->viewData('rows')[$this->offer]['key'];
        $this->table()->where('id', $blocked)->update(['storage_gb' => 256, 'condition_variant_key' => $key]);
        $this->get($url)->assertSee('Key already occupied');
        $this->post($url, $body)->assertStatus(409);
        $this->assertSame([], $this->listed());
        $this->assertDatabaseCount('ra_sell_key_reviews', 0);
    }

    public function test_drift_rollback_and_expiry(): void
    {
        $this->startReview();
        $url = route('ra.sell.conditions.keys');
        $other = $this->extra();
        $body = $this->preview([$this->offer, $other]);
        $before = $this->table()->get();
        foreach (['offer_pence' => 8000, 'colour' => 'Red', 'publish_website' => 0, 'condition_variant_key' => str_repeat('f', 64)] as $column => $value) {
            $this->table()->where('id', $other)->update([$column => $value]);
            $this->post($url, $body)->assertStatus(409);
            $this->table()->where('id', $other)->update([$column => $before[1]->$column]);
        }
        DB::table('ra_trade_conditions')->where('ra_shop_id', 3)->update(['bullets' => '["Changed"]']);
        $this->post($url, $body)->assertStatus(409);
        DB::table('ra_trade_conditions')->where('ra_shop_id', 3)->update(['bullets' => '["Works fully"]']);
        DB::statement("CREATE TRIGGER reject_second BEFORE UPDATE ON ra_sell_valuations WHEN OLD.id = $other BEGIN SELECT RAISE(ABORT,'fixture'); END");
        $this->post($url, $body)->assertStatus(500);
        $this->assertEquals($before, $this->table()->get());
        $this->assertDatabaseCount('ra_sell_key_reviews', 0);
        $this->travel(21)->minutes();
        $this->post($url, $body)->assertStatus(409);
    }

    public function test_single_review_uses_customer_words_and_preserves_other_gates(): void
    {
        $this->startReview();
        $this->extra();
        $url = route('ra.sell.conditions.keys');
        $model = DB::table('ra_catalog_devices')->where('ra_shop_id', 3)->first();
        DB::table('ra_price_page_shops')->insert(['ra_shop_id' => 3, 'before' => '{}']);
        DB::table('ra_grade_words')->insert(['ra_shop_id' => 3, 'side' => 'sell', 'grade_id' => $this->table()->first()->trade_condition_id,
            'device_type_id' => $model->device_type_id, 'device_brand_id' => $model->device_brand_id, 'words' => 'Brand criteria']);
        $this->get($url)->assertSee('Brand criteria');
        $body = $this->preview([$this->offer]);
        DB::table('ra_grade_words')->where('ra_shop_id', 3)->update(['words' => 'Revised criteria']);
        $this->post($url, $body)->assertStatus(409);
        $body = $this->preview([$this->offer]);
        $this->post($url, $body)->assertRedirect($url);
        $this->assertSame(['sell-'.$this->offer], $this->listed());
        foreach (['active' => 0, 'publish_website' => 0, 'ask_quote' => 1] as $field => $value) {
            $this->table()->where('id', $this->offer)->update([$field => $value]);
            $this->assertSame([], $this->listed());
            $this->table()->where('id', $this->offer)->update([$field => 1 - $value]);
        }
        DB::table('ra_trade_conditions')->where('ra_shop_id', 3)->update(['active' => 0]);
        $this->assertSame([], $this->listed());
    }

    public function test_scope(): void
    {
        $this->startReview();
        $url = route('ra.sell.conditions.keys');
        $body = $this->preview([$this->offer]);
        config(['ra_exchange.sell_key_review' => false]);
        $this->get($url)->assertForbidden();
        $this->post($url, $body)->assertForbidden();
        config(['ra_exchange.sell_key_review' => true]);
        DB::table('ra_shops')->insert(['id' => 19, 'name' => 'Other', 'slug' => 'other', 'status' => 'approved', 'contact_email' => 'other@example.test']);
        foreach ([[3, 'manager'], [19, 'owner'], [3, 'owner']] as [$shop,$role]) {
            $this->actingAs(User::query()->forceCreate(['ra_shop_id' => $shop, 'name' => 'Staff', 'email' => "$shop$role@example.test", 'password' => bcrypt('test'), 'ra_role' => $role, 'ra_status' => 'active']));
            $this->post($url, $body)->assertStatus($shop === 3 && $role === 'owner' ? 409 : 403);
        }
        $this->actingAs(User::findOrFail($this->actor));
        DB::table('ra_frontend_sites')->where('ra_shop_id',3)->update(['host' => 'another.invalid']);
        $this->post($url,$body)->assertForbidden();
        $this->assertSame([],$this->listed());
    }
}
