<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** SPT's part views: a number for each part and day, only from SPT's own website, nothing about who looked. Made-up records only. */
class RaSptPartViewsTest extends TestCase
{
    use RefreshDatabase;

    private int $spt; private int $other; private bool $down = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-29 12:00:00');
        foreach (['spt', 'other'] as $s) $this->$s = DB::table('ra_shops')->insertGetId(['name' => "Sample $s", 'slug' => $s, 'contact_email' => "$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        config(['ra_spt.enabled' => true, 'ra_spt.part_views' => true, 'ra_spt.shop_ids' => [$this->spt], 'ra_spt.base_url' => 'https://spt-api.example.test/api', 'ra_identity.mfa_enforce' => false]);
        $p = fn ($n, $name, $model, $cat, $brand) => ['_id' => str_pad((string) $n, 24, 'a', STR_PAD_LEFT), 'sku' => "DIS-$n", 'name' => $name, 'category' => $cat, 'model' => ['name' => $model], 'brand' => ['name' => $brand], 'prices' => ['x' => 99]];
        Http::fake(fn ($r) => $this->down ? Http::response('', 502) : Http::response(['data' => str_ends_with($r->url(), '/products')
            ? [$p(1, 'OLED With Frame', 'Sample A33', 'Display', 'Samsung'), $p(2, 'Sample 15 Battery', 'Sample 15', 'Parts', 'Apple'), $p(3, '<b>HD</b>', 'Sample 13', 'Display', 'Apple')] : []]));
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->assertSame(3, app(\App\Services\Spt\RaSptPartViews::class)->refresh());
    }

    private function user(string $role, ?int $shop = null): User
    {
        return User::query()->forceCreate(['name' => $role, 'email' => uniqid().'@example.test', 'password' => bcrypt('x'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop ?? $this->spt]);
    }

    private function look(string $sku, ?string $origin = 'https://sptmanchester.co.uk')
    {
        return $this->call('POST', '/pos/spt-site/part-view', [], [], [], array_filter(['HTTP_ORIGIN' => $origin, 'CONTENT_TYPE' => 'text/plain;charset=UTF-8']), $sku)->assertNoContent();
    }

    public function test_the_website_adds_one_for_each_view_and_keeps_nothing_about_the_visitor(): void
    {
        $r = $this->look('DIS-1');
        $this->assertSame([], $r->headers->getCookies());
        $this->assertSame('https://sptmanchester.co.uk', $r->headers->get('Access-Control-Allow-Origin'));
        $this->assertSame('https://sptmanchester.co.uk', $this->look('DIS-1', 'https://elsewhere.example')->headers->get('Access-Control-Allow-Origin'));
        $this->look(' dis-1 '); $this->look('DIS-2');
        $this->travelTo('2026-12-29 23:59:00'); $this->look('DIS-1');
        $this->travelTo('2026-12-30 00:01:00'); $this->look('DIS-1');
        $this->assertSame([['2026-12-29', 3], ['2026-12-30', 1]], DB::table('ra_spt_part_views')->where('sku', 'DIS-1')->orderBy('day')->get()->map(fn ($x) => [substr($x->day, 0, 10), (int) $x->views])->all());
        $this->assertSame(['id', 'ra_shop_id', 'day', 'part_id', 'sku', 'name', 'model', 'category', 'brand', 'views'], array_keys((array) DB::table('ra_spt_part_views')->first()));
        // A July evening after 11pm UTC is already the next UK day.
        $this->travelTo('2027-07-01 23:30:00'); $this->look('DIS-2');
        $this->assertSame(1, DB::table('ra_spt_part_views')->whereDate('day', '2027-07-02')->count());
    }

    public function test_other_websites_unknown_parts_and_the_switch_count_nothing(): void
    {
        $this->look('DIS-1', 'https://elsewhere.example.test'); $this->look('DIS-1', null); $this->look('NOPE'); $this->look(''); $this->look(str_repeat('x', 5000)); $this->look("\xff\xfe");
        config(['ra_spt.part_views' => false]); $this->look('DIS-1');
        $this->assertSame(0, DB::table('ra_spt_part_views')->count());
        $this->actingAs($this->user('owner'))->get(route('ra.spt.part-views'))->assertNotFound();
    }

    public function test_views_still_count_while_spt_does_not_answer(): void
    {
        $this->down = true;
        $this->assertSame(0, app(\App\Services\Spt\RaSptPartViews::class)->refresh());
        $sent = count(Http::recorded());
        $this->look('DIS-1');
        $this->look('DIS-1'); $this->look('DIS-2');
        $this->assertSame(3, (int) DB::table('ra_spt_part_views')->sum('views'));
        $this->assertCount($sent, Http::recorded(), 'A view must not wait for SPT.');
    }

    public function test_the_page_lists_the_most_viewed_first_with_search_filters_dates_and_order(): void
    {
        $row = fn ($n, $day, $v, $name, $model, $cat, $brand, $shop) => DB::table('ra_spt_part_views')->insert(['ra_shop_id' => $shop, 'day' => $day, 'part_id' => str_pad((string) $n, 24, 'a', STR_PAD_LEFT), 'sku' => "DIS-$n", 'name' => $name, 'model' => $model, 'category' => $cat, 'brand' => $brand, 'views' => $v]);
        $row(1, '2026-12-29', 200, 'OLED With Frame', 'Sample A33', 'Display', 'Samsung', $this->spt); $row(1, '2026-12-01', 100, 'OLED With Frame', 'Sample A33', 'Display', 'Samsung', $this->spt);
        $row(2, '2026-12-28', 280, 'Sample 15 Battery', 'Sample 15', 'Parts', 'Apple', $this->spt); $row(3, '2026-12-28', 1, '<b>HD</b>', 'Sample 13', 'Display', 'Apple', $this->spt);
        $row(3, '2026-11-01', 999, 'Old', 'Sample 13', 'Display', 'Apple', $this->spt); $row(9, '2026-12-28', 777, 'Another shop part', '', 'Display', 'Apple', $this->other);
        $this->actingAs($this->user('owner'));
        $url = fn (array $q = []) => route('ra.spt.part-views', $q);
        $this->get($url())->assertOk()->assertSee('581')->assertSee('30 Nov to 29 Dec 2026')->assertSeeInOrder(['Viewed 300 times', 'Sample A33 OLED With Frame', '300 times', 'Sample 15 Battery', '280 times', 'Sample 13 &lt;b&gt;HD&lt;/b&gt;', '1 time'], false)
            ->assertDontSee('Another shop part')->assertDontSee('Sample 15 Sample 15')->assertDontSee('<b>HD</b>', false)->assertSee('aria-current="page"', false)->assertSee('The existing SPT app is not counted.')->assertSee('Counting started on 1 Nov 2026');
        $this->get($url(['q' => 'a33 oled']))->assertSee('1 to 1 of 1 part')->assertDontSee('280 times');
        $this->get($url(['category' => 'Parts']))->assertSee('280 times')->assertSee('1 to 1 of 1 part');
        $this->get($url(['brand' => 'Apple', 'sort' => 'least']))->assertSeeInOrder(['DIS-3', 'DIS-2'])->assertDontSee('DIS-1<', false);
        $this->get($url(['from' => '2026-12-29', 'to' => '2026-12-29']))->assertSee('200 times')->assertDontSee('280 times');
        $this->get($url(['q' => 'nothing like it']))->assertSee('No part matches your search.');
        $this->get($url(['from' => '2025-01-01', 'to' => '2025-01-02']))->assertSee('No parts were opened on these dates.');
        $this->get($url(['from' => 'x', 'to' => '9999-99-99', 'page' => '-4', 'sort' => 'zz']).'&q[]=1&brand[]=2')->assertOk()->assertSee('300 times');
        $this->get(route('ra.spt'))->assertSee('Part views');
    }

    public function test_only_spts_own_owner_or_manager_opens_it_and_the_practice_copy_shows_made_up_numbers(): void
    {
        $this->actingAs($this->user('cashier'))->get(route('ra.spt.part-views'))->assertForbidden();
        $this->actingAs($this->user('owner', $this->other))->get(route('ra.spt.part-views'))->assertNotFound();
        $this->actingAs($this->user('manager'))->get(route('ra.spt.part-views'))->assertOk()->assertSee('No views counted yet.');
        config(['ra_spt.sample_shop_ids' => [$this->other]]);
        $this->actingAs($this->user('owner', $this->other))->get(route('ra.spt.part-views'))->assertOk()->assertSee('Practice copy')->assertSee('iPhone 13 OLED screen')->assertSee('300 times');
    }
}
