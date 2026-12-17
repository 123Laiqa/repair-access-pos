<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item 1: one Customer Services entry (switch off by default). Synthetic shop only. */
class RaCustomerServicesOneEntryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'One Entry', 'slug' => 'one-entry', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $make = fn ($role) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => "cs-$role@fix.test", 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $make('owner'); $this->cashier = $make('cashier');
    }

    private function sidebar(User $u): string
    {
        return $this->actingAs($u)->get('/pos/customer-services')->assertOk()->getContent();
    }

    public function test_switch_off_keeps_the_sidebar_as_it_was(): void
    {
        $html = $this->sidebar($this->owner);
        $this->assertStringContainsString('href="'.route('ra.support').'"', $html);
        $this->assertStringContainsString('href="'.route('ra.support_access').'"', $html);
        $this->assertStringContainsString('>Stock &amp; customers<', $html);
    }

    public function test_switch_on_moves_help_pages_into_customer_services_without_losing_any(): void
    {
        config(['ra_customer_services.one_entry' => true]);
        $html = $this->sidebar($this->owner);
        $nav = substr($html, 0, strpos($html, 'Get help from Soft Access'));
        $this->assertStringNotContainsString('href="'.route('ra.support').'" class="nav-link', $nav);
        $this->assertStringNotContainsString('href="'.route('ra.support_access').'" class="nav-link', $nav);
        // Each page is now a card on Customer Services, and still opens.
        foreach (['Support', 'Customer Complaints', 'Support Access'] as $card) $this->assertStringContainsString($card, $html);
        $this->assertStringContainsString('href="'.route('ra.support_access').'"', $html);
        $this->actingAs($this->owner)->get('/pos/support-access')->assertOk();
        // A cashier gets complaints but not the owner and manager pages.
        $c = $this->sidebar($this->cashier);
        $this->assertStringContainsString('Customer Complaints', $c);
        $this->assertStringNotContainsString('Support Access', $c);
    }
}
