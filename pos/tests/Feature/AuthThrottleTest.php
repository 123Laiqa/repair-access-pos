<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_shop_registration_is_rate_limited_per_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('ra.register.submit'), [])->assertStatus(302);
        }
        $this->post(route('ra.register.submit'), [])->assertStatus(429);
    }

    public function test_login_attempts_are_rate_limited_per_ip_across_accounts(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->post(route('ra.login.submit'), ['email' => "user$i@example.test", 'password' => 'wrong-password'])->assertStatus(302);
        }
        $this->post(route('ra.login.submit'), ['email' => 'another@example.test', 'password' => 'wrong-password'])->assertStatus(429);
    }
}
