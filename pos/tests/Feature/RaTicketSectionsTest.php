<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\Tickets\RaTicketSections as S;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Things left with a device, before-and-after checks, moving a ticket and the order of its sections. Synthetic data only. */
class RaTicketSectionsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $cashier; private User $tech; private int $customer; private int $job;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->shop, $this->owner, $this->a] = $this->make('sec');
        $this->b = RaBranch::create(['ra_shop_id' => $this->shop, 'name' => 'North Street', 'is_active' => true]);
        $this->cashier = $this->staff('cashier'); $this->tech = $this->staff('technician');
        $this->customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sample Person', 'created_at' => now(), 'updated_at' => now()]);
        $this->job = $this->repair(['assigned_to' => $this->tech->id]);
        $this->actingAs($this->owner);
    }

    private function make(string $slug): array
    {
        $s = RaShop::create(['name' => ucfirst($slug), 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        $o = User::create(['name' => ucfirst($slug).' Owner', 'email' => $slug.'-o@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        foreach (['ticket-sections', 'ticket-tools'] as $f) DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $s->id, 'feature' => $f, 'enabled' => true]);
        return [$s->id, $o, RaBranch::create(['ra_shop_id' => $s->id, 'name' => ucfirst($slug).' One', 'is_active' => true])];
    }

    private function staff(string $role, ?int $branch = null): User
    {
        $u = User::create(['name' => 'Sec '.$role, 'email' => "sec-$role$branch@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop, 'ra_role' => $role, 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch ?? $this->a->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function repair(array $d = []): int
    {
        return DB::table('ra_repairs')->insertGetId($d + ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_customer_id' => $this->customer, 'created_by' => $this->owner->id, 'device_brand' => 'Sample', 'device_model' => 'One', 'fault' => 'Screen', 'status' => 'in_progress', 'quote_pence' => 6000, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function page(?int $id = null) { return $this->get(route('ra.repairs.show', \App\Support\RaRepairSlug::key($id ?? $this->job))); }

    private function check(string $phase, array $r, ?string $note = null, ?int $id = null)
    {
        $out = []; foreach ($r as $k => $v) $out[md5($k)] = $v;
        return $this->post('/pos/ticket-sections/'.($id ?? $this->job).'/check', ['phase' => $phase, 'results' => $out, 'note' => $note]);
    }

    public function test_off_leaves_the_ticket_as_it_was(): void
    {
        DB::table('ra_feature_preferences')->where('feature', 'ticket-sections')->delete();
        $this->page()->assertOk()->assertDontSee('Left with the device')->assertDontSee('id="ts"', false);
        foreach (['layout', 'checklist', $this->job.'/supplied', $this->job.'/check', $this->job.'/move'] as $u) $this->post('/pos/ticket-sections/'.$u)->assertForbidden();
        $new = RaShop::create(['name' => 'New', 'slug' => 'newshop', 'contact_email' => 'n@example.test', 'status' => 'approved']);
        $this->assertFalse(\App\Support\RaShopFeatures::allows($new->id, 'ticket-sections'));
    }

    public function test_things_left_with_the_device(): void
    {
        $this->actingAs($this->tech);
        $this->post("/pos/ticket-sections/{$this->job}/supplied", ['name' => ''])->assertSessionHasErrors('name');
        $this->post("/pos/ticket-sections/{$this->job}/supplied", ['name' => 'Charger', 'quantity' => 2, 'note' => 'Frayed'])->assertSessionHasNoErrors();
        $this->post("/pos/ticket-sections/{$this->job}/supplied", ['name' => 'Case']);
        [$charger, $case] = DB::table('ra_repair_supplied')->orderBy('id')->pluck('id')->all();
        $this->page()->assertOk()->assertSee('2 × Charger')->assertSee('Frayed');
        $go = fn (int $i, string $do) => $this->post("/pos/ticket-sections/{$this->job}/supplied/$i", ['do' => $do]);
        $go($charger, 'back')->assertRedirect(); $this->page()->assertSee('Given back');
        $go($charger, 'remove')->assertStatus(409); $go($charger, 'undo')->assertRedirect(); $go($case, 'remove')->assertRedirect();
        $this->assertSame([$charger], DB::table('ra_repair_supplied')->whereNull('returned_at')->pluck('id')->all());
        // Not through another ticket, and not another technician's job.
        $other = $this->repair(); $this->post("/pos/ticket-sections/$other/supplied", ['name' => 'X'])->assertNotFound();
        $this->actingAs($this->owner)->post("/pos/ticket-sections/$other/supplied/$charger", ['do' => 'back'])->assertNotFound();
    }

    public function test_before_and_after_checks_are_kept_and_compared(): void
    {
        $this->check('before', [])->assertSessionHasErrors('results');
        $this->check('before', ['Powers on' => 'ok', 'Charging' => 'fault', 'Made up' => 'ok'], 'Scratched')->assertSessionHasNoErrors();
        $this->check('before', ['Powers on' => 'ok', 'Charging' => 'fault'], 'Scratched'); // the same again adds nothing
        $this->assertSame(1, DB::table('ra_repair_checks')->count());
        $this->assertSame(['Powers on' => 'ok', 'Charging' => 'fault'], S::checks($this->job)['before']->results);
        $this->page()->assertDontSee('Worked before the repair but not after');
        $this->check('after', ['Powers on' => 'fault', 'Charging' => 'ok']);
        $this->page()->assertSee('Worked before the repair but not after: Powers on')->assertSee('Checked before repair: fault with charging.');
        // The shop's own list; earlier answers stay.
        $this->post('/pos/ticket-sections/checklist', ['lines' => "Camera lens\n\ncamera LENS\nWater marks"])->assertSessionHasNoErrors();
        $this->assertSame(['Camera lens', 'Water marks'], S::items($this->shop));
        $this->page()->assertSee('Camera lens')->assertSee('Charging')->assertDontSee('Phone signal');
        $this->check('after', ['Powers on' => 'ok', 'Charging' => 'ok', 'Camera lens' => 'na']); $this->assertSame(3, DB::table('ra_repair_checks')->count());
        $this->actingAs($this->cashier)->post('/pos/ticket-sections/checklist', ['lines' => 'X'])->assertForbidden();
        DB::table('ra_repairs')->where('id', $this->job)->update(['status' => 'collected']);
        $this->actingAs($this->owner); $this->check('after', ['Charging' => 'fault'])->assertStatus(409); $this->page()->assertOk()->assertDontSee('Save after repair');
    }

    private function move(array $d = [], ?int $id = null) { return $this->post('/pos/ticket-sections/'.($id ?? $this->job).'/move', $d + ['from' => $this->a->id, 'to' => $this->b->id, 'why' => 'They have the part']); }

    public function test_moving_a_ticket_takes_its_records_and_drops_a_technician_who_is_not_there(): void
    {
        DB::table('ra_repair_booking_lines')->insert(['ra_repair_id' => $this->job, 'ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'line_position' => 1, 'device_identity' => 'sample-one', 'repair_name' => 'Screen', 'price_pence' => 6000, 'ra_repair_service_id' => $this->service(), 'device_brand' => 'Sample', 'device_model' => 'One', 'created_at' => now(), 'updated_at' => now()]);
        $this->move(['why' => ''])->assertSessionHasErrors('why'); $this->move(['to' => $this->a->id])->assertSessionHasErrors('to');
        [$s2, $o2, $theirs] = $this->make('two'); $this->move(['to' => $theirs->id])->assertSessionHasErrors('to');
        $this->move()->assertSessionHasNoErrors();
        $r = DB::table('ra_repairs')->find($this->job);
        $this->assertSame([$this->b->id, null, $this->b->id], [(int) $r->ra_branch_id, $r->assigned_to, (int) DB::table('ra_repair_booking_lines')->value('ra_branch_id')]);
        $this->page()->assertOk()->assertSee('Moved from Sec One to North Street. They have the part');
        $this->move()->assertStatus(409); // sent twice
        $this->actingAs($this->cashier)->page()->assertNotFound(); $this->move(['from' => $this->b->id, 'to' => $this->a->id])->assertForbidden();
        $this->actingAs($o2); $this->move(['from' => $this->b->id, 'to' => $theirs->id])->assertNotFound();
        // A manager of the first branch can send one away but then no longer opens it.
        $m = $this->staff('manager'); $x = $this->repair(); $this->actingAs($m); $this->move([], $x)->assertRedirect(route('ra.repairs')); $this->page($x)->assertNotFound();
    }

    private function service(): int
    {
        return DB::table('ra_repair_services')->insertGetId(['ra_shop_id' => $this->shop, 'device_brand' => 'Sample', 'device_model' => 'One', 'repair_name' => 'Screen', 'model_key' => 'one', 'repair_key' => 'screen', 'price_pence' => 6000, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_ticket_with_parts_or_money_stays(): void
    {
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => 'SCR', 'name' => 'Sample screen', 'price_pence' => 3000, 'cost_pence' => 1200, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $mv = DB::table('ra_stock_movements')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $p, 'user_id' => $this->owner->id, 'quantity_change' => -1, 'reason' => 'repair', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_repair_parts')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_repair_id' => $this->job, 'ra_product_id' => $p, 'quantity' => 1, 'unit_cost_pence' => 1200, 'movement_id' => $mv, 'request_key' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->move()->assertSessionHasErrors('to'); $this->assertSame($this->a->id, (int) DB::table('ra_repairs')->where('id', $this->job)->value('ra_branch_id'));
        $this->page()->assertSee('Parts from this branch’s stock have been used on it.')->assertSee('£48.00')->assertSee('Sample screen');
        $this->actingAs($this->cashier)->page()->assertOk()->assertSee('Left to pay')->assertDontSee('Cost of parts used')->assertDontSee('£12.00');
        $this->actingAs($this->tech)->page()->assertOk()->assertDontSee('Left to pay');
        $this->actingAs($this->owner);
        foreach (['completed', 'cancelled'] as $s) $this->move([], $this->repair(['status' => $s]))->assertSessionHasErrors('to');
    }

    public function test_ticket_pages_are_linked_for_the_right_people(): void
    {
        $this->page()->assertSee('Condition when it came in')->assertSee('Quality check and handover')->assertDontSee('Warranty claim');
        $done = $this->repair(['status' => 'completed']); $this->page($done)->assertSee('Warranty claim');
        foreach (S::pages($this->owner, DB::table('ra_repairs')->find($done)) as [$name, , $url]) $this->followingRedirects()->get($url)->assertOk();
        $this->actingAs($this->tech);
        foreach (S::pages($this->tech, DB::table('ra_repairs')->find($this->job)) as [$name, , $url]) $this->followingRedirects()->get($url)->assertOk();
        $this->page()->assertDontSee('Condition when it came in');
    }

    public function test_each_person_keeps_their_own_order(): void
    {
        $this->postJson('/pos/ticket-sections/layout', ['order' => ['history', 'bad', 'status'], 'closed' => ['checks', '<script>']])->assertOk();
        $this->assertSame(['order' => ['history', 'status'], 'closed' => ['checks']], S::layout($this->owner->id));
        $this->assertSame(['order' => [], 'closed' => []], S::layout($this->tech->id));
    }

    public function test_erasing_a_customer_clears_notes(): void
    {
        config(['ra_customer_comms.erasure_enabled' => true]);
        $this->post("/pos/ticket-sections/{$this->job}/supplied", ['name' => 'Case', 'note' => 'Private']); $this->check('before', ['Charging' => 'ok'], 'Private');
        DB::table('ra_repair_comments')->insert(['ra_shop_id' => $this->shop, 'ra_repair_id' => $this->job, 'user_id' => $this->owner->id, 'body' => 'Private']);
        DB::table('ra_repairs')->where('id', $this->job)->update(['status' => 'collected']);
        \App\Services\RaCustomerErasure::erase($this->shop, $this->customer, $this->owner->id, 'REQ-1', now()->toDateString());
        $this->assertSame([null, null, 0], [DB::table('ra_repair_supplied')->value('note'), DB::table('ra_repair_checks')->value('note'), DB::table('ra_repair_comments')->count()]);
    }
}
