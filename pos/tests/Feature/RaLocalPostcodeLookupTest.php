<?php

namespace Tests\Feature;

use App\Http\Controllers\RaWebsitePublicApiController;
use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaLocalPostcodeLookup;
use App\Services\RaPostcodeLookup;
use App\Services\RaServiceQuote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RaLocalPostcodeLookupTest extends TestCase
{
    use RefreshDatabase;

    private function shop(string $slug): RaShop
    {
        return RaShop::query()->forceCreate(['id'=>$slug==='pilot-b'?4:3,'name' => 'Synthetic '.$slug, 'slug' => $slug, 'contact_email' => "$slug@example.test", 'status' => 'approved']);
    }

    private function body(string $postcode, array $addresses, ?array $point, bool $unverified = false): array
    {
        return ['status' => $addresses ? 'ok' : 'no_matches', 'source' => 'local_index', 'postcode' => $postcode, 'addresses' => $addresses,
            'postcode_location' => $point, 'postcode_unverified' => $unverified, 'manual_entry' => true, 'dataset_version' => 'test-epoch'];
    }

    private function point(): array
    {
        return ['latitude' => 53.789, 'longitude' => -2.245, 'source' => 'ONSPD_NOV_2026_GB', 'quality' => 1, 'approximate' => true];
    }

    private function fake(): void
    {
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $p = parse_url($request->url()); parse_str($p['query'] ?? '', $q);
            if (($p['host'] ?? '') === 'api.postcodes.io') {
                return Http::response(['result' => ['postcode' => 'BB11 1ZZ', 'latitude' => 53.789, 'longitude' => -2.245, 'admin_district' => 'Legacy']], 200);
            }
            if (($p['host'] ?? '') !== 'lookup.xyzmart.shop') throw new \RuntimeException('Unexpected provider.');
            if (($p['path'] ?? '') === '/autocomplete.php') return Http::response(['status' => 'ok', 'source' => 'local_index', 'postcodes' => ['BB11 1ZZ', 'BB11 1AA'], 'manual_entry' => true], 200);
            return match ($q['postcode'] ?? '') {
                'BB111ZZ' => Http::response($this->body('BB11 1ZZ', [['line1' => '1 Sample Street', 'town' => 'Sampleton', 'postcode' => 'BB11 1ZZ']], $this->point()), 200),
                'B664RX' => Http::response($this->body('B66 4RX', [], $this->point()), 200),
                'BT999ZZ', 'BB999ZZ' => Http::response($this->body(substr($q['postcode'], 0, -3).' '.substr($q['postcode'], -3), [], null, true), 200),
                'L11AA' => Http::response($this->body('BB11 1ZZ', [], $this->point()), 200), // mismatched postcode
                default => Http::response(['status' => 'unavailable'], 503),
            };
        });
    }

    public function test_explicit_pilot_uses_local_addresses_prefix_and_cache_without_external_fallback(): void
    {
        $a = $this->shop('pilot-a'); $b = $this->shop('pilot-b'); $this->fake();
        config(['ra_postcode.local_enabled' => false, 'ra_postcode.local_shops' => (string) $a->id, 'ra_postcode.dataset_epoch' => 'synthetic']);
        $lookup = app(RaPostcodeLookup::class); $local = app(RaLocalPostcodeLookup::class);
        $this->assertSame('Legacy', $lookup->lookup('BB11 1ZZ', $a->id)['district']);
        config(['ra_postcode.local_enabled' => true]);
        $this->assertNull($lookup->lookup('BB11 1ZZ', $a->id)['district']); // old provider cache not reused
        $this->assertSame('Legacy', $lookup->lookup('BB11 1ZZ', $b->id)['district']);
        $this->assertCount(2, Http::recorded()); // separate provider cache; repeated lookup below uses local
        $this->assertSame('Sampleton', $local->address('BB11 1ZZ', $a->id)['addresses'][0]['town']);
        $this->assertCount(2, Http::recorded());
        config(['ra_postcode.local_shops' => $a->id.','.$b->id]);
        $this->assertFalse($local->address('BB11 1ZZ', $b->id)['postcode_verified']);
        $this->assertFalse(RaLocalPostcodeLookup::enabledFor($a->id));
        $this->assertCount(2, Http::recorded()); // malformed/unapproved cohort cannot activate either shop; signed multi-tenant cache separately tested.
        config(['ra_postcode.local_shops' => (string) $a->id]);
        $resp = RaWebsitePublicApiController::postcodeResponse($lookup, 'BB11', $a->id, true);
        $this->assertSame(['BB11 1ZZ', 'BB11 1AA'], $resp->getData(true)['postcodes']);
        $resp = RaWebsitePublicApiController::postcodeResponse($lookup, 'BB11 1ZZ', $a->id);
        $this->assertTrue($resp->getData(true)['manual_entry']);
        $this->assertSame('1 Sample Street', $resp->getData(true)['data']['addresses'][0]['line1']);
        $resp = RaWebsitePublicApiController::postcodeResponse($lookup, 'B66 4RX', $a->id);
        $this->assertSame(200, $resp->getStatusCode());
        $this->assertSame([], $resp->getData(true)['addresses']);
        $this->assertTrue($resp->getData(true)['data']['postcode_verified']);
        $resp = RaWebsitePublicApiController::postcodeResponse($lookup, 'BT99 9ZZ', $a->id);
        $this->assertSame(200, $resp->getStatusCode());
        $this->assertFalse($resp->getData(true)['data']['postcode_verified']);
        $this->assertNull($resp->getData(true)['data']['latitude']);
        $this->assertFalse($lookup->lookup('BT99 9ZZ', $a->id));
        $this->assertNull($lookup->lookup('invalid', $a->id));
        $resp = RaWebsitePublicApiController::postcodeResponse($lookup, 'M1 1AA', $a->id);
        $this->assertSame(503, $resp->getStatusCode());
        $this->assertTrue($resp->getData(true)['manual_entry']);
        $this->assertSame('unavailable', $local->address('L1 1AA', $a->id)['kind']);
        $legacy = collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'api.postcodes.io'));
        $this->assertCount(1, $legacy);
    }

    public function test_local_pilot_requires_approved_coverage_and_ignores_client_distance(): void
    {
        $a = $this->shop('quote-a'); $this->fake();
        config(['ra_postcode.local_enabled' => true, 'ra_postcode.local_shops' => (string) $a->id, 'ra_postcode.dataset_epoch' => 'quote-test']);
        $branch = RaBranch::create(['ra_shop_id' => $a->id, 'name' => 'Synthetic branch', 'is_active' => true]);
        DB::table('ra_branches')->where('id', $branch->id)->update(['postcode' => 'BB11 1ZZ', 'latitude' => null, 'longitude' => null]);
        $q = app(RaServiceQuote::class);
        $q->saveMethods($a->id, ['repair' => ['in_store' => ['enabled' => 1, 'charge_enabled' => 0], 'postal' => ['enabled' => 1, 'charge_enabled' => 1],
            'collection' => ['enabled' => 1, 'charge_enabled' => 1], 'on_site' => ['enabled' => 1, 'charge_enabled' => 0]]]);
        $this->assertFalse($q->quote($a->id, 'repair', 'collection', ['postcode' => 'BB11 1ZZ', 'miles' => 0])['available']);
        $this->assertFalse($q->quote($a->id, 'repair', 'postal', ['postcode' => 'BB11 1ZZ'])['available']);
        $q->saveCharges($a->id, ['postal_repair' => ['price' => '10.00', 'active' => 1]]);
        $this->assertSame(1000, $q->quote($a->id, 'repair', 'postal', ['postcode' => 'BT99 9ZZ'])['fee_pence']);
        DB::table('ra_postcode_tariffs')->insert(['ra_shop_id' => $a->id, 'booking_type' => 'collect_my_device', 'postcode_prefix' => 'BB11',
            'price_pence' => 1200, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(1200, $q->quote($a->id, 'repair', 'collection', ['postcode' => 'BB11 1ZZ', 'town' => 'Fake', 'miles' => 0])['fee_pence']);
        $this->assertFalse($q->quote($a->id, 'repair', 'collection', ['postcode' => 'BB99 9ZZ', 'town' => 'Sampleton', 'miles' => 0])['available']);
        $q->saveTowns($a->id, 'fix_at_my_address', [['town' => 'Sampleton', 'price' => '0']]);
        $this->assertFalse($q->quote($a->id, 'repair', 'on_site', ['postcode' => 'BB11 1ZZ', 'town' => 'Sampleton', 'miles' => 0])['available']);
        $q->saveBands($a->id, 'fix_at_my_address', [['up_to' => 2, 'price' => '0']]);
        $this->assertIsArray($q->branchPin($a->id, $branch->id));
        $result = $q->quote($a->id, 'repair', 'on_site', ['postcode' => 'BB11 1ZZ', 'miles' => 10000, 'latitude' => 0, 'longitude' => 0, 'branch_id' => $branch->id]);
        $this->assertTrue($result['available']); $this->assertSame(0, $result['fee_pence']);
        $this->assertFalse($q->quote($a->id, 'repair', 'on_site', ['postcode' => 'M1 1AA', 'miles' => 0, 'latitude' => 53.789, 'longitude' => -2.245, 'branch_id' => $branch->id])['available']);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.postcodes.io'));
    }
}
