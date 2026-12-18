<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** One-click POS updates and central publishing. Synthetic data only; the switch is off by default. */
class RaPosUpdatesTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $other; private User $owner; private User $manager; private User $admin; private User $otherOwner;
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Upd Phones', 'slug' => 'upd-phones', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'Other Phones', 'slug' => 'other-phones', 'contact_email' => 'x@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->shop, 'name' => 'Main', 'is_active' => 1] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->other, 'name' => 'Main', 'is_active' => 1] + $now);
        $mk = fn ($role, $email, $shop) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $mk('owner', 'upd-owner@fix.test', $this->shop);
        $this->manager = $mk('manager', 'upd-manager@fix.test', $this->shop);
        $this->otherOwner = $mk('owner', 'upd-other@fix.test', $this->other);
        $this->admin = $mk('super_admin', 'upd-admin@fix.test', null);
        $this->file = storage_path('framework/testing-ra-release.json');
        config(['ra_pos_updates.release_file' => $this->file]);
        @unlink($this->file);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function deployed(string $rev): void { file_put_contents($this->file, json_encode(['rev' => $rev])); }

    private function draft(string $version = '1.9', string $rev = 'abc1234def'): int
    {
        $this->actingAs($this->admin)->post('/admin/pos-releases', ['version' => $version, 'revision' => $rev, 'summary' => 'Starter sidebar for every shop',
            'changes' => "Short sidebar\nFeature cards", 'downtime_minutes' => 0])->assertRedirect();
        return (int) DB::table('ra_pos_releases')->where('version', $version)->value('id');
    }

    public function test_off_by_default(): void
    {
        $this->actingAs($this->owner)->get('/pos/update')->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/pos-releases')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/customers')->assertOk()->assertDontSee('Update POS');
    }

    public function test_only_owners_and_super_admin_reach_their_pages(): void
    {
        config(['ra_pos_updates.enabled' => true]);
        $this->actingAs($this->manager)->get('/pos/update')->assertForbidden();
        $this->actingAs($this->owner)->get('/admin/pos-releases')->assertForbidden();
        $this->actingAs($this->owner)->post('/admin/pos-releases', ['version' => '9', 'revision' => 'abc1234', 'summary' => 'x', 'changes' => 'x', 'downtime_minutes' => 0])->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/update')->assertOk()->assertSee('No new version has been released yet.');
        $this->actingAs($this->owner)->get('/pos/customers')->assertOk()->assertSee('Update POS');
    }

    public function test_publish_needs_the_revision_on_the_server(): void
    {
        config(['ra_pos_updates.enabled' => true]);
        $id = $this->draft();
        $this->actingAs($this->admin)->post("/admin/pos-releases/$id/publish")->assertStatus(409);
        $this->deployed('abc1234def5678');
        $this->actingAs($this->admin)->post("/admin/pos-releases/$id/publish")->assertRedirect();
        $this->assertSame('published', DB::table('ra_pos_releases')->where('id', $id)->value('status'));
        $this->actingAs($this->admin)->post("/admin/pos-releases/$id/publish")->assertStatus(409); // no double publish
    }

    public function test_owner_updates_once_repeat_click_is_safe_and_roll_back_works(): void
    {
        config(['ra_pos_updates.enabled' => true]);
        $this->deployed('abc1234def');
        $id = $this->draft();
        $this->actingAs($this->admin)->post("/admin/pos-releases/$id/publish")->assertRedirect();
        $this->actingAs($this->owner)->get('/pos/update')->assertOk()->assertSee('Update POS to 1.9')->assertSee('Feature cards');
        $this->actingAs($this->owner)->post('/pos/update', ['release' => $id])->assertRedirect('/pos/update')->assertSessionHas('message', 'Your POS is on version 1.9.');
        $this->actingAs($this->owner)->post('/pos/update', ['release' => $id])->assertRedirect();
        $this->assertSame(1, DB::table('ra_shop_pos_updates')->count());
        $this->actingAs($this->owner)->get('/pos/update')->assertOk()->assertSee("You're on the latest version.", false);
        // Another shop is untouched.
        $this->assertSame(0, DB::table('ra_shop_pos_updates')->where('ra_shop_id', $this->other)->count());
        $this->actingAs($this->owner)->post('/pos/update/roll-back')->assertRedirect()->assertSessionHas('message', 'Moved back to the previous version.');
        $this->assertSame('rolled_back', DB::table('ra_shop_pos_updates')->value('status'));
        $this->actingAs($this->owner)->post('/pos/update', ['release' => $id])->assertRedirect();
        $this->assertSame('done', DB::table('ra_shop_pos_updates')->value('status'));
    }

    public function test_waits_while_a_card_payment_is_in_progress_and_refuses_withdrawn_versions(): void
    {
        config(['ra_pos_updates.enabled' => true]);
        $this->deployed('abc1234def');
        $id = $this->draft();
        $this->actingAs($this->admin)->post("/admin/pos-releases/$id/publish")->assertRedirect();
        if (\Illuminate\Support\Facades\Schema::hasTable('ra_terminal_payments')) {
            app()->instance(\App\Services\RaPosUpdates::class, new class extends \App\Services\RaPosUpdates {
                public function busy(int $shop): array { return ['a card payment is in progress at a till']; }
            });
            $this->actingAs($this->owner)->post('/pos/update', ['release' => $id])->assertRedirect()
                ->assertSessionHas('notice', 'Waiting for a safe moment: a card payment is in progress at a till.');
            $this->assertSame('waiting', DB::table('ra_shop_pos_updates')->value('status'));
            app()->forgetInstance(\App\Services\RaPosUpdates::class);
        }
        $this->actingAs($this->admin)->post("/admin/pos-releases/$id/withdraw")->assertRedirect();
        $this->actingAs($this->otherOwner)->post('/pos/update', ['release' => $id])->assertSessionHasErrors('release');
    }

    public function test_separate_installation_only_schedules(): void
    {
        config(['ra_pos_updates.enabled' => true, 'ra_pos_updates.installation' => 'separate']);
        $this->deployed('abc1234def');
        $id = $this->draft();
        $this->actingAs($this->admin)->post("/admin/pos-releases/$id/publish")->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/update', ['release' => $id])->assertSessionHas('notice');
        $this->assertSame('scheduled', DB::table('ra_shop_pos_updates')->value('status'));
    }
}
