<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaStaffHours;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Staff hours: clocking, PIN, corrections, access, pay runs. Synthetic data only. */
class RaStaffHoursTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $manager; private User $cashier; private User $tech;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-15 08:00:00'); // Wednesday, 09:00 UK summer time
        [$this->shop, $this->owner] = $this->shop('hrs');
        $this->a = $this->branch($this->shop, 'Hours A'); $this->b = $this->branch($this->shop, 'Hours B');
        $this->manager = $this->staff('Mo Manager', 'manager', $this->a); $this->cashier = $this->staff('Cas Cashier', 'cashier', $this->a); $this->tech = $this->staff('Tee Tech', 'technician', $this->b);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->shop->id, 'feature' => 'staff-hours', 'enabled' => true]);
    }

    private function shop(string $slug): array
    {
        $s = RaShop::create(['name' => ucfirst($slug), 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        return [$s, User::create(['name' => 'Owner '.$slug, 'email' => $slug.'-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active'])];
    }

    private function branch(RaShop $s, string $name): RaBranch
    {
        return RaBranch::create(['ra_shop_id' => $s->id, 'name' => $name, 'is_active' => true]);
    }

    private function staff(string $name, string $role, RaBranch $b): User
    {
        $u = User::create(['name' => $name, 'email' => str_replace(' ', '', strtolower($name)).'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $b->ra_shop_id, 'ra_role' => $role, 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $b->ra_shop_id, 'ra_branch_id' => $b->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function add(User $as, User $who, RaBranch $b, string $start, string $end, int $break = 0)
    {
        return $this->actingAs($as)->post('/pos/hours/shift', ['user_id' => $who->id, 'branch_id' => $b->id, 'start' => $start, 'end' => $end, 'break_minutes' => $break, 'reason' => 'Test']);
    }

    public function test_off_by_default_and_closed_when_off(): void
    {
        [$s, $o] = $this->shop('hrs-off');
        $this->assertFalse(RaStaffHours::enabled($s->id));
        foreach (['', '/team', '/pay', '/activity', '/productivity'] as $p) $this->actingAs($o)->get('/pos/hours'.$p)->assertForbidden();
        $this->post('/pos/hours/clock', ['action' => 'in'])->assertForbidden();
    }

    public function test_clock_in_break_and_out(): void
    {
        $this->actingAs($this->cashier)->post('/pos/hours/clock', ['action' => 'out'])->assertSessionHasErrors('clock');
        $this->post('/pos/hours/clock', ['action' => 'in'])->assertSessionHasNoErrors();
        $this->post('/pos/hours/clock', ['action' => 'in'])->assertSessionHasErrors('clock');
        $this->get('/pos/hours')->assertOk()->assertSee('Clocked in')->assertSee('09:00');
        $this->travel(3)->hours(); $this->post('/pos/hours/clock', ['action' => 'break'])->assertSessionHasNoErrors();
        $this->travel(30)->minutes(); $this->post('/pos/hours/clock', ['action' => 'back'])->assertSessionHasNoErrors();
        $this->travel(2)->hours(); $this->post('/pos/hours/clock', ['action' => 'break']);
        $this->travel(15)->minutes(); $this->post('/pos/hours/clock', ['action' => 'out'])->assertSessionHasNoErrors(); // leaves from a break
        $s = DB::table('ra_staff_shifts')->first();
        $this->assertNull($s->open_user_id);
        $this->assertSame(300, RaStaffHours::minutes($s));
        $this->post('/pos/hours/clock', ['action' => 'in'])->assertSessionHasNoErrors(); // a second shift the same day
    }

    public function test_cannot_clock_in_at_another_branch(): void
    {
        $this->actingAs($this->cashier)->post('/pos/hours/clock', ['action' => 'in', 'branch_id' => $this->b->id])->assertSessionHasErrors('clock');
        $this->actingAs($this->owner)->post('/pos/hours/clock', ['action' => 'in'])->assertSessionHasErrors('clock'); // two branches: must choose
        $this->assertSame(0, DB::table('ra_staff_shifts')->count());
    }

    public function test_pin_on_a_shared_till(): void
    {
        $this->actingAs($this->cashier)->post('/pos/hours/pin', ['pin' => '482915', 'pin_confirmation' => '482915', 'password' => 'test-password-123456'])->assertSessionHasNoErrors();
        $this->actingAs($this->tech)->post('/pos/hours/pin', ['pin' => '739164', 'pin_confirmation' => '739164', 'password' => 'test-password-123456'])->assertSessionHasNoErrors();
        $go = fn ($u, $pin, $act = 'in') => $this->actingAs($this->manager)->post('/pos/hours/clock-pin', ['user_id' => $u->id, 'pin' => $pin, 'action' => $act]);
        $go($this->cashier, '482915')->assertSessionHasNoErrors();
        $this->assertSame([$this->cashier->id, $this->manager->id, 'pin'], [(int) DB::table('ra_staff_shifts')->value('user_id'), (int) DB::table('ra_staff_shifts')->value('created_by'), DB::table('ra_staff_shifts')->value('source')]);
        $go($this->tech, '739164')->assertSessionHasErrors('user_id'); // works at another branch
        for ($i = 0; $i < 5; $i++) $go($this->cashier, '111119', 'out')->assertSessionHasErrors('pin');
        $go($this->cashier, '482915', 'out')->assertSessionHasErrors('pin'); // locked even with the right PIN
        RateLimiter::clear('ra-hours-pin:'.$this->cashier->id);
        $go($this->cashier, '482915', 'out')->assertSessionHasNoErrors();
    }

    public function test_corrections_keep_history_and_follow_rank(): void
    {
        $this->add($this->owner, $this->cashier, $this->a, '2026-07-13T09:00', '2026-07-13T17:00', 30)->assertSessionHasNoErrors();
        $s = DB::table('ra_staff_shifts')->first();
        $this->assertSame('2026-07-13 08:00:00', (string) $s->started_at); // UK summer time stored as UTC
        $this->add($this->owner, $this->cashier, $this->a, '2026-07-13T16:00', '2026-07-13T18:00')->assertSessionHasErrors('start'); // overlap
        $this->add($this->owner, $this->cashier, $this->a, '2026-07-13T19:00', '2026-07-13T18:00')->assertSessionHasErrors('end');
        $this->add($this->owner, $this->cashier, $this->a, '2026-07-15T09:00', '2026-07-15T17:00')->assertSessionHasErrors('end'); // future
        $body = ['branch_id' => $this->a->id, 'start' => '2026-07-13T09:00', 'end' => '2026-07-13T18:00', 'break_minutes' => 30, 'reason' => 'Stayed late'];
        $this->actingAs($this->cashier)->post("/pos/hours/shift/{$s->id}", $body)->assertForbidden();
        $this->actingAs($this->manager)->post("/pos/hours/shift/{$s->id}", ['reason' => ''] + $body)->assertSessionHasErrors('reason');
        $this->post("/pos/hours/shift/{$s->id}", $body)->assertSessionHasNoErrors();
        $this->assertSame(510, RaStaffHours::minutes(DB::table('ra_staff_shifts')->first()));
        $this->get("/pos/hours/shift/{$s->id}")->assertOk()->assertSee('Stayed late');
        // A manager can't change their own hours or someone at a branch that isn't theirs.
        $this->add($this->manager, $this->manager, $this->a, '2026-07-13T09:00', '2026-07-13T17:00')->assertForbidden();
        $this->add($this->manager, $this->tech, $this->b, '2026-07-13T09:00', '2026-07-13T17:00')->assertForbidden();
        $this->delete("/pos/hours/shift/{$s->id}", ['reason' => 'Wrong day'])->assertSessionHasNoErrors();
        $this->get("/pos/hours/shift/{$s->id}")->assertNotFound();
        $this->assertSame(3, DB::table('ra_staff_shift_edits')->count());
        [, $other] = $this->shop('hrs-two');
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $other->ra_shop_id, 'feature' => 'staff-hours', 'enabled' => true]);
        $this->actingAs($other)->get("/pos/hours/shift/{$s->id}")->assertNotFound();
        $this->add($other, $this->cashier, $this->a, '2026-07-12T09:00', '2026-07-12T10:00')->assertForbidden();
    }

    public function test_timesheets_follow_branches(): void
    {
        $this->add($this->owner, $this->cashier, $this->a, '2026-07-13T09:00', '2026-07-13T17:00');
        $this->add($this->owner, $this->tech, $this->b, '2026-07-14T09:00', '2026-07-14T17:00');
        $this->actingAs($this->owner)->get('/pos/hours/team')->assertOk()->assertSee('Cas Cashier')->assertSee('Tee Tech');
        $this->actingAs($this->manager)->get('/pos/hours/team')->assertOk()->assertSee('Cas Cashier')->assertDontSee('Tee Tech');
        $this->get('/pos/hours/team?branch='.$this->b->id)->assertForbidden();
        $csv = $this->get('/pos/hours/team/download')->assertOk()->streamedContent();
        $this->assertStringContainsString('8.00', $csv); $this->assertStringNotContainsString('Tee Tech', $csv);
        foreach (['/pay', '/activity'] as $p) $this->get('/pos/hours'.$p)->assertForbidden();
        $this->actingAs($this->cashier)->get('/pos/hours/team')->assertForbidden();
        $this->actingAs($this->tech)->get('/pos/hours')->assertOk()->assertDontSee('Timesheets');
    }

    public function test_pay_run(): void
    {
        $this->add($this->owner, $this->cashier, $this->a, '2026-07-06T09:00', '2026-07-06T17:00', 30); // 7.5h at £12.00
        $this->add($this->owner, $this->cashier, $this->a, '2026-07-08T09:00', '2026-07-08T11:20');     // 2h20 at £13.50
        $this->add($this->owner, $this->tech, $this->b, '2026-07-08T09:00', '2026-07-08T10:00');         // no rate
        $rate = fn ($p, $d) => $this->actingAs($this->owner)->post('/pos/hours/pay/rates', ['user_id' => $this->cashier->id, 'hourly' => $p, 'starts_on' => $d]);
        $rate('12.00', '2026-07-01')->assertSessionHasNoErrors(); $rate('13.5', '2026-07-08')->assertSessionHasNoErrors();
        $this->post('/pos/hours/pay/runs', ['from' => '2026-07-06', 'to' => '2026-07-15'])->assertSessionHasErrors('from'); // today isn't finished
        $this->post('/pos/hours/pay/runs', ['from' => '2026-07-06', 'to' => '2026-07-12'])->assertSessionHasNoErrors();
        $run = DB::table('ra_staff_pay_runs')->value('id');
        $l = DB::table('ra_staff_pay_lines')->where('user_id', $this->cashier->id)->first();
        $this->assertSame([590, 12150], [(int) $l->minutes, (int) $l->total_pence]); // 9000 + 3150
        $this->assertSame(60, (int) DB::table('ra_staff_pay_lines')->where('user_id', $this->tech->id)->value('unpriced_minutes'));
        $this->get("/pos/hours/pay/runs/{$run}")->assertOk()->assertSee('£121.50')->assertSee('no hourly rate');
        // Worked-out days are locked, and periods can't overlap.
        $this->post('/pos/hours/pay/runs', ['from' => '2026-07-12', 'to' => '2026-07-13'])->assertSessionHasErrors('from');
        $this->add($this->owner, $this->cashier, $this->a, '2026-07-09T09:00', '2026-07-09T11:00')->assertSessionHasErrors('start');
        $rate('20', '2026-07-10')->assertSessionHasErrors('starts_on');
        $line = "/pos/hours/pay/runs/{$run}/lines/{$l->id}";
        $this->post("$line/extra", ['extra' => '-21.50'])->assertSessionHasErrors('extra_note');
        $this->post("$line/extra", ['extra' => '-21.50', 'extra_note' => 'Advance'])->assertSessionHasNoErrors();
        $this->post("$line/paid", ['paid_on' => '2026-07-14', 'method' => 'bank'])->assertSessionHasNoErrors();
        $this->post("$line/paid", ['paid_on' => '2026-07-14', 'method' => 'bank'])->assertStatus(409);
        $this->post("$line/extra", ['extra' => '5', 'extra_note' => 'x'])->assertStatus(409);
        $this->assertSame(10000, (int) DB::table('ra_staff_pay_lines')->where('id', $l->id)->value('total_pence'));
        $this->delete("/pos/hours/pay/runs/{$run}")->assertStatus(409);
        $this->post("$line/unpaid")->assertSessionHasNoErrors();
        $this->delete("/pos/hours/pay/runs/{$run}")->assertSessionHasNoErrors();
        $this->add($this->owner, $this->cashier, $this->a, '2026-07-09T09:00', '2026-07-09T11:00')->assertSessionHasNoErrors();
        $this->get('/pos/hours/pay')->assertOk()->assertSee('Cancelled');
        [, $other] = $this->shop('hrs-three');
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $other->ra_shop_id, 'feature' => 'staff-hours', 'enabled' => true]);
        $this->actingAs($other)->get("/pos/hours/pay/runs/{$run}")->assertNotFound();
        $this->actingAs($this->manager)->get("/pos/hours/pay/runs/{$run}")->assertForbidden();
    }

    public function test_open_shift_blocks_pay_run(): void
    {
        $this->actingAs($this->cashier)->post('/pos/hours/clock', ['action' => 'in']);
        $this->travel(2)->days();
        $this->actingAs($this->owner)->get('/pos/hours/team')->assertOk()->assertSee('Probably forgot to clock out');
        $this->post('/pos/hours/pay/runs', ['from' => '2026-07-15', 'to' => '2026-07-15'])->assertSessionHasErrors('from');
    }

    public function test_productivity_and_activity(): void
    {
        $this->add($this->owner, $this->cashier, $this->a, '2026-07-13T09:00', '2026-07-13T13:00');
        DB::table('ra_sales')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'user_id' => $this->cashier->id, 'subtotal_pence' => 8000, 'vat_pence' => 0, 'total_pence' => 8000, 'paid_pence' => 8000, 'change_pence' => 0,
            'payment_method' => 'cash', 'status' => 'completed', 'created_at' => '2026-07-13 10:00:00', 'updated_at' => now()]);
        $this->actingAs($this->owner)->get('/pos/hours/productivity')->assertOk()->assertSee('Cas Cashier')->assertSee('£80.00')->assertSee('£20.00');
        $this->get('/pos/hours/activity')->assertOk()->assertSee('Staff hours')->assertSee('Shift added');
        $this->assertSame(['Staff hours', 'Shift added'], RaStaffHours::words('staff_hours.shift_added'));
    }
}
