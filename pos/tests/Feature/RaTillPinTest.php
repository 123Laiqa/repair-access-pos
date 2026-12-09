<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Q-DSK-4: offline till PINs set online by each member of staff. Synthetic data only. */
class RaTillPinTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $front; private RaBranch $back;
    private User $owner; private User $manager; private User $cashier; private User $backCashier; private User $tech;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_desktop_devices.enabled' => true, 'ra_desktop_devices.pin_iterations' => 1000]);
        $this->shop = RaShop::create(['name' => 'Pin Shop', 'slug' => 'pin-shop', 'contact_email' => 'pin@example.test', 'status' => 'approved']);
        $this->front = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Front', 'is_active' => true]);
        $this->back = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Back', 'is_active' => true]);
        $this->owner = $this->user('pin-owner@example.test', 'owner');
        $this->manager = $this->user('pin-mgr@example.test', 'manager', $this->front);
        $this->cashier = $this->user('pin-cash@example.test', 'cashier', $this->front);
        $this->backCashier = $this->user('pin-back@example.test', 'cashier', $this->back);
        $this->tech = $this->user('pin-tech@example.test', 'technician', $this->front);
    }

    private function user(string $email, string $role, ?RaBranch $b = null): User
    {
        $u = User::create(['name' => strtok($email, '@'), 'email' => $email, 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
        if ($b) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $b->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function setPin(User $u, string $pin, string $pw = 'test-password-123456')
    {
        return $this->actingAs($u)->post('/account/till-pin', ['pin' => $pin, 'pin_confirmation' => $pin, 'password' => $pw]);
    }

    private function till(RaBranch $b): string
    {
        $enrol = $this->postJson('/api/v1/desktop/enrol', ['name' => 'Counter', 'platform' => 'win32'])->assertCreated()->json();
        $this->actingAs($this->owner)->post('/pos/devices/approve', ['pairing_code' => $enrol['pairing_code'], 'branch_id' => $b->id])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        return $this->postJson('/api/v1/desktop/enrol/claim', ['enrol_secret' => $enrol['enrol_secret']])->assertOk()->json('device_token');
    }

    public function test_pin_screen_is_off_with_the_flag_and_closed_to_technicians(): void
    {
        config(['ra_desktop_devices.enabled' => false]);
        $this->actingAs($this->cashier)->get('/account/till-pin')->assertNotFound();
        config(['ra_desktop_devices.enabled' => true]);
        $this->actingAs($this->tech)->get('/account/till-pin')->assertForbidden();
        $this->actingAs($this->cashier)->get('/account/till-pin')->assertOk()->assertSee('Set your PIN');
    }

    public function test_pin_rules_and_password_check(): void
    {
        $this->setPin($this->cashier, '482916', 'wrong-password')->assertSessionHasErrors('password');
        $this->setPin($this->cashier, '12345')->assertSessionHasErrors('pin');
        $this->setPin($this->cashier, '111111')->assertSessionHasErrors('pin');
        $this->setPin($this->cashier, '123456')->assertSessionHasErrors('pin');
        $this->setPin($this->cashier, '654321')->assertSessionHasErrors('pin');
        $this->actingAs($this->cashier)->post('/account/till-pin', ['pin' => '482916', 'pin_confirmation' => '482917', 'password' => 'test-password-123456'])->assertSessionHasErrors('pin_confirmation');
        $this->assertSame(0, DB::table('ra_till_pins')->count());
        $this->setPin($this->cashier, '482916')->assertSessionHasNoErrors();
        $row = DB::table('ra_till_pins')->where('user_id', $this->cashier->id)->first();
        $this->assertNotSame('482916', $row->verifier);
        $this->assertSame(hash_pbkdf2('sha256', '482916', hex2bin($row->salt), 1000, 64), $row->verifier);
        $this->setPin($this->cashier, '593027')->assertSessionHasNoErrors();
        $this->assertSame(2, (int) DB::table('ra_till_pins')->where('user_id', $this->cashier->id)->value('version'));
        $this->assertSame(2, DB::table('ra_audit_logs')->whereIn('action', ['till_pin.set', 'till_pin.changed'])->count());
    }

    public function test_the_till_only_gets_its_branch_staff_who_have_a_pin(): void
    {
        foreach ([$this->owner, $this->manager, $this->cashier, $this->backCashier] as $u) $this->setPin($u, '482916')->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $token = $this->till($this->front);
        $this->app['auth']->forgetGuards();
        $staff = collect($this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/desktop/session')->assertOk()->json('staff'));
        $this->assertEqualsCanonicalizing([$this->owner->id, $this->manager->id, $this->cashier->id], $staff->pluck('user_id')->all());
        $row = $staff->firstWhere('user_id', $this->cashier->id);
        $this->assertSame(64, strlen($row['verifier']));
        $this->assertSame(1000, $row['iterations']);
        $this->assertArrayNotHasKey('pin', $row);

        // Archived staff drop off the roster at the next check-in.
        $this->cashier->forceFill(['ra_status' => 'archived'])->save();
        $staff = collect($this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/desktop/session')->json('staff'));
        $this->assertNotContains($this->cashier->id, $staff->pluck('user_id')->all());
    }

    public function test_clearing_pins_respects_role_and_branch(): void
    {
        foreach ([$this->owner, $this->cashier, $this->backCashier] as $u) $this->setPin($u, '482916')->assertSessionHasNoErrors();
        $this->actingAs($this->cashier)->post('/pos/devices/pins/'.$this->backCashier->id.'/clear')->assertForbidden();
        $this->actingAs($this->manager)->post('/pos/devices/pins/'.$this->backCashier->id.'/clear')->assertForbidden(); // not their branch
        $this->actingAs($this->manager)->post('/pos/devices/pins/'.$this->owner->id.'/clear')->assertForbidden();
        $this->actingAs($this->manager)->post('/pos/devices/pins/'.$this->cashier->id.'/clear')->assertRedirect();
        $this->assertFalse(DB::table('ra_till_pins')->where('user_id', $this->cashier->id)->exists());
        $this->actingAs($this->owner)->post('/pos/devices/pins/'.$this->backCashier->id.'/clear')->assertRedirect();
        $this->assertSame(1, DB::table('ra_till_pins')->count());

        $otherShop = RaShop::create(['name' => 'Other', 'slug' => 'other-pin', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $stranger = User::create(['name' => 'x', 'email' => 'pin-x@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $otherShop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->actingAs($stranger)->post('/pos/devices/pins/'.$this->owner->id.'/clear')->assertNotFound();
        $this->assertSame(1, DB::table('ra_till_pins')->count());
    }

    public function test_devices_page_lists_pin_status(): void
    {
        $this->setPin($this->cashier, '482916');
        $this->actingAs($this->manager)->get('/pos/devices')->assertOk()->assertSee('Offline till PINs')->assertSee('pin-cash')->assertDontSee('pin-back');
    }
}
