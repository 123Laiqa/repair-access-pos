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
        preg_match('/Password: (\S+)/', $text, $m); preg_match_all('/^[A-Z0-9]{5}-[A-Z0-9]{5}$/m', $text, $c);
        $this->assertCount(20, $c[0]);
        foreach ([$m[1], $c[0][0]] as $secret) $this->assertStringNotContainsString($secret, Artisan::output());

        $signIn = fn () => $this->postJson('/api/v1/staff/auth/login', ['email' => RaPlayReviewer::EMAIL, 'password' => $m[1], 'device_name' => 'Review phone', 'platform' => 'android']);
        $ch = $signIn()->assertOk()->assertJsonPath('mfa_required', true)->json('challenge_token');
        $token = $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $ch, 'code' => $c[0][0]])->assertOk()->json('token');
        $api = function () use ($token) { $this->app['auth']->forgetGuards(); return $this->withHeader('Authorization', 'Bearer '.$token); };
        $api()->getJson('/api/v1/staff/context')->assertOk()->assertJsonPath('shop.name', 'Sample Phone Shop');
        $this->assertCount(6, $api()->getJson('/api/v1/staff/repairs?filter=all')->assertOk()->json('repairs'));
        $this->assertNotEmpty($api()->getJson('/api/v1/staff/stock?q=case')->assertOk()->json('products'));
        // Each code works once.
        $ch = $signIn()->json('challenge_token');
        $this->assertGreaterThanOrEqual(400, $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $ch, 'code' => $c[0][0]])->status());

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
