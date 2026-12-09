<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Support\RaDesktopRelease;
use Illuminate\Foundation\Testing\RefreshDatabase;

use Tests\TestCase;

class RaDesktopDownloadTest extends TestCase
{
    use RefreshDatabase;

    private function cashier(): User
    {
        $shop = RaShop::create(['name' => 'Desk Shop', 'slug' => 'desk-shop', 'contact_email' => 'desk@example.test', 'status' => 'approved'])->id;

        return User::create(['name' => 'Desk Cashier', 'email' => 'desk-cashier@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => 'cashier', 'ra_status' => 'active']);
    }

    private function signedWindows(array $over = []): void
    {
        config(['ra_desktop.builds.windows' => array_merge([
            'url' => 'https://downloads.example.test/ra-pos-1.2.0.msi',
            'version' => '1.2.0',
            'sha256' => str_repeat('ab', 32),
            'signed' => true,
            'released_at' => '2026-12-09',
        ], $over)]);
    }

    public function test_header_shows_coming_soon_when_no_release_exists(): void
    {
        $this->actingAs($this->cashier())->get(route('ra.desktop.index'))
            ->assertOk()
            ->assertSee('Download Desktop App')
            ->assertSee('Coming soon')
            ->assertDontSee('ra.desktop.download')
            ->assertDontSee('/pos/desktop-app/download/', false);
        $this->assertFalse(RaDesktopRelease::anyAvailable());
    }

    public function test_download_without_a_release_goes_back_to_the_page(): void
    {
        $this->actingAs($this->cashier())->get(route('ra.desktop.download', 'windows'))
            ->assertRedirect(route('ra.desktop.index'))
            ->assertSessionHas('message', 'Windows desktop app is not available yet.');
    }

    public function test_signed_release_with_checksum_is_offered_and_redirects(): void
    {
        $this->signedWindows();
        $u = $this->cashier();
        $this->actingAs($u)->get(route('ra.desktop.index'))
            ->assertOk()->assertSee('Download 1.2.0')->assertSee(str_repeat('ab', 32))
            ->assertSee(route('ra.desktop.download', 'windows'), false);
        $this->actingAs($u)->get(route('ra.desktop.download', 'windows'))
            ->assertRedirect('https://downloads.example.test/ra-pos-1.2.0.msi');
        // macOS still has no release.
        $this->actingAs($u)->get(route('ra.desktop.download', 'macos'))->assertRedirect(route('ra.desktop.index'));
    }

    public function test_unsigned_insecure_or_incomplete_builds_are_never_offered(): void
    {
        foreach ([
            ['signed' => false],
            ['url' => 'http://downloads.example.test/ra-pos.msi'],
            ['url' => 'javascript:alert(1)'],
            ['sha256' => ''],
            ['sha256' => 'not-a-hash'],
            ['version' => ''],
            ['version' => 'latest'],
        ] as $bad) {
            $this->signedWindows($bad);
            $this->assertNull(RaDesktopRelease::valid('windows'), json_encode($bad));
        }
        $this->assertNull(RaDesktopRelease::valid('linux'));
    }

    public function test_guests_cannot_use_the_download_routes(): void
    {
        $this->get(route('ra.desktop.index'))->assertRedirect();
        $this->get('/pos/desktop-app/download/linux')->assertNotFound();
    }
}
