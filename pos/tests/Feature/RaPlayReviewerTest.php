<?php

namespace Tests\Feature;

use App\Console\Commands\RaPlayReviewer;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** The app store reviewer's login and the phone-app part of the privacy policy. Synthetic data only. */
class RaPlayReviewerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_reviewer_can_sign_in_with_a_code_from_the_file_and_the_login_can_be_closed(): void
    {
        config(['ra_mobile_staff.enabled' => true]);
        $file = sys_get_temp_dir().'/reviewer-'.uniqid().'.txt';
        $this->artisan('ra:play-reviewer', ['--file' => $file])->expectsOutputToContain('Preview only')->assertSuccessful();
        $this->assertSame(0, RaShop::count());
        Artisan::call('ra:play-reviewer', ['--file' => $file, '--apply' => true]);
        $text = file_get_contents($file);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($file)), -4));
        preg_match('/Password: (\S+)/', $text, $m); preg_match_all('/^\d{10}$/m', $text, $c);
        $this->assertCount(1, $c[0]);
        foreach ([$m[1], $c[0][0]] as $secret) $this->assertStringNotContainsString($secret, Artisan::output());

        $signIn = fn () => $this->postJson('/api/v1/staff/auth/login', ['email' => RaPlayReviewer::EMAIL, 'password' => $m[1], 'device_name' => 'Review phone', 'platform' => 'android']);
        $ch = $signIn()->assertOk()->assertJsonPath('mfa_required', true)->json('challenge_token');
        $token = $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $ch, 'code' => $c[0][0]])->assertOk()->json('token');
        $api = function () use ($token) { $this->app['auth']->forgetGuards(); return $this->withHeader('Authorization', 'Bearer '.$token); };
        $api()->getJson('/api/v1/staff/context')->assertOk()->assertJsonPath('shop.name', 'Sample Phone Shop');
        $this->assertCount(6, $api()->getJson('/api/v1/staff/repairs?filter=all')->assertOk()->json('repairs'));
        $this->assertNotEmpty($api()->getJson('/api/v1/staff/stock?q=case')->assertOk()->json('products'));
        // The same code works again, in the app and on the web. Too many wrong ones and it waits an hour.
        $try = function (string $code) use ($signIn) { $this->app['auth']->forgetGuards(); $this->flushHeaders(); return $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $signIn()->json('challenge_token'), 'code' => $code]); };
        $try($c[0][0])->assertOk();
        $me = User::where('email', RaPlayReviewer::EMAIL)->first();
        $this->actingAs($me)->post('/account/two-step', ['code' => $c[0][0]])->assertSessionHasNoErrors(); $this->assertCount(1, $me->fresh()->mfa_recovery_codes);
        // It can't change its own sign-in or write to people outside the shop.
        $this->withSession(['ra_mfa_passed' => $me->id])->get('/account/two-step/setup')->assertForbidden(); $this->post('/account/sign-in-emails', ['email' => 'x@example.test'])->assertForbidden(); $this->post('/account/sign-out-everywhere')->assertForbidden();
        for ($i = 0; $i < 10; $i++) { $try('0000000001')->assertStatus(422); $this->travel(61)->seconds(); }
        $try($c[0][0])->assertStatus(429); $this->flushSession(); $this->actingAs($me->fresh())->post('/account/two-step', ['code' => $c[0][0]])->assertSessionHasErrors('code');
        \Illuminate\Support\Facades\Mail::raw('x', fn ($m) => $m->to('someone@example.test')->subject('x')); $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
        $this->travel(61)->minutes(); $try($c[0][0])->assertOk();

        // Anyone else's codes still work once, even a ten-digit one, and only the shop we made counts.
        $shop = RaShop::create(['name' => 'Real shop', 'slug' => 'real', 'contact_email' => 'r@example.test', 'status' => 'approved']);
        $o = User::forceCreate(['name' => 'Real', 'email' => 'real@example.test', 'password' => bcrypt('secret-pass-1'), 'ra_shop_id' => $shop->id, 'ra_role' => 'manager', 'ra_status' => 'active', 'mfa_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', 'mfa_enabled_at' => now(),
            'mfa_recovery_codes' => [hash('sha256', 'ABCDE-FGHJK'), hash('sha256', '1234567890')]]);
        $as = fn (string $code) => $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $this->postJson('/api/v1/staff/auth/login', ['email' => 'real@example.test', 'password' => 'secret-pass-1', 'device_name' => 'x', 'platform' => 'android'])->json('challenge_token'), 'code' => $code]);
        $as('1234567890')->assertStatus(422); $as('ABCDE-FGHJK')->assertOk(); $this->travel(2)->minutes(); $as('ABCDE-FGHJK')->assertStatus(422);
        $this->assertFalse(\App\Services\RaReviewerLogin::is($o->fresh())); $o->delete();

        // Renewing: a new password and code, and the old phone is signed out.
        $this->artisan('ra:play-reviewer', ['--file' => $file.'3', '--renew' => true, '--apply' => true])->assertSuccessful();
        preg_match('/Password: (\S+)/', file_get_contents($file.'3'), $m2); preg_match('/^\d{10}$/m', file_get_contents($file.'3'), $c2); unlink($file.'3');
        $api()->getJson('/api/v1/staff/context')->assertUnauthorized(); $signIn()->assertUnauthorized();
        [$m, $c, $wasShops] = [$m2, [[$c2[0]]], RaShop::count()]; $signIn = fn () => $this->postJson('/api/v1/staff/auth/login', ['email' => RaPlayReviewer::EMAIL, 'password' => $m[1], 'device_name' => 'Review phone', 'platform' => 'android']);
        $token = $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $signIn()->json('challenge_token'), 'code' => $c[0][0]])->assertOk()->json('token'); $this->assertSame(2, $wasShops);

        // It never makes a second one, and never writes over a file.
        $this->artisan('ra:play-reviewer', ['--file' => $file, '--apply' => true])->assertFailed();
        $this->artisan('ra:play-reviewer', ['--file' => $file.'2', '--apply' => true])->assertFailed();
        $this->assertFileDoesNotExist($file.'2');

        $this->artisan('ra:play-reviewer', ['--remove' => true, '--apply' => true])->assertSuccessful();
        $api()->getJson('/api/v1/staff/context')->assertUnauthorized();
        $this->assertGreaterThanOrEqual(400, $signIn()->status());
        $this->assertSame(0, User::where('ra_status', 'active')->count());
        unlink($file);
    }

    public function test_the_phone_app_part_of_the_privacy_policy_waits_for_the_owner(): void
    {
        $this->get('/privacy')->assertOk()->assertDontSee('Our phone app');
        config(['ra_mobile_staff.privacy_section' => true]);
        $this->get('/privacy')->assertOk()->assertSee('Our phone app')->assertSee('We do not track where you are.')->assertSee('its phone app');
    }
}
