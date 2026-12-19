<?php

namespace Tests\Feature;

use App\Models\RaShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 19 Dec call: read-only pos@ mailbox check. Sample data only. */
class RaMailboxCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_check_reports_switches_and_domain_without_changing_anything(): void
    {
        $shop = RaShop::create(['name' => 'Mail Shop', 'slug' => 'mail-shop', 'contact_email' => 'm@example.test', 'status' => 'approved'])->id;
        config(['ra_business_email.enabled' => true, 'ra_business_email.provisioning_enabled' => false]);
        $this->artisan('ra:mailbox-check', ['shop' => $shop])
            ->expectsOutputToContain('provisioning=no')->expectsOutputToContain('pos address=-')->expectsOutput('Read-only: nothing was changed.')->assertSuccessful();
    }
}
