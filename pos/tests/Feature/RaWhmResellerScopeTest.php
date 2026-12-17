<?php

namespace Tests\Feature;

use App\Services\Hosting\WhmHostingDriver;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Auto WHM setup (17 Dec 2026 release review): the WHM driver only ever uses cPanel accounts owned by our reseller,
 * creates no accounts, and sends only the token from config. Synthetic hosts, users and token.
 */
class RaWhmResellerScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_hosting_setup.whm' => ['host' => 'whm.synthetic.example', 'port' => 2087, 'user' => 'resellerx',
            'token' => 'SYNTHETICTOKEN', 'home_base' => '/home', 'timeout' => 5]]);
    }

    private function fakeWhm(array $owners): void
    {
        Http::fake(function ($req) use ($owners) {
            $url = $req->url();
            if (str_contains($url, '/json-api/get_domain_info')) {
                return Http::response(['metadata' => ['result' => 1], 'data' => ['domains' => [
                    ['domain' => 'shared-name.example', 'user' => 'ours1', 'domain_type' => 'main', 'docroot' => '/home/ours1/public_html'],
                    ['domain' => 'shared-name.example', 'user' => 'theirs1', 'domain_type' => 'addon', 'docroot' => '/home/theirs1/shared-name.example'],
                    ['domain' => 'shared-name.example', 'user' => 'nobody1', 'domain_type' => 'parked', 'docroot' => '/home/nobody1/public_html'],
                ]]]);
            }
            if (str_contains($url, '/json-api/accountsummary')) {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
                $owner = $owners[$q['user']] ?? null;
                return Http::response(['metadata' => ['result' => 1], 'data' => ['acct' => [array_filter(['user' => $q['user'],
                    'owner' => $owner, 'email' => $q['user'].'@example.test', 'suspended' => 0])]]]);
            }
            return Http::response(['metadata' => ['result' => 0, 'reason' => 'not faked']], 200);
        });
    }

    public function test_only_accounts_owned_by_the_reseller_are_returned(): void
    {
        $this->fakeWhm(['ours1' => 'resellerx', 'theirs1' => 'another-reseller', 'nobody1' => null]);
        $rows = app(WhmHostingDriver::class)->findDomain('Shared-Name.example');
        $this->assertSame(['ours1'], array_column($rows, 'user'));

        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'whm resellerx:SYNTHETICTOKEN'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'createacct') || str_contains($r->url(), 'removeacct')
            || str_contains($r->url(), 'modifyacct'));
    }

    public function test_without_a_token_nothing_is_called(): void
    {
        config(['ra_hosting_setup.whm.token' => '']);
        Http::fake();
        $this->expectException(\RuntimeException::class);
        try {
            app(WhmHostingDriver::class)->findDomain('shared-name.example');
        } finally {
            Http::assertNothingSent();
        }
    }
}
