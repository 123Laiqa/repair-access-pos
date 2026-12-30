<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaLocalBookingPage;
use App\Services\RaServiceQuote;
use App\Services\StorefrontRequests;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

// Address list and collection time on the website of a shop using the local postcode service; every other shop unchanged.
class RaLocalBookingPageTest extends TestCase
{
    use RefreshDatabase;

    private array $shops = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(['lookup.xyzmart.shop/*' => fn ($r) => Http::response(['status' => 'ok', 'source' => 'local_index', 'postcode' => 'BB11 1AA', 'manual_entry' => true,
            'addresses' => [['line1' => '4 Sample Street', 'town' => 'Sampleton', 'postcode' => 'BB11 1AA', 'label' => 'x']],
            'postcode_location' => ['latitude' => 53.8458, 'longitude' => -2.24332, 'source' => 'ONSPD_NOV_2026_GB', 'approximate' => true]])]);
        config(['ra_website_home.enabled' => true, 'ra_website_home.repair_modes_enabled' => true]);
        $this->travelTo(now('Europe/London')->next('Monday')->setTime(8, 0)->utc());
        foreach (['pilot', 'other'] as $name) {
            $shop = RaShop::query()->forceCreate(['id'=>$name==='pilot'?3:4,'name' => ucfirst($name), 'slug' => $name, 'contact_email' => "$name@example.test", 'status' => 'approved']);
            $branch = RaBranch::create(['ra_shop_id' => $shop->id, 'name' => 'Main', 'is_active' => true]);
            DB::table('ra_branches')->where('id', $branch->id)->update(['latitude' => 53.7891, 'longitude' => -2.24332, 'hours_structured' => true, 'slot_minutes' => 60, 'slot_capacity' => 1]);
            for ($d = 1; $d <= 7; $d++) DB::table('ra_branch_hours')->insert(['ra_branch_id' => $branch->id, 'weekday' => $d, 'opens' => '09:00', 'closes' => '12:00', 'closed' => false]);
            $now = ['created_at' => now(), 'updated_at' => now()];
            $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Phones'] + $now);
            $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop->id, 'device_type_id' => $type, 'name' => 'Sample'] + $now);
            $device = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop->id, 'brand' => 'Sample', 'model' => 'Sample Phone', 'active' => 1, 'device_type_id' => $type, 'device_brand_id' => $brand] + $now);
            DB::table('ra_repair_services')->insert(['ra_shop_id' => $shop->id, 'device_brand' => 'Sample', 'device_model' => 'Sample Phone', 'repair_name' => 'Screen', 'model_key' => 'sample-phone',
                'repair_key' => 'screen', 'price_pence' => 8000, 'is_active' => 1, 'publish_website' => true, 'device_id' => $device] + $now);
            $q = app(RaServiceQuote::class);
            $q->saveMethods($shop->id, ['repair' => ['in_store' => ['enabled' => 1], 'postal' => ['enabled' => 1, 'charge_enabled' => 1], 'collection' => ['enabled' => 1, 'charge_enabled' => 1]]]);
            $q->saveCharges($shop->id, ['postal_repair' => ['price' => '10', 'active' => 1]]);
            $q->saveBands($shop->id, 'collect_my_device', [['min' => 0, 'max' => 3, 'price' => '0'], ['min' => 3, 'max' => 5, 'price' => '10']]);
            $this->shops[$name] = [$shop->id, $branch->id, $device];
        }
        config(['ra_postcode.local_enabled' => true, 'ra_postcode.local_shops' => (string) $this->shops['pilot'][0]]);
        $this->bind('pilot');
    }

    protected function tearDown(): void { StorefrontTenant::reset(); parent::tearDown(); }

    private function bind(string $name): void { StorefrontTenant::reset(); StorefrontTenant::use($this->shops[$name][0], $this->shops[$name][1]); }

    private function book(string $method, string $shop = 'pilot', array $over = []): array
    {
        return StorefrontRequests::submit(array_filter(array_replace(['key' => (string) Str::uuid(), 'type' => 'repair', 'name' => 'Sample Person', 'email' => Str::random(6).'@example.test', 'phone' => '07700900012',
            'terms' => true, 'method' => $method, 'model' => 'repair-'.$this->shops[$shop][2], 'service' => 'Screen', 'total' => 9000,
            'fulfilment' => ['mode' => $method === 'collect' ? 'collect_return' : 'postal'] + ($method === 'postal' ? ['serviceKey' => 'standard'] : []),
            'address' => ['house' => '4', 'street' => 'Sample Street', 'town' => 'Sampleton', 'postcode' => 'BB11 1AA']], $over), fn ($v) => $v !== null));
    }

    private function refused(callable $do, string $words): void
    {
        try { $do(); $this->fail('Expected a refusal: '.$words); }
        catch (ValidationException $e) { $this->assertStringContainsString($words, implode(' ', collect($e->errors())->flatten()->all())); }
    }

    public function test_only_the_chosen_shop_gets_a_changed_page(): void
    {
        $page = file_get_contents(resource_path('views/ra/website/dedicated-shop.html'));
        $this->assertSame($page, RaLocalBookingPage::apply($page, $this->shops['other'][0]));
        $new = RaLocalBookingPage::apply($page, $this->shops['pilot'][0]);
        $this->assertStringContainsString('data-address-pick', $new);
        $this->assertStringContainsString("if(!post&&(!way||way==='collect'))d.visit=", $new);
        $this->assertStringNotContainsString('__RA_LOCAL_BOOKING__', $new);
        // A page this was not written for is served as it is, never half changed.
        $this->assertSame('<p>Another design</p>', RaLocalBookingPage::apply('<p>Another design</p>', $this->shops['pilot'][0]));
        config(['ra_postcode.local_enabled' => false]);
        $this->assertSame($page, RaLocalBookingPage::apply($page, $this->shops['pilot'][0]));
    }

    public function test_collection_asks_for_a_free_time_and_never_calls_it_confirmed(): void
    {
        $day = now('Europe/London')->addDay()->format('Y-m-d');
        $quote = StorefrontRequests::repairQuote(['method' => 'collect', 'address' => ['postcode' => 'BB11 1AA']]);
        $this->assertSame(1000, $quote['feePence']);
        $this->assertEqualsWithDelta(3.92, $quote['miles'], 0.02);
        $this->refused(fn () => $this->book('collect'), 'Choose a collection time');
        $this->refused(fn () => $this->book('collect', 'pilot', ['visit' => 'walk-in']), 'Choose a collection time');
        $this->refused(fn () => $this->book('collect', 'pilot', ['visit' => "$day 03:00"]), '');
        $r = $this->book('collect', 'pilot', ['visit' => "$day 10:00"]);
        $row = DB::table('ra_public_repair_requests')->where('reference', $r['ref'])->first();
        $this->assertSame(['collection', 'pending', 1000], [$row->service_method, $row->status, (int) $row->fee_pence]);
        $this->assertSame("$day 10:00", \Carbon\Carbon::parse($row->appointment_at, 'UTC')->setTimezone('Europe/London')->format('Y-m-d H:i'));
        $this->assertStringContainsString("Collection time asked for, not confirmed: $day 10:00", $row->issue);
        $saved = json_decode(DB::table('ra_storefront_requests')->where('reference', $r['ref'])->value('details'), true);
        $this->assertSame("$day 10:00", $saved['repair_fulfilment']['requested_time']);
        // The time is now taken, for collections and store visits alike.
        $this->refused(fn () => $this->book('collect', 'pilot', ['visit' => "$day 10:00"]), 'no longer available');
        $this->assertSame(1, DB::table('ra_public_repair_requests')->count());
    }

    public function test_postal_keeps_its_charge_and_takes_no_time(): void
    {
        $r = $this->book('postal');
        $this->assertSame(9000, $r['total']);
        $this->assertNull(DB::table('ra_public_repair_requests')->where('reference', $r['ref'])->value('appointment_at'));
        $this->refused(fn () => $this->book('postal', 'pilot', ['visit' => now()->addDay()->format('Y-m-d').' 10:00']), 'visit');
    }

    public function test_other_shops_book_collection_as_before(): void
    {
        $this->bind('other');
        Http::fake(['api.postcodes.io/*' => Http::response(['status' => 200, 'result' => ['postcode' => 'BB11 1AA', 'latitude' => 53.8458, 'longitude' => -2.24332]])]);
        $this->assertArrayNotHasKey('miles', StorefrontRequests::repairQuote(['method' => 'collect', 'address' => ['postcode' => 'BB11 1AA']]));
        $this->refused(fn () => $this->book('collect', 'other', ['visit' => now()->addDay()->format('Y-m-d').' 10:00']), 'visit');
        $this->assertSame('collect', $this->book('collect', 'other')['method']);
    }
}
