<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaLiveSupport;
use App\Services\RaPrivacyLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Q-SUP-2 phase 1: "Share POS only", read-only, relayed through cache. Synthetic data only. */
class RaLiveSupportTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaShop $other; private User $owner; private User $cashier; private User $otherOwner;
    private User $staffA; private User $staffB;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_live_support.enabled' => true, 'cache.default' => 'array']);
        RaPrivacyLock::flush();
        $this->travelTo('2027-03-01 10:00:00');
        $this->shop = RaShop::create(['name' => 'Help Shop', 'slug' => 'help-shop', 'contact_email' => 'help@example.test', 'status' => 'approved']);
        $this->other = RaShop::create(['name' => 'Other Shop', 'slug' => 'help-other', 'contact_email' => 'other@example.test', 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        $mk = fn ($e, $shop, $role) => User::create(['name' => $e, 'email' => "$e@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        $this->owner = $mk('help-owner', $this->shop->id, 'owner');
        $this->cashier = $mk('help-cashier', $this->shop->id, 'cashier');
        $this->otherOwner = $mk('help-other-owner', $this->other->id, 'owner');
        $this->staffA = $mk('ls-staff-a', null, 'super_admin');
        $this->staffB = $mk('ls-staff-b', null, 'super_admin');
    }

    /** @return array{0:int,1:string} */
    private function share(?User $u = null): array
    {
        $u ??= $this->owner;
        $this->actingAs($u)->post(route('ra.live_support.start'), ['consent' => '1'])->assertRedirect(route('ra.live_support'))->assertSessionHasNoErrors();
        $id = (int) DB::table('ra_live_support_sessions')->where('user_id', $u->id)->max('id');
        return [$id, (string) session('ra_live_support_code.' . $id)];
    }

    private function join(string $code, ?User $staff = null)
    {
        return $this->actingAs($staff ?? $this->staffA)->post(route('ra.admin.live_support.join'), ['code' => $code]);
    }

    private function push(int $id, array $body, ?User $u = null)
    {
        return $this->actingAs($u ?? $this->owner)->postJson(route('ra.live_support.frame', $id), $body);
    }

    public function test_off_by_default_and_hidden_from_navigation(): void
    {
        config(['ra_live_support.enabled' => false]);
        $this->actingAs($this->owner)->get(route('ra.live_support'))->assertNotFound();
        $this->actingAs($this->staffA)->get(route('ra.admin.live_support'))->assertNotFound();
        $this->actingAs($this->owner)->followingRedirects()->get(route('ra.home'))->assertDontSee('Live help');
        config(['ra_live_support.enabled' => true]);
        $this->actingAs($this->owner)->followingRedirects()->get(route('ra.home'))->assertSee('Live help');
    }

    public function test_sharing_needs_consent_and_shows_a_one_time_code_and_banner(): void
    {
        $this->actingAs($this->owner)->post(route('ra.live_support.start'), [])->assertSessionHasErrors('consent');
        $this->assertSame(0, DB::table('ra_live_support_sessions')->count());
        [$id, $code] = $this->share();
        $this->assertMatchesRegularExpression('/^\d{8}$/', $code);
        $row = DB::table('ra_live_support_sessions')->find($id);
        $this->assertSame('waiting', $row->status);
        $this->assertNotSame($code, $row->code_hash);
        $this->assertStringNotContainsString($code, json_encode(DB::table('ra_live_support_events')->get()));
        $this->actingAs($this->owner)->get(route('ra.live_support'))->assertOk()->assertSee(substr($code, 0, 4) . ' ' . substr($code, 4));
        $this->actingAs($this->owner)->followingRedirects()->get(route('ra.home'))->assertOk()->assertSee('Waiting for Soft Access support to enter your code')->assertSee('Stop sharing');
        $this->assertSame(1, DB::table('ra_live_support_events')->where('kind', 'consent_given')->count());
    }

    public function test_staff_join_with_code_once_and_see_only_a_cleaned_masked_copy(): void
    {
        [$id, $code] = $this->share();
        $this->actingAs($this->owner)->get(route('ra.admin.live_support'))->assertForbidden();
        $this->join($code)->assertRedirect(route('ra.admin.live_support.view', $id));
        $this->assertSame('live', DB::table('ra_live_support_sessions')->find($id)->status);
        // the code cannot be used again, by anyone
        $this->join($code, $this->staffB)->assertSessionHasErrors('code');
        $this->actingAs($this->staffB)->get(route('ra.admin.live_support.view', $id))->assertNotFound();
        $this->actingAs($this->staffB)->getJson(route('ra.admin.live_support.frame', $id))->assertNotFound();

        $html = '<h1 onclick="steal()">Repairs</h1><script>alert(1)</script><a href="javascript:alert(1)">x</a>'
            . '<img src="https://evil.example/p.png"><input type="hidden" name="_token" value="secret-token"><div data-ra-sensitive>card 4242</div>'
            . '<iframe src="https://evil.example"></iframe><p style="background:url(https://evil.example/x)">Ticket 42</p>';
        $this->push($id, ['path' => '/pos', 'title' => 'Overview', 'html' => $html, 'css' => 'body{color:red}@import url(x.css);</style><script>'])
            ->assertOk()->assertJson(['state' => 'live', 'viewer' => 'ls-staff-a']);
        $frame = $this->actingAs($this->staffA)->getJson(route('ra.admin.live_support.frame', $id))->assertOk()->json('frame');
        $this->assertFalse($frame['hidden']);
        $this->assertStringContainsString('Repairs', $frame['html']);
        $this->assertStringContainsString('Ticket 42', $frame['html']);
        foreach (['<script', 'onclick', 'javascript:', 'evil.example', 'secret-token', '4242', '<iframe'] as $bad) {
            $this->assertStringNotContainsString($bad, $frame['html'], $bad);
        }
        $this->assertStringNotContainsString('@import', $frame['css']);
        $this->assertStringNotContainsString('</style', $frame['css']);
        $this->actingAs($this->staffA)->get(route('ra.admin.live_support.view', $id))->assertOk()
            ->assertSee('sandbox=""', false)->assertSee("default-src 'none'", false)->assertHeader('Cache-Control');
        // frames live in cache only
        $this->assertStringNotContainsString('Ticket 42', json_encode(DB::table('ra_live_support_sessions')->get()) . json_encode(DB::table('ra_live_support_events')->get()));
    }

    public function test_hidden_and_non_pos_pages_are_never_relayed(): void
    {
        [$id, $code] = $this->share();
        $this->join($code);
        foreach (['/pos/settings/privacy-lock', '/pos/live-help', 'https://evil.example/pos', '/not-a-real-page', '//evil.example/x'] as $path) {
            $this->push($id, ['path' => $path, 'html' => '<p>Secret thing</p>'])->assertOk();
            $f = $this->actingAs($this->staffA)->getJson(route('ra.admin.live_support.frame', $id))->json('frame');
            $this->assertTrue($f['hidden'], $path);
            $this->assertSame('', $f['html']);
        }
        // the hidden page banner says so
        $this->actingAs($this->owner)->get(route('ra.privacy_lock'))->assertOk()->assertSee('This page is hidden from support');
    }

    public function test_leaving_the_page_clears_the_copy_and_leaving_pos_ends_the_session(): void
    {
        [$id, $code] = $this->share();
        $this->join($code);
        $this->push($id, ['path' => '/pos', 'html' => '<p>Overview</p>']);
        $this->push($id, ['away' => true])->assertJson(['state' => 'live']);
        $this->assertNull($this->actingAs($this->staffA)->getJson(route('ra.admin.live_support.frame', $id))->json('frame'));
        $this->travel(91)->seconds();
        $this->actingAs($this->staffA)->getJson(route('ra.admin.live_support.frame', $id))->assertJson(['state' => 'ended']);
        $this->assertSame('left_pos', DB::table('ra_live_support_sessions')->find($id)->end_reason);
    }

    public function test_session_and_code_expire(): void
    {
        [$id, $code] = $this->share();
        $this->travel(11)->minutes();
        $this->join($code)->assertSessionHasErrors('code');
        $this->assertSame('code_unused', DB::table('ra_live_support_sessions')->find($id)->end_reason);

        [$id2, $code2] = $this->share();
        $this->join($code2);
        for ($i = 0; $i < 31; $i++) { $this->travel(60)->seconds(); $this->push($id2, ['path' => '/pos', 'html' => '<p>x' . $i . '</p>']); }
        $this->actingAs($this->staffA)->getJson(route('ra.admin.live_support.frame', $id2))->assertJson(['state' => 'ended']);
        $this->assertSame('expired', DB::table('ra_live_support_sessions')->find($id2)->end_reason);
    }

    public function test_either_side_can_stop_and_sign_out_ends_it(): void
    {
        [$id, $code] = $this->share();
        $this->join($code);
        $this->actingAs($this->owner)->post(route('ra.live_support.stop', $id))->assertRedirect();
        $this->assertSame('stopped_by_shop', DB::table('ra_live_support_sessions')->find($id)->end_reason);
        $this->push($id, ['path' => '/pos', 'html' => '<p>x</p>'])->assertJson(['state' => 'ended']);

        [$id2, $code2] = $this->share();
        $this->join($code2);
        $this->actingAs($this->staffA)->post(route('ra.admin.live_support.end', $id2))->assertRedirect(route('ra.admin.live_support'));
        $this->assertSame('stopped_by_staff', DB::table('ra_live_support_sessions')->find($id2)->end_reason);

        [$id3] = $this->share();
        $this->actingAs($this->owner)->post(route('ra.logout'))->assertRedirect();
        $this->assertSame('signed_out', DB::table('ra_live_support_sessions')->find($id3)->end_reason);
    }

    public function test_privacy_lock_ends_sharing(): void
    {
        [$id, $code] = $this->share();
        $this->join($code);
        $n = app(RaLiveSupport::class)->endAllFor($this->shop->id, null, 'privacy_lock');
        $this->assertSame(1, $n);
        $this->assertSame('privacy_lock', DB::table('ra_live_support_sessions')->find($id)->end_reason);
        // and a locked shop cannot start a new share
        DB::table('ra_shop_locks')->insert(['ra_shop_id' => $this->shop->id, 'active_shop_id' => $this->shop->id, 'status' => 'locked', 'website_offline' => false,
            'locked_by' => $this->owner->id, 'locked_at' => now(), 'sessions_ended' => 0, 'grants_revoked' => 0, 'created_at' => now(), 'updated_at' => now()]);
        RaPrivacyLock::flush();
        $this->assertNotNull(RaPrivacyLock::active($this->shop->id));
        $this->assertSame(0, app(RaLiveSupport::class)->endAllFor($this->shop->id, null, 'privacy_lock'));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(RaLiveSupport::class)->start($this->cashier);
    }

    public function test_other_users_and_shops_cannot_push_or_stop(): void
    {
        [$id, $code] = $this->share();
        $this->join($code);
        $this->push($id, ['path' => '/pos', 'html' => '<p>fake</p>'], $this->cashier)->assertNotFound();
        $this->push($id, ['path' => '/pos', 'html' => '<p>fake</p>'], $this->otherOwner)->assertNotFound();
        $this->actingAs($this->otherOwner)->post(route('ra.live_support.stop', $id))->assertNotFound();
        $this->actingAs($this->staffA)->postJson(route('ra.live_support.frame', $id), ['path' => '/pos'])->assertNotFound();
        $this->assertSame('live', DB::table('ra_live_support_sessions')->find($id)->status);
    }

    public function test_wrong_codes_are_limited_and_logged(): void
    {
        [$id] = $this->share();
        for ($i = 0; $i < 5; $i++) $this->join('00000000')->assertSessionHasErrors('code');
        $this->assertSame(5, DB::table('ra_audit_logs')->where('action', 'live_support.code_failed')->count());
        $this->join('11111111')->assertSessionHasErrors('code');
        $this->assertStringContainsString('Too many', session('errors')->first('code'));
        $this->assertSame('waiting', DB::table('ra_live_support_sessions')->find($id)->status);
        RateLimiter::clear('ra-live-support-join:' . $this->staffA->id);
    }

    public function test_starting_again_replaces_the_old_share_and_log_has_no_contents(): void
    {
        [$id] = $this->share();
        [$id2, $code2] = $this->share();
        $this->assertSame('restarted', DB::table('ra_live_support_sessions')->find($id)->end_reason);
        $this->join($code2);
        $this->push($id2, ['path' => '/pos', 'title' => 'Overview', 'html' => '<p>Customer Jane Example</p>']);
        $this->actingAs($this->owner)->post(route('ra.live_support.stop', $id2));
        $kinds = DB::table('ra_live_support_events')->where('session_id', $id2)->orderBy('id')->pluck('kind')->all();
        $this->assertSame(['consent_given', 'staff_joined', 'ended'], $kinds);
        $this->assertStringNotContainsString('Jane', json_encode(DB::table('ra_live_support_events')->get()));
        $this->assertFalse(Cache::has('ra_live_support_frame:' . $id2));
    }

    public function test_migration_rolls_back_cleanly(): void
    {
        $m = require database_path('migrations/2026_12_10_060000_create_ra_live_support.php');
        $m->down();
        $this->assertFalse(RaLiveSupport::installed());
        $this->actingAs($this->owner)->followingRedirects()->get(route('ra.home'))->assertOk()->assertDontSee('Live help');
        $m->up();
        $this->assertTrue(RaLiveSupport::installed());
    }
}
