<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaThemeStoreDemoSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_sample_shops_once_on_an_empty_test_database(): void
    {
        config(['ra_storefront_themes.gateway' => 'simulated', 'ra_storefront_themes.live_payments' => false]);
        $this->artisan('ra:theme-store-demo-seed')->assertSuccessful();
        $this->assertSame(3, DB::table('ra_shops')->where('slug', 'like', 'demo-%')->count());
        $this->assertSame(3, DB::table('users')->where('ra_role', 'owner')->where('email', 'like', '%.example.test')->count());
        $this->assertNotNull(DB::table('ra_shops')->where('slug', 'demo-phone-repairs')->value('main_branch_id'));
        $this->artisan('ra:theme-store-demo-seed')->assertSuccessful();
        $this->assertSame(3, DB::table('ra_shops')->count());
    }

    public function test_refuses_a_database_with_real_shops(): void
    {
        config(['ra_storefront_themes.gateway' => 'simulated', 'ra_storefront_themes.live_payments' => false]);
        DB::table('ra_shops')->insert(['name' => 'Real Shop', 'slug' => 'real-shop', 'contact_email' => 'x@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->artisan('ra:theme-store-demo-seed')->assertFailed();
        $this->assertSame(1, DB::table('ra_shops')->count());
    }

    public function test_refuses_unless_payments_are_simulated(): void
    {
        config(['ra_storefront_themes.gateway' => 'stripe', 'ra_storefront_themes.live_payments' => false]);
        $this->artisan('ra:theme-store-demo-seed')->assertFailed();
        config(['ra_storefront_themes.gateway' => 'simulated', 'ra_storefront_themes.live_payments' => true]);
        $this->artisan('ra:theme-store-demo-seed')->assertFailed();
        $this->assertSame(0, DB::table('ra_shops')->count());
    }
}
