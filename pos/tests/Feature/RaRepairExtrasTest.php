<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RepairBookingOffers as Offers;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

// Screen protector and cover on every phone and tablet in the repair booking, on test websites (owner, 31 Dec 2026).
final class RaRepairExtrasTest extends TestCase
{
    use RefreshDatabase;

    private const TEST = 'testweb.sample-shop.example';
    private const MAIN = 'sample-shop.example';
    private const SECRET = 'synthetic-extras-site';
    private array $models = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $stamp = ['created_at' => now(), 'updated_at' => now()];
        foreach ([190 => 290, 191 => 291] as $shop => $branch) {
            RaShop::query()->forceCreate(['id' => $shop, 'name' => 'Fixture '.$shop, 'slug' => 'fixture-'.$shop, 'contact_email' => 's'.$shop.'@example.test', 'status' => 'approved']);
            RaBranch::query()->forceCreate(['id' => $branch, 'ra_shop_id' => $shop, 'name' => 'Main', 'is_active' => true]);
            foreach ([['Mobile Phones', 'Samsung', 'Galaxy S24'], ['Tablets', 'Samsung', 'Galaxy Tab S9'], ['Tablets', 'Apple', 'iPad Air'], ['Gaming', 'Sony', 'PS5'], ['Mobile Phones', 'Google', 'Pixel 9']] as [$type, $brand, $model]) {
                $t = DB::table('ra_device_types')->where(['ra_shop_id' => $shop, 'name' => $type])->value('id') ?? DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => $type] + $stamp);
                $b = DB::table('ra_device_brands')->where(['ra_shop_id' => $shop, 'device_type_id' => $t, 'name' => $brand])->value('id')
                    ?? DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $t, 'name' => $brand] + $stamp);
                $m = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'brand' => $brand, 'model' => $model, 'active' => true, 'device_type_id' => $t, 'device_brand_id' => $b] + $stamp);
                DB::table('ra_repair_services')->insert(['ra_shop_id' => $shop, 'device_id' => $m, 'device_brand' => $brand, 'device_model' => $model, 'model_key' => 'k'.$m, 'repair_key' => 'screen', 'repair_name' => 'Screen', 'price_pence' => 5000, 'is_active' => true, 'publish_website' => true] + $stamp);
                $this->models[$shop][$model] = $m;
            }
        }
        foreach ([self::TEST => [190, 290], self::MAIN => [190, 290], 'testweb.second.example' => [191, 291]] as $host => [$shop, $branch])
            DB::table('ra_frontend_sites')->insert(['host' => $host, 'slug' => str_replace('.', '-', $host), 'ra_shop_id' => $shop, 'default_branch_id' => $branch,
                'secret' => Crypt::encryptString(self::SECRET), 'status' => 'active', 'storefront_enabled' => true, 'preview_only' => false] + $stamp);
        config(['ra_repair_extras.shops' => '190']);
        RaFrontendSites::forgetInstalled();
    }

    protected function tearDown(): void { StorefrontTenant::reset(); parent::tearDown(); }

    private function visit(string $host, string $uri = '/', array $body = []): \Illuminate\Testing\TestResponse
    {
        StorefrontTenant::reset(); $this->flushHeaders();
        $ts = (string) time();
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, $host, $body ? 'POST' : 'GET', $uri, '203.0.113.9'), self::SECRET);
        $this->withHeaders(['X-RA-Site' => $host, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9', 'Origin' => 'https://'.$host]);
        $url = 'https://pos-origin.phonelabsburnley.co.uk'.$uri;
        $response = $body ? $this->postJson($url, $body) : $this->get($url);
        $this->flushHeaders(); StorefrontTenant::reset();
        return $response;
    }

    private function item(string $host, string $model, int $shop = 190): array
    {
        return collect($this->visit($host, '/shop-catalogue.php')->assertOk()->json('items'))->firstWhere('id', 'repair-'.$this->models[$shop][$model]);
    }

    private function book(string $host, string $model, array $addons, int $total, int $shop = 190): \Illuminate\Testing\TestResponse
    {
        return $this->visit($host, '/shop-request.php', ['key' => (string) Str::uuid(), 'type' => 'repair', 'name' => 'Synthetic Tester', 'email' => Str::random(8).'@example.test',
            'phone' => '07000000000', 'terms' => true, 'method' => 'store', 'visit' => 'walk-in', 'model' => 'repair-'.$this->models[$shop][$model], 'service' => 'Screen', 'addons' => $addons, 'total' => $total]);
    }

    /** The POS address, whatever website was visited last. */
    private function pos(string $name, mixed $with = []): string { return 'http://localhost'.route($name, $with, false); }

    private function owner(int $shop = 190, string $role = 'owner'): User
    {
        return User::query()->forceCreate(['name' => 'Fixture '.$role, 'email' => Str::random(10).'@example.test', 'password' => bcrypt(Str::random(20)),
            'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active', 'email_verified_at' => now()]);
    }

    public function test_every_phone_and_tablet_gets_the_three_choices_on_the_test_website_only(): void
    {
        foreach (['Galaxy S24' => 'phone', 'Pixel 9' => 'phone', 'Galaxy Tab S9' => 'tablet', 'iPad Air' => 'iPad'] as $model => $device) {
            $item = $this->item(self::TEST, $model);
            $this->assertSame([999, 999], array_column($item['repairOffers'], 'price_pence'), $model);
            $this->assertSame(['Screen protector', ['phone' => 'Phone cover', 'tablet' => 'Tablet cover', 'iPad' => 'iPad cover'][$device]], array_column($item['repairOffers'], 'name'));
            $this->assertSame([$device, 1799, 1998], [$item['repairOffersFor'], $item['repairOffersBoth']['price_pence'], $item['repairOffersBoth']['regular_pence']]);
        }
        $none = function (array $item) { $this->assertSame([], $item['repairOffers']); $this->assertArrayNotHasKey('repairOffersBoth', $item); $this->assertArrayNotHasKey('repairOffersFor', $item); };
        $none($this->item(self::TEST, 'PS5'));
        $none($this->item(self::MAIN, 'Galaxy S24'));
        $none($this->item('testweb.second.example', 'Galaxy S24', 191));
        $this->book(self::MAIN, 'Galaxy S24', ['protector'], 5999)->assertStatus(422);
        $this->book('testweb.second.example', 'Galaxy S24', ['protector'], 5999, 191)->assertStatus(422);
        config(['ra_repair_extras.shops' => '0']);
        $none($this->item(self::TEST, 'Galaxy S24'));
        $this->assertSame(0, DB::table('ra_storefront_requests')->count());
    }

    public function test_the_server_charges_the_saved_prices_and_the_booking_and_email_show_them(): void
    {
        $saved = fn ($r) => DB::table('ra_storefront_requests')->where('reference', $r->assertOk()->json('ref'))->first();
        $this->assertSame(5999, (int) $saved($this->book(self::TEST, 'Galaxy S24', ['protector'], 5999))->total_pence);
        $this->assertSame(5999, (int) $saved($this->book(self::TEST, 'Galaxy S24', ['cover'], 5999))->total_pence);
        $this->assertSame(5000, (int) $saved($this->book(self::TEST, 'Galaxy S24', [], 5000))->total_pence);
        foreach ([['protector', 'cover'], ['cover', 'protector']] as $order) $both = $saved($this->book(self::TEST, 'iPad Air', $order, 6799));
        $this->assertSame(6799, (int) $both->total_pence);
        $this->assertSame([['Screen protector and iPad cover', 1799]], array_map(fn ($a) => [$a['name'], $a['price_pence']], json_decode($both->details, true)['repair_addons']));
        $this->assertStringContainsString('Screen protector and iPad cover £17.99', DB::table('ra_public_repair_requests')->where('reference', $both->reference)->value('issue'));
        $this->actingAs($this->owner())->get($this->pos('ra.storefront.inbox'))->assertOk()->assertSee('Screen protector and iPad cover · £17.99');
        // The browser never decides the price.
        $this->book(self::TEST, 'Galaxy S24', ['protector', 'cover'], 6998)->assertStatus(422);
        $this->book(self::TEST, 'Galaxy S24', ['protector'], 5500)->assertStatus(422);
        $this->book(self::TEST, 'PS5', ['protector'], 5999)->assertStatus(422);
        $this->book(self::TEST, 'Galaxy S24', ['both'], 6799)->assertStatus(422);
    }

    public function test_the_customer_email_lists_what_was_chosen(): void
    {
        $r = $this->book(self::TEST, 'Galaxy Tab S9', ['protector', 'cover'], 6799)->assertOk();
        $row = DB::table('ra_storefront_requests')->where('reference', $r->json('ref'))->first();
        DB::table('ra_storefront_requests')->where('id', $row->id)->update(['email_state' => 'pending']);
        Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        config(['mail.default' => 'smtp', 'mail.from.address' => 'shop@example.test']);
        $html = '';
        app('events')->listen(\Illuminate\Mail\Events\MessageSending::class, function ($e) use (&$html) { $html .= $e->message->getHtmlBody().$e->message->getTextBody(); return false; });
        \App\Services\StorefrontRequests::email(DB::table('ra_storefront_requests')->find($row->id));
        $this->assertStringContainsString('Screen protector and tablet cover', $html);
        $this->assertStringContainsString('£17.99', html_entity_decode($html));
    }

    public function test_a_price_or_an_item_switched_off_for_one_model_stays_as_the_shop_set_it(): void
    {
        $row = fn (string $m, array $v) => DB::table('ra_repair_booking_offers')->updateOrInsert(['ra_shop_id' => 190, 'device_id' => $this->models[190][$m]], $v);
        $row('Galaxy S24', ['protector_pence' => 1000, 'protector_enabled' => true]);          // its own price: half, as before
        $row('Pixel 9', ['cover_pence' => 1500, 'cover_enabled' => false]);                    // switched off
        $own = $this->item(self::TEST, 'Galaxy S24');
        $this->assertSame([500, 999], array_column($own['repairOffers'], 'price_pence'));
        $this->assertArrayNotHasKey('repairOffersBoth', $own);
        $this->book(self::TEST, 'Galaxy S24', ['protector', 'cover'], 6499)->assertOk();
        $this->assertSame(['protector'], array_column($this->item(self::TEST, 'Pixel 9')['repairOffers'], 'id'));
        $this->book(self::TEST, 'Pixel 9', ['cover'], 5999)->assertStatus(422);
        $this->assertSame([500], array_column($this->item(self::MAIN, 'Galaxy S24')['repairOffers'], 'price_pence')); // main website as it was
    }

    public function test_the_owner_changes_the_prices_in_the_pos_and_nobody_else_can(): void
    {
        $save = fn (array $v) => $this->post($this->pos('ra.website.repair-offers.prices'), $v + ['protector' => '9.99', 'cover' => '9.99', 'both' => '17.99']);
        foreach (['manager', 'staff', 'cashier'] as $role) { $this->actingAs($this->owner(190, $role)); $save([])->assertForbidden(); }
        $this->actingAs($this->owner(191)); $save([])->assertNotFound();
        $this->get($this->pos('ra.website.repair-offers'))->assertOk()->assertDontSee('Prices for every phone and tablet')->assertSee('Offer screen protector');
        $this->actingAs($this->owner());
        $this->get($this->pos('ra.website.repair-offers'))->assertOk()->assertSee('Prices for every phone and tablet')->assertSee('value="17.99"', false)->assertSee('iPad cover');
        $save(['both' => '25'])->assertSessionHasErrors('both');
        $save(['cover' => ''])->assertSessionHasErrors('both');
        $save(['protector' => '-1'])->assertSessionHasErrors('protector');
        $this->assertSame(0, DB::table('ra_repair_booking_prices')->count());
        $save(['protector' => '8.50', 'both' => '15'])->assertSessionHasNoErrors();
        $this->assertSame(['protector' => 850, 'cover' => 999, 'both' => 1500], Offers::prices(190));
        $this->assertSame(['protector' => 999, 'cover' => 999, 'both' => 1799], Offers::prices(191));
        $this->book(self::TEST, 'Galaxy S24', ['protector', 'cover'], 6500)->assertOk();
        $this->book(self::TEST, 'Galaxy S24', ['protector', 'cover'], 6799)->assertStatus(422); // a page opened before the change
        $save(['cover' => '', 'both' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['protector'], array_column($this->item(self::TEST, 'Galaxy S24')['repairOffers'], 'id'));
    }

    public function test_one_model_can_be_switched_off_priced_and_put_back(): void
    {
        $this->actingAs($this->owner());
        $save = fn (array $v) => $this->post($this->pos('ra.website.repair-offers.update', $this->models[190]['Galaxy S24']), $v)->assertSessionHasNoErrors();
        $ids = fn () => array_column($this->item(self::TEST, 'Galaxy S24')['repairOffers'], 'price_pence', 'id');
        $save(['protector_mode' => 'off', 'protector' => '', 'cover_mode' => 'shop', 'cover' => '']);
        $this->assertSame(['cover' => 999], $ids());
        $this->get($this->pos('ra.website.repair-offers'))->assertOk();
        $save(['protector_mode' => 'own', 'protector' => '12', 'cover_mode' => 'shop', 'cover' => '']);
        $this->assertSame(['protector' => 600, 'cover' => 999], $ids());
        $save(['protector_mode' => 'shop', 'protector' => '', 'cover_mode' => 'shop', 'cover' => '']);
        $this->assertSame(['protector' => 999, 'cover' => 999], $ids());
        $this->post($this->pos('ra.website.repair-offers.update', $this->models[191]['Galaxy S24']), ['protector_mode' => 'off'])->assertNotFound();
    }

    public function test_which_devices_count(): void
    {
        foreach ([['Mobile Phones', 'iPhone 16', 'phone'], ['Tablets', 'Galaxy Tab A9', 'tablet'], ['iPads', 'Pro 11', 'iPad'], ['Phones', 'iPad Mini', 'iPad'], ['Tablets', 'Surface Go', 'tablet'],
            ['Laptops', 'MacBook Air', null], ['Smartwatches', 'Watch 9', null], ['Gaming', 'Switch Lite', null], ['Headphones', 'AirPods Max', null], ['Gaming Consoles', 'Xbox', null]] as [$type, $model, $want])
            $this->assertSame($want, Offers::device($type, $model), $model);
    }
}
