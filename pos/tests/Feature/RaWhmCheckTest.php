<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RaWhmCheckTest extends TestCase
{
    public function test_reports_missing_settings_without_calling_whm(): void
    {
        config(['ra_hosting_setup.whm.host' => '', 'ra_hosting_setup.whm.user' => '', 'ra_hosting_setup.whm.token' => '']);
        Http::fake();
        $this->artisan('ra:whm-check')->expectsOutput('RA_WHM_TOKEN: MISSING')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_counts_accounts_read_only_and_never_prints_the_token(): void
    {
        config(['ra_hosting_setup.whm.host' => 'whm.example.test', 'ra_hosting_setup.whm.user' => 'reseller', 'ra_hosting_setup.whm.token' => 'SECRET-TOKEN-123']);
        Http::fake(['whm.example.test:2087/json-api/listaccts*' => Http::response(['metadata' => ['result' => 1], 'data' => ['acct' => [['user' => 'a'], ['user' => 'b']]]])]);
        $this->artisan('ra:whm-check')->expectsOutput('RA_WHM_TOKEN: set')->expectsOutput('WHM=connected, accounts visible: 2')
            ->doesntExpectOutputToContain('SECRET-TOKEN-123')->assertSuccessful();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/listaccts'));
    }
}
