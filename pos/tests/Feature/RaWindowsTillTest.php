<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Support\RaDesktopRelease;
use App\Support\RaWindowsTill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The Windows app without a certificate, on POS > Desktop tills. Made-up file only. */
class RaWindowsTillTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_desktop_devices.enabled' => true, 'ra_desktop_till' => ['file' => 'zz-test-'.getmypid().'.exe', 'version' => '9.9.9', 'bytes' => 11, 'sha256' => hash('sha256', 'sample file')]]);
        $this->file = RaWindowsTill::path();
        @mkdir(dirname($this->file), 0755, true);
        file_put_contents($this->file, 'sample file');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function person(string $role, string $status = 'approved'): User
    {
        static $n = 0; $n++;
        $shop = RaShop::create(['name' => "Win $n", 'slug' => "win-$n", 'contact_email' => "win$n@example.test", 'status' => $status])->id;

        return User::forceCreate(['name' => $role, 'email' => "win-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    public function test_an_owner_reads_the_warning_and_downloads_the_checked_file(): void
    {
        $owner = $this->person('owner');
        $this->actingAs($owner)->get('/pos/devices')->assertOk()->assertSee('Early version')->assertSee('no certificate yet')->assertSee('Smart App Control')
            ->assertSee('Run anyway')->assertSee('http://localhost</code>', false)->assertSee(hash('sha256', 'sample file'))->assertSee('switch Windows security off');
        $to = $this->actingAs($owner)->get('/pos/devices/windows-app')->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('http://localhost/pos/devices/windows-app/file?', $to);
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'windows_app_downloaded')->where('actor_id', $owner->id)->count());
        // The link carries itself: no sign-in on that address, ten minutes, and no changes to it.
        $this->app['auth']->forgetGuards(); $this->flushSession();
        $r = $this->get($to)->assertOk()->assertDownload(basename($this->file));
        $this->assertSame('sample file', file_get_contents($r->baseResponse->getFile()->getPathname()));
        $this->get(str_replace('u='.$owner->id, 'u=999', $to))->assertForbidden();
        $this->get('/pos/devices/windows-app/file')->assertForbidden();
        $this->travel(11)->minutes();
        $this->get($to)->assertForbidden();
    }

    public function test_only_owners_and_managers_of_an_approved_shop_get_it(): void
    {
        $this->get('/pos/devices/windows-app')->assertRedirect('/auth/login');
        foreach (['cashier', 'technician'] as $role) $this->actingAs($this->person($role))->get('/pos/devices/windows-app')->assertForbidden();
        $this->actingAs($this->person('owner', 'pending'))->get('/pos/devices/windows-app')->assertDontSee('windows-app/file');
        $this->actingAs($this->person('manager'))->get('/pos/devices/windows-app')->assertRedirectContains('/pos/devices/windows-app/file?');
        $this->actingAs($this->person('cashier'))->get('/pos/desktop-app')->assertOk()->assertDontSee('#windows-app', false);
        $this->actingAs($this->person('owner'))->get('/pos/desktop-app')->assertOk()->assertSee('#windows-app', false);
        config(['ra_desktop_devices.enabled' => false]);
        $this->actingAs($this->person('owner'))->get('/pos/devices/windows-app')->assertNotFound();
    }

    public function test_a_missing_or_different_file_is_never_offered_and_it_never_counts_as_signed(): void
    {
        $owner = $this->person('owner');
        $link = RaWindowsTill::link($owner->id);
        file_put_contents($this->file, 'another, longer file');
        $this->actingAs($owner)->get('/pos/devices')->assertOk()->assertDontSee('Download for Windows');
        $this->actingAs($owner)->get('/pos/devices/windows-app')->assertRedirect(route('ra.devices.index'));
        $this->get($link)->assertNotFound();
        unlink($this->file);
        $this->assertNull(RaWindowsTill::build());
        $this->assertNull(RaDesktopRelease::valid('windows'));
    }

    public function test_the_address_to_type_is_the_main_pos_address(): void
    {
        config(['ra_portals.enabled' => true, 'ra_portals.staff_host' => 'staff.example.test', 'ra_portals.operator_host' => 'admin.example.test']);
        $this->assertSame('https://staff.example.test', RaWindowsTill::posAddress());
        $this->assertStringStartsWith('https://staff.example.test/pos/devices/windows-app/file?', RaWindowsTill::link(1));
        // The file opens there without a session.
        $this->get(RaWindowsTill::link(1))->assertOk();
    }
}
