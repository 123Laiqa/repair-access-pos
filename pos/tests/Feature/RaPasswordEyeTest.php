<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Every page with a password box loads the show/hide eye; API keys and PINs don't get one. */
class RaPasswordEyeTest extends TestCase
{
    public function test_every_password_box_is_on_a_page_that_loads_the_eye(): void
    {
        $loads = []; $n = 0;
        foreach (['layout', 'site/layout', 'mfa/_shell', 'till-care/lock'] as $f) $loads['ra.'.str_replace('/', '.', $f)] = str_contains(file_get_contents(resource_path("views/ra/$f.blade.php")), "@include('ra._eye')");
        $this->assertNotContains(false, $loads);
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views/ra'))) as $file) {
            if (!$file->isFile()) continue;
            $s = file_get_contents($file->getPathname());
            if (!preg_match('/<input(?=[^>]*type="password")(?=[^>]*(name="(password|password_confirmation|new_password)"|data-eye-on))/', $s)) continue;
            $n++; if (basename($file) === '_lockbox.blade.php') continue; // shown by till-care/lock and over ra.layout
            $this->assertMatchesRegularExpression("/@extends\('(ra\.layout|ra\.site\.layout|ra\.mfa\._shell)'/", $s, $file->getPathname());
        }
        $this->assertGreaterThan(15, $n);
    }

    public function test_the_sign_in_and_sign_up_pages_load_it_and_a_shown_box_stays_private(): void
    {
        foreach (['ra.login', 'ra.register'] as $r) $this->get(route($r))->assertOk()->assertSee('js/ra-eye.js', false);
        $js = file_get_contents(public_path('js/ra-eye.js'));
        $this->assertStringContainsString('data-ra-sensitive', $js); // live help never sends it
        $this->assertStringContainsString('dataset.person', $js);    // Eva never fills or reads it
        $this->assertStringContainsString("addEventListener('submit'", $js);
    }

    public function test_keys_and_pins_have_no_eye(): void
    {
        foreach (['operations/royal_mail_settings' => 'data-no-eye', 'till-pin/edit' => 'name="pin" type="password"', 'operations/stripe_settings' => 'name="secret_key"'] as $f => $has) {
            $s = file_get_contents(resource_path("views/ra/$f.blade.php"));
            $this->assertStringContainsString($has, $s); $this->assertStringNotContainsString('data-eye-on', $s);
        }
    }
}
