<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Google Ads sample window, approved design 18 Dec 2026 (RA_MARKETING_GOOGLE_ADS_SAMPLE). */
class RaMarketingAdsSampleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $manager;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'Ads Phones', 'slug' => 'ads-phones', 'contact_email' => 'a@example.test', 'status' => 'approved'] + $now);
        $pending = DB::table('ra_shops')->insertGetId(['name' => 'Waiting Shop', 'slug' => 'waiting-shop', 'contact_email' => 'w@example.test', 'status' => 'pending'] + $now);
        $mk = fn ($role, $email, $s) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $s]);
        $this->owner = $mk('owner', 'owner@ads.test', $shop);
        $this->manager = $mk('manager', 'manager@ads.test', $shop);
        $this->other = $mk('owner', 'owner@waiting.test', $pending);
        config(['ra_marketing.enabled' => true]);
    }

    public function test_page_stays_off_until_switched_on(): void
    {
        $this->actingAs($this->owner)->get('/pos/marketing/google-ads')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/marketing')->assertOk()->assertDontSee('Google Ads calls');
        config(['ra_marketing.enabled' => false, 'ra_marketing.google_ads_sample' => true]);
        $this->actingAs($this->owner)->get('/pos/marketing/google-ads')->assertNotFound();
    }

    public function test_ten_sample_rows_with_drama_range_numbers_and_costs(): void
    {
        config(['ra_marketing.google_ads_sample' => true]);
        Http::fake();
        $html = $this->actingAs($this->owner)->get('/pos/marketing/google-ads')->assertOk()
            ->assertSee('Google Ads calls and visits')->assertSee('Sample data, not connected')->assertSee('Campaign')
            ->assertSee('Connect Google Ads')->assertSee('Mark as visited')->assertSee('Confirm this customer visited you yesterday')
            ->assertSee('Get directions')->assertSee('← Back to Marketing Studio')->getContent();
        $this->assertSame(10, substr_count($html, 'data-ads-row'));
        preg_match_all('/07\d{3} \d{6}/', $html, $m);
        $this->assertNotEmpty($m[0]);
        foreach ($m[0] as $n) {
            $this->assertMatchesRegularExpression('/^07700 900\d{3}$/', $n);
        }
        $this->assertStringNotContainsString('07xxx', $html);
        preg_match_all('/<b>(\d+)p<\/b>/', $html, $c);
        $this->assertCount(10, $c[1]);
        foreach ($c[1] as $p) {
            $this->assertGreaterThanOrEqual(50, (int) $p);
            $this->assertLessThanOrEqual(70, (int) $p);
        }
        $this->assertStringContainsString(now()->subDay()->format('j M'), $html);
        Http::assertNothingSent();
    }

    public function test_connect_only_links_when_google_ads_is_switched_on_for_the_owner(): void
    {
        config(['ra_marketing.google_ads_sample' => true]);
        $connect = route('ra.marketing.connect', 'google_ads');
        $this->assertStringNotContainsString($connect, $this->actingAs($this->owner)->get('/pos/marketing/google-ads')->getContent());
        config(['ra_marketing.google_ads.enabled' => true]);
        $this->assertStringContainsString($connect, $this->actingAs($this->owner)->get('/pos/marketing/google-ads')->getContent());
        $this->assertStringNotContainsString($connect, $this->actingAs($this->manager)->get('/pos/marketing/google-ads')->assertOk()->getContent());
    }

    public function test_only_staff_of_an_approved_shop_can_open_it_and_tab_shows(): void
    {
        config(['ra_marketing.google_ads_sample' => true]);
        $this->actingAs($this->other)->get('/pos/marketing/google-ads')->assertForbidden();
        $this->actingAs($this->manager)->get('/pos/marketing')->assertOk()->assertSee('Google Ads calls');
    }
}
