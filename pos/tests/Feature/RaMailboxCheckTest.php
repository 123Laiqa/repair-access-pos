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

    public function test_19_dec_call_send_test_sends_only_from_pos_to_itself_and_never_prints_the_password(): void
    {
        config(['ra_business_email.enabled' => true, 'ra_business_email.provisioning_enabled' => false]);
        $fake = new class implements \App\Services\BusinessEmail\MailConnector {
            public array $sent = [];
            public function verify(array $cfg): void {}
            public function send(array $cfg, \Symfony\Component\Mime\Email $email): array { $this->sent[] = [$cfg, $email]; return ['<t@example.test>', '']; }
            public function folders(array $cfg): array { return []; }
            public function list(array $cfg, string $folder, int $page, int $perPage, string $search = ''): array { return ['total' => 0, 'items' => []]; }
            public function message(array $cfg, string $folder, int $uid, bool $markSeen = true): ?array { return null; }
            public function attachment(array $cfg, string $folder, int $uid, string $id): ?array { return null; }
            public function appendSent(array $cfg, string $folder, string $raw): void {}
        };
        $this->app->instance(\App\Services\BusinessEmail\MailConnector::class, $fake);
        $shop = RaShop::create(['name' => 'Send Shop', 'slug' => 'send-shop', 'contact_email' => 's@example.test', 'status' => 'approved'])->id;
        \DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $shop, 'domain' => 'www.send-shop.test', 'created_at' => now(), 'updated_at' => now()]);
        $addr = \App\Services\RaPosMailbox::address($shop);
        $this->assertNotNull($addr);
        \DB::table('ra_business_mailboxes')->insert(['ra_shop_id' => $shop, 'email' => $addr, 'imap_host' => 'mail.send-shop.test', 'imap_port' => 993,
            'imap_encryption' => 'ssl', 'smtp_host' => 'mail.send-shop.test', 'smtp_port' => 465, 'smtp_encryption' => 'ssl', 'username' => $addr,
            'secret' => \Illuminate\Support\Facades\Crypt::encryptString('sample-secret-value'), 'status' => 'connected', 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('ra:mailbox-check', ['shop' => $shop, '--send-test' => true])
            ->expectsOutputToContain('send test: sent from '.$addr.' to itself')
            ->doesntExpectOutputToContain('sample-secret-value')
            ->expectsOutputToContain('dns: SPF')
            ->expectsOutput('Nothing was changed apart from the one test message.')->assertSuccessful();
        $this->assertCount(1, $fake->sent);
        $to = array_map(fn ($a) => $a->getAddress(), $fake->sent[0][1]->getTo());
        $this->assertSame([$addr], $to);
        $this->assertSame($addr, $fake->sent[0][1]->getFrom()[0]->getAddress());
    }
}
