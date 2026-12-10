<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaNewsletter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RaNewsletterTest extends TestCase
{
    use RefreshDatabase;

    private array $s = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_newsletter.enabled' => true, 'ra_newsletter.send_enabled' => true, 'mail.default' => 'array', 'mail.from.address' => 'no-reply@example.test']);
        foreach (['a' => 'Alpha Phones', 'b' => 'Beta Mobiles'] as $k => $name) {
            $shop = RaShop::create(['name' => $name, 'slug' => $k.'-shop', 'contact_email' => $k.'@example.test', 'status' => 'approved']);
            $owner = User::create(['name' => $name.' Owner', 'email' => $k.'-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
            $this->s[$k] = ['shop' => (int) $shop->id, 'owner' => $owner];
        }
    }

    private function sub(string $k, string $email, $consent = true): string
    {
        RateLimiter::clear('newsletter-ip:'.hash('sha256', '203.0.113.9'));
        return RaNewsletter::subscribe($this->s[$k]['shop'], $email, $consent, 'website_footer', '203.0.113.9');
    }

    private function sent(): array
    {
        return collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage())->all();
    }

    public function test_sign_up_needs_explicit_consent_and_a_valid_address(): void
    {
        foreach ([[null, 'x@example.test'], ['yes', 'x@example.test'], [1, 'x@example.test'], [true, 'not-an-email']] as [$consent, $email]) {
            try { $this->sub('a', $email, $consent); $this->fail('accepted '.json_encode([$consent, $email])); } catch (ValidationException) {}
        }
        $this->assertSame(0, DB::table('ra_newsletter_subscribers')->count());
        config(['ra_newsletter.enabled' => false]);
        $this->expectException(ValidationException::class);
        $this->sub('a', 'x@example.test');
    }

    public function test_sign_up_is_deduplicated_per_shop_and_reveals_nothing(): void
    {
        $first = $this->sub('a', ' Sam@Example.TEST ');
        $again = $this->sub('a', 'sam@example.test');
        $this->assertSame($first, $again);
        $this->sub('b', 'sam@example.test');
        $this->assertSame(1, DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $this->s['a']['shop'])->count());
        $this->assertSame(1, DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $this->s['b']['shop'])->count());
        $row = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $this->s['a']['shop'])->first();
        $this->assertSame(['sam@example.test', 'subscribed', 'website_footer'], [$row->email, $row->status, $row->source]);
        $this->assertNotEmpty($row->consent_text);
        $this->assertSame(hash('sha256', '203.0.113.9'), $row->consent_ip_hash);
    }

    public function test_sign_up_is_rate_limited_per_address(): void
    {
        for ($i = 0; $i < 3; $i++) $this->sub('a', 'sam@example.test');
        $this->expectException(ValidationException::class);
        $this->sub('a', 'sam@example.test');
    }

    public function test_admin_list_is_owner_only_and_tenant_scoped(): void
    {
        $this->sub('a', 'alpha.customer@example.test');
        $this->sub('b', 'beta.customer@example.test');
        $this->actingAs($this->s['a']['owner'])->get('/pos/marketing/newsletter')->assertOk()
            ->assertSee('alpha.customer@example.test')->assertDontSee('beta.customer@example.test');
        $csv = $this->actingAs($this->s['a']['owner'])->get('/pos/marketing/newsletter/export')->assertOk()->getContent();
        $this->assertStringContainsString('alpha.customer@example.test', $csv);
        $this->assertStringNotContainsString('beta.customer', $csv);
        $cashier = User::create(['name' => 'C', 'email' => 'c@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->s['a']['shop'], 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->actingAs($cashier)->get('/pos/marketing/newsletter')->assertForbidden();
        $betaRow = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $this->s['b']['shop'])->value('id');
        $this->actingAs($this->s['a']['owner'])->post('/pos/marketing/newsletter/subscribers/'.$betaRow.'/unsubscribe')->assertNotFound();
    }

    public function test_marketing_email_goes_only_to_subscribed_addresses_once_with_unsubscribe(): void
    {
        $this->sub('a', 'one@example.test');
        $this->sub('a', 'two@example.test');
        $this->sub('a', 'gone@example.test');
        $this->sub('b', 'other-shop@example.test');
        RaNewsletter::unsubscribe(DB::table('ra_newsletter_subscribers')->where('email', 'gone@example.test')->first(), 'email_link');
        $this->actingAs($this->s['a']['owner'])->post('/pos/marketing/newsletter/send', ['subject' => 'Winter offers', 'body' => 'Sample offer text for testing.'])
            ->assertSessionHasErrors('confirm');
        $this->actingAs($this->s['a']['owner'])->post('/pos/marketing/newsletter/send', ['subject' => 'Winter offers', 'body' => 'Sample offer text for testing.', 'confirm' => 1])
            ->assertRedirect('/pos/marketing/newsletter');
        $to = collect($this->sent())->map(fn ($m) => $m->getTo()[0]->getAddress())->sort()->values()->all();
        $this->assertSame(['one@example.test', 'two@example.test'], $to);
        $m = $this->sent()[0];
        $this->assertSame('Alpha Phones', $m->getFrom()[0]->getName());
        $this->assertSame('a@example.test', $m->getReplyTo()[0]->getAddress());
        $this->assertStringContainsString('/newsletter/unsubscribe/', $m->getTextBody());
        $this->assertTrue($m->getHeaders()->has('List-Unsubscribe'));
        $c = DB::table('ra_newsletter_campaigns')->first();
        $this->assertSame(['sent', 2, 2], [$c->status, (int) $c->sent, (int) $c->recipients]);
        // Retrying a finished campaign sends nothing again.
        $this->actingAs($this->s['a']['owner'])->post('/pos/marketing/newsletter/campaigns/'.$c->id.'/resume')->assertRedirect();
        $this->assertCount(2, $this->sent());
        // The other shop cannot drive this campaign.
        $this->actingAs($this->s['b']['owner'])->post('/pos/marketing/newsletter/campaigns/'.$c->id.'/resume')->assertNotFound();
    }

    public function test_address_unsubscribed_after_the_campaign_was_created_is_skipped(): void
    {
        $this->sub('a', 'one@example.test');
        $this->sub('a', 'two@example.test');
        $id = RaNewsletter::createCampaign($this->s['a']['shop'], $this->s['a']['owner']->id, 'Hello', 'Sample message body.');
        RaNewsletter::unsubscribe(DB::table('ra_newsletter_subscribers')->where('email', 'two@example.test')->first(), 'shop_admin');
        $c = RaNewsletter::send($this->s['a']['shop'], $id);
        $this->assertCount(1, $this->sent());
        $this->assertSame('skipped', DB::table('ra_newsletter_deliveries')->where('campaign_id', $id)->orderByDesc('id')->value('status'));
        $this->assertSame('sent', $c->status);
    }

    public function test_sending_is_off_unless_switched_on(): void
    {
        $this->sub('a', 'one@example.test');
        config(['ra_newsletter.send_enabled' => false]);
        $this->actingAs($this->s['a']['owner'])->get('/pos/marketing/newsletter/compose')->assertOk()->assertSee('switched off');
        $this->actingAs($this->s['a']['owner'])->post('/pos/marketing/newsletter/send', ['subject' => 'Hello', 'body' => 'Sample message body.', 'confirm' => 1])
            ->assertSessionHasErrors('subject');
        $this->assertCount(0, $this->sent());
        $this->assertSame(0, DB::table('ra_newsletter_campaigns')->count());
    }

    public function test_unsubscribe_link_confirms_before_unsubscribing(): void
    {
        $this->sub('a', 'one@example.test');
        $s = DB::table('ra_newsletter_subscribers')->first();
        $url = '/newsletter/unsubscribe/'.$s->id.'/'.RaNewsletter::token($s);
        $this->get($url)->assertOk()->assertSee('Stop marketing emails');
        $this->assertSame('subscribed', DB::table('ra_newsletter_subscribers')->value('status'));
        $this->post($url)->assertOk()->assertSee('You are unsubscribed');
        $this->assertSame(['unsubscribed', 'email_link'], [DB::table('ra_newsletter_subscribers')->value('status'), DB::table('ra_newsletter_subscribers')->value('unsubscribed_via')]);
        $this->get('/newsletter/unsubscribe/'.$s->id.'/'.str_repeat('a', 64))->assertNotFound();
        // Signing up again with fresh consent re-subscribes.
        $this->sub('a', 'one@example.test');
        $this->assertSame('subscribed', DB::table('ra_newsletter_subscribers')->value('status'));
    }
}
