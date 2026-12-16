<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Connections\RaGoogleCalendar;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{Crypt, DB, Http};
use Tests\TestCase;

class RaGoogleCalendarTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:00', 'Europe/London'));
        $this->shop = RaShop::create(['name' => 'Cal Shop', 'slug' => 'cal-shop', 'contact_email' => 'cal@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Cal Owner', 'email' => 'cal-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->manager = User::create(['name' => 'Cal Manager', 'email' => 'cal-man@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    private function on(bool $client = true): void
    {
        config(['ra_google_calendar.enabled' => true, 'ra_google_calendar.client_id' => $client ? 'test-client.apps.googleusercontent.com' : null,
            'ra_google_calendar.client_secret' => $client ? 'test-secret' : null]);
    }

    private function link(): int
    {
        return DB::table('ra_google_calendar_links')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id,
            'refresh_token_encrypted' => Crypt::encryptString('refresh-1'), 'access_token_encrypted' => Crypt::encryptString('access-1'),
            'access_expires_at' => now()->addMinutes(30), 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function booking(string $ref, string $at, string $status = 'accepted'): int
    {
        return DB::table('ra_public_repair_requests')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'reference' => $ref,
            'customer_name' => 'Sam Patel', 'customer_phone' => '07700 900123', 'customer_email' => 'sam@example.test', 'device_brand' => 'Apple',
            'device_model' => 'iPhone 13', 'issue' => 'Cracked screen', 'status' => $status, 'appointment_at' => Carbon::parse($at, 'Europe/London')->utc(),
            'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_off_by_default_owner_only_and_connect_disabled_without_a_google_client(): void
    {
        $this->actingAs($this->owner)->get('/pos/google-calendar')->assertForbidden();
        $this->on(false);
        $this->actingAs($this->manager)->get('/pos/google-calendar')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/google-calendar')->assertOk()->assertSee('isn\'t set up on this server yet', false);
        $this->actingAs($this->owner)->post('/pos/google-calendar/'.$this->branch->id.'/connect')->assertStatus(409);
    }

    public function test_connect_checks_the_state_and_stores_the_token_encrypted(): void
    {
        $this->on();
        $res = $this->actingAs($this->owner)->post('/pos/google-calendar/'.$this->branch->id.'/connect');
        $url = $res->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame('offline', $q['access_type']);
        $this->assertSame('https://www.googleapis.com/auth/calendar.events', $q['scope']);

        Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'a-1', 'refresh_token' => 'r-1', 'expires_in' => 3599,
            'scope' => 'https://www.googleapis.com/auth/calendar.events'])]);
        $this->get('/pos/google-calendar/callback?state=wrong&code=abc')->assertRedirect('/pos/google-calendar')->assertSessionHasErrors('google');
        $this->assertSame(0, DB::table('ra_google_calendar_links')->count());

        $this->actingAs($this->owner)->post('/pos/google-calendar/'.$this->branch->id.'/connect');
        $state = session('ra_gcal_state')['state'];
        $this->get('/pos/google-calendar/callback?state='.$state.'&code=abc')->assertRedirect('/pos/google-calendar')->assertSessionHasNoErrors();
        $link = DB::table('ra_google_calendar_links')->first();
        $this->assertSame('r-1', Crypt::decryptString($link->refresh_token_encrypted));
        $this->assertStringNotContainsString('r-1', $link->refresh_token_encrypted);
        Http::assertSent(fn (HttpRequest $r) => $r['grant_type'] === 'authorization_code' && $r['code'] === 'abc');
        $this->get('/pos/google-calendar/callback?state='.$state.'&code=abc')->assertSessionHasErrors('google'); // state used up
    }

    public function test_sync_adds_updates_and_removes_events_with_first_name_only(): void
    {
        $this->on();
        $this->link();
        $a = $this->booking('WEB-AAAA', '2026-12-16 11:00');
        $b = $this->booking('WEB-BBBB', '2026-12-17 14:00', 'pending');
        $this->booking('WEB-CCCC', '2026-12-18 10:00', 'declined');
        $this->booking('WEB-DDDD', '2027-06-01 10:00'); // beyond 60 days
        $n = 0;
        Http::fake(function (HttpRequest $r) use (&$n) {
            if ($r->method() === 'DELETE') return Http::response(null, 204);
            return Http::response(['id' => 'evt'.(++$n)]);
        });
        $this->assertSame(['added' => 2, 'updated' => 0, 'removed' => 0, 'unchanged' => 0, 'failed' => 0], RaGoogleCalendar::sync());
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/calendars/primary/events') && $r->hasHeader('Authorization', 'Bearer access-1')
            && $r['summary'] === 'Apple iPhone 13 · Sam' && $r['start']['dateTime'] === '2026-12-16T11:00:00+00:00' && $r['end']['dateTime'] === '2026-12-16T11:30:00+00:00'
            && !str_contains(json_encode($r->data()), '07700') && !str_contains(json_encode($r->data()), 'Patel'));

        $this->assertSame(2, RaGoogleCalendar::sync()['unchanged']);
        DB::table('ra_public_repair_requests')->where('id', $a)->update(['appointment_at' => Carbon::parse('2026-12-16 12:00', 'Europe/London')->utc()]);
        DB::table('ra_public_repair_requests')->where('id', $b)->update(['status' => 'declined']);
        $this->assertSame(['added' => 0, 'updated' => 1, 'removed' => 1, 'unchanged' => 0, 'failed' => 0], RaGoogleCalendar::sync());
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH' && str_ends_with($r->url(), '/events/evt1'));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/events/evt2'));
    }

    public function test_expired_access_is_refreshed_and_a_revoked_grant_pauses_the_link(): void
    {
        $this->on();
        $id = $this->link();
        DB::table('ra_google_calendar_links')->where('id', $id)->update(['access_expires_at' => now()->subMinute()]);
        $this->booking('WEB-AAAA', '2026-12-16 11:00');
        $revoked = false;
        Http::fake(function (HttpRequest $r) use (&$revoked) {
            if (str_contains($r->url(), 'oauth2.googleapis.com/token')) {
                return $revoked ? Http::response(['error' => 'invalid_grant'], 400) : Http::response(['access_token' => 'access-2', 'expires_in' => 3599]);
            }
            return Http::response(['id' => 'evt1']);
        });
        $this->assertSame(1, RaGoogleCalendar::sync()['added']);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'googleapis.com/calendar') && $r->hasHeader('Authorization', 'Bearer access-2'));

        DB::table('ra_google_calendar_links')->where('id', $id)->update(['access_expires_at' => now()->subMinute()]);
        $revoked = true;
        $this->assertSame(1, RaGoogleCalendar::sync()['failed']);
        $link = DB::table('ra_google_calendar_links')->first();
        $this->assertFalse((bool) $link->active);
        $this->assertStringContainsString('Connect the calendar again', $link->last_error);
    }

    public function test_calendar_id_is_validated_and_disconnect_revokes_access(): void
    {
        $this->on();
        $this->link();
        $this->actingAs($this->owner)->post('/pos/google-calendar/'.$this->branch->id.'/calendar', ['calendar_id' => 'https://evil.test'])->assertSessionHasErrors('calendar_id');
        $this->actingAs($this->owner)->post('/pos/google-calendar/'.$this->branch->id.'/calendar', ['calendar_id' => 'abc123@group.calendar.google.com'])->assertSessionHasNoErrors();
        $this->assertSame('abc123@group.calendar.google.com', DB::table('ra_google_calendar_links')->value('calendar_id'));
        Http::fake(['oauth2.googleapis.com/revoke' => Http::response([], 200)]);
        $this->actingAs($this->owner)->post('/pos/google-calendar/'.$this->branch->id.'/disconnect')->assertRedirect('/pos/google-calendar');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/revoke') && $r['token'] === 'refresh-1');
        $this->assertSame(0, DB::table('ra_google_calendar_links')->count());
    }
}
