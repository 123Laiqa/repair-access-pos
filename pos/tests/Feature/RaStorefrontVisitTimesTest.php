<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\{RaWebsiteSettings, StorefrontRequests};
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Mail};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Website visits follow each branch's own opening hours, in the picker and when the booking is sent. Synthetic shops only. */
class RaStorefrontVisitTimesTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $a; private int $b; private int $none; private int $other; private string $model;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-26 08:00', 'Europe/London'));
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = fn ($s) => DB::table('ra_shops')->insertGetId(['name' => "Synthetic $s", 'slug' => "synthetic-$s", 'contact_email' => "$s@example.test", 'status' => 'approved'] + $now);
        $branch = fn ($s, $n) => DB::table('ra_branches')->insertGetId(['ra_shop_id' => $s, 'name' => $n, 'city' => 'Testtown', 'postcode' => 'ZZ1 1ZZ', 'is_active' => 1] + $now);
        $this->shop = $shop('one'); $this->a = $branch($this->shop, 'A'); $this->b = $branch($this->shop, 'B'); $this->none = $branch($this->shop, 'No hours');
        $this->other = $branch($shop('two'), 'Other shop');
        DB::table('ra_shops')->where('id', $this->shop)->update(['main_branch_id' => $this->a]);
        // Weekdays and Saturday 10:00-19:00, Sunday 11:00-17:00.
        $this->hours($this->a, array_fill(1, 6, ['10:00', '19:00']) + [7 => ['11:00', '17:00']]);
        $this->hours($this->b, [1 => ['12:00', '14:00']]);
        $this->hours($this->other, array_fill(1, 7, ['10:00', '19:00']));
        $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Phones'] + $now);
        $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $this->shop, 'device_type_id' => $type, 'name' => 'Sample'] + $now);
        $device = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $this->shop, 'brand' => 'Sample', 'model' => 'Sample Phone 1', 'active' => 1, 'device_type_id' => $type, 'device_brand_id' => $brand] + $now);
        DB::table('ra_repair_services')->insert(['ra_shop_id' => $this->shop, 'device_brand' => 'Sample', 'device_model' => 'Sample Phone 1', 'repair_name' => 'Battery', 'model_key' => 'sample-phone-1', 'repair_key' => 'battery',
            'price_pence' => 11000, 'is_active' => 1, 'publish_website' => true, 'device_id' => $device] + $now);
        $this->model = 'repair-'.$device;
        StorefrontTenant::reset();
        StorefrontTenant::use($this->shop, $this->a, 'testweb.example.test');
    }

    protected function tearDown(): void { StorefrontTenant::reset(); Carbon::setTestNow(); parent::tearDown(); }

    private function hours(int $branch, array $open): void
    {
        foreach (range(1, 7) as $d) DB::table('ra_branch_hours')->updateOrInsert(['ra_branch_id' => $branch, 'weekday' => $d],
            ['closed' => !isset($open[$d]), 'opens' => $open[$d][0] ?? null, 'closes' => $open[$d][1] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branches')->where('id', $branch)->update(['hours_structured' => 1]);
    }

    private function book(string $visit, array $over = []): array
    {
        return StorefrontRequests::submit($over + ['key' => (string) Str::uuid(), 'type' => 'repair', 'name' => 'Sam Sample', 'email' => Str::random(8).'@example.test', 'phone' => '07700900123',
            'terms' => true, 'method' => 'store', 'branch' => $this->a, 'model' => $this->model, 'service' => 'Battery', 'visit' => $visit, 'total' => 11000]);
    }

    private function refused(string $visit, string $text, array $over = []): void
    {
        $before = [DB::table('ra_public_repair_requests')->count(), StorefrontRequests::table()->count()];
        try { $this->book($visit, $over); $this->fail("$visit was accepted"); }
        catch (ValidationException $e) { $this->assertStringContainsString($text, json_encode($e->errors())); }
        $this->assertSame($before, [DB::table('ra_public_repair_requests')->count(), StorefrontRequests::table()->count()]);
        Mail::assertNothingOutgoing();
    }

    private function times(int $branch, string $from): \Illuminate\Http\JsonResponse
    {
        return \App\Http\Controllers\RaDedicatedStorefrontController::visitTimes(Request::create('/shop-catalogue.php', 'GET', ['times' => '1', 'branch' => $branch, 'from' => $from]), $this->shop);
    }

    public function test_the_picker_offers_only_the_branch_opening_hours(): void
    {
        $r = $this->times($this->a, '2026-12-27')->getData(true);
        $this->assertTrue($r['hours']);
        $this->assertCount(7, $r['days']);
        $sunday = $r['days']['2026-12-27'];
        $this->assertSame(['11:00', '16:30', 12], [$sunday[0], end($sunday), count($sunday)]);
        $monday = $r['days']['2026-12-28'];
        $this->assertSame(['10:00', '18:30'], [$monday[0], end($monday)]);
        $b = $this->times($this->b, '2026-12-27')->getData(true)['days'];
        $this->assertSame([], $b['2026-12-27']);
        $this->assertSame(['12:00', '12:30', '13:00', '13:30'], $b['2026-12-28']);
        // No hours saved: no times, and the page is told why. Another shop's branch, a bad date and past dates give nothing.
        $none = $this->times($this->none, '2026-12-27')->getData(true);
        $this->assertFalse($none['hours']);
        $this->assertSame([], array_merge(...array_values($none['days'])));
        $this->assertSame(422, $this->times($this->other, '2026-12-27')->status());
        $this->assertSame(422, $this->times($this->a, 'tomorrow')->status());
        $this->assertSame([], $this->times($this->a, '2026-12-20')->getData(true)['days']['2026-12-20']);
        // Today: times already gone are hidden.
        Carbon::setTestNow(Carbon::parse('2026-12-28 15:10', 'Europe/London'));
        $this->assertSame('15:30', $this->times($this->a, '2026-12-28')->getData(true)['days']['2026-12-28'][0]);
    }

    public function test_a_booking_must_be_a_free_time_in_the_branch_hours(): void
    {
        foreach (['2026-12-27 09:00', '2026-12-27 10:30', '2026-12-27 17:00', '2026-12-28 11:10', '2026-12-25 11:00', '2027-06-01 11:00'] as $v) $this->refused($v, 'no longer available');
        $this->refused('2026-12-28 25:99', 'valid visit time');
        $this->refused('2026-12-27 11:00', 'no longer available', ['branch' => $this->b]);
        $this->refused('2026-12-28 11:00', 'does not take visit times online', ['branch' => $this->none]);
        $this->refused('2026-12-28 11:00', 'active branch', ['branch' => $this->other]);
        config(['ra_website_widget.appointments_enabled' => true]);
        DB::table('ra_branch_blocked_dates')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a, 'blocked_on' => '2026-12-29', 'created_at' => now(), 'updated_at' => now()]);
        $this->refused('2026-12-29 11:00', 'no longer available');

        $r = $this->book('2026-12-27 11:00');
        $this->assertSame(11000, (int) $r['total']);
        $row = DB::table('ra_public_repair_requests')->where('reference', $r['ref'])->first();
        $this->assertSame(['2026-12-27 11:00:00', 'in_store'], [substr($row->appointment_at, 0, 19), $row->service_method]);
        $this->assertStringContainsString('Preferred UK visit: 2026-12-27 11:00', $row->issue);
    }

    public function test_a_taken_time_is_gone_until_the_booking_is_declined_and_a_repeat_returns_the_same_booking(): void
    {
        $same = ['key' => (string) Str::uuid(), 'email' => 'sam@example.test'];
        $first = $this->book('2026-12-28 10:00', $same);
        $this->assertNotContains('10:00', $this->times($this->a, '2026-12-28')->getData(true)['days']['2026-12-28']);
        try { $this->book('2026-12-28 10:00'); $this->fail(); } catch (ValidationException $e) { $this->assertStringContainsString('no longer available', $e->getMessage()); }
        $this->assertSame(1, DB::table('ra_public_repair_requests')->count());
        Carbon::setTestNow(Carbon::parse('2026-12-29 12:00', 'Europe/London'));
        $this->assertSame($first['ref'], $this->book('2026-12-28 10:00', $same)['ref']);
        Carbon::setTestNow(Carbon::parse('2026-12-26 08:00', 'Europe/London'));
        DB::table('ra_public_repair_requests')->update(['status' => 'declined']);
        $this->assertContains('10:00', $this->times($this->a, '2026-12-28')->getData(true)['days']['2026-12-28']);
        $this->book('2026-12-28 10:00');
    }

    public function test_summer_time_is_stored_in_utc_and_capacity_is_respected(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-20 08:00', 'Europe/London'));
        DB::table('ra_branches')->where('id', $this->a)->update(['slot_capacity' => 2]);
        $at = fn ($r) => substr(DB::table('ra_public_repair_requests')->where('reference', $r['ref'])->value('appointment_at'), 0, 16);
        $this->assertSame('2027-03-27 10:00', $at($this->book('2027-03-27 10:00')));
        $this->assertSame('2027-03-28 10:00', $at($this->book('2027-03-28 11:00')));
        $this->book('2027-03-28 11:00');
        $this->refusedAfter('2027-03-28 11:00');
    }

    private function refusedAfter(string $visit): void
    {
        try { $this->book($visit); $this->fail(); } catch (ValidationException $e) { $this->assertStringContainsString('no longer available', $e->getMessage()); }
    }

    public function test_the_checkout_links_to_the_shops_own_pages(): void
    {
        $this->assertSame(['terms' => null, 'privacy' => null], RaWebsiteSettings::policies($this->shop));
        $owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'o@example.test', 'password' => 'x', 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $svc = app(RaWebsiteSettings::class);
        $svc->saveSite($this->shop, ['name' => 'Synthetic one', 'terms_url' => 'https://shop.example.test/terms', 'privacy_url' => 'https://shop.example.test/privacy'], $owner->id);
        // Saving other settings without these fields keeps them.
        $svc->saveSite($this->shop, ['name' => 'Synthetic one'], $owner->id);
        $links = ['terms' => 'https://shop.example.test/terms', 'privacy' => 'https://shop.example.test/privacy'];
        $this->assertSame($links, app(\App\Http\Controllers\RaDedicatedStorefrontController::class)->profileFor($this->shop)['policies']);
        try { $svc->saveSite($this->shop, ['name' => 'Synthetic one', 'terms_url' => 'javascript:alert(1)'], $owner->id); $this->fail(); } catch (ValidationException) {}
        DB::table('ra_shops')->where('id', $this->shop)->update(['terms_url' => 'http://shop.example.test/x']);
        $this->assertNull(RaWebsiteSettings::policies($this->shop)['terms']);
        DB::table('ra_shops')->where('id', $this->shop)->update(['terms_url' => $links['terms']]);
        $r = $this->book('2026-12-28 10:00');
        $this->assertSame($links, json_decode(StorefrontRequests::table()->where('reference', $r['ref'])->value('details'), true)['policies']);
    }

    public function test_no_website_page_keeps_a_fixed_list_of_times(): void
    {
        foreach (['views/ra/website/dedicated-shop.html', 'storefront-themes/phonelabs-v3/1.0.0/index.html'] as $f) {
            $html = file_get_contents(resource_path($f));
            $this->assertStringContainsString("times=1&branch=", $html, $f);
            $this->assertDoesNotMatchRegularExpression("/const (times|slots)=/", $html, $f);
            $this->assertStringNotContainsString('will be connected before launch', $html, $f);
        }
    }
}
