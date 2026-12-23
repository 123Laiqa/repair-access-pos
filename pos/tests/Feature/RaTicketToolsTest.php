<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\Tickets\RaRepairCalculator;
use App\Services\Tickets\RaTicketTools as T;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Ticket extras and the repair price calculator. Synthetic data only. */
class RaTicketToolsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $cashier; private User $tech; private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-15 12:00:00');
        [$this->shop, $this->owner, $this->a] = $this->make('tix');
        $this->b = RaBranch::create(['ra_shop_id' => $this->shop, 'name' => 'Two', 'is_active' => true]);
        $this->cashier = $this->staff('cashier'); $this->tech = $this->staff('technician');
        $this->customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sample Person', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function make(string $slug): array
    {
        $s = RaShop::create(['name' => ucfirst($slug), 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        $o = User::create(['name' => ucfirst($slug).' Owner', 'email' => $slug.'-o@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        foreach (['ticket-tools', 'repair-calculator'] as $f) DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $s->id, 'feature' => $f, 'enabled' => true]);
        return [$s->id, $o, RaBranch::create(['ra_shop_id' => $s->id, 'name' => ucfirst($slug).' One', 'is_active' => true])];
    }

    private function staff(string $role): User
    {
        $u = User::create(['name' => 'Tix '.$role, 'email' => "tix-$role@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop, 'ra_role' => $role, 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function repair(array $d = []): int
    {
        return DB::table('ra_repairs')->insertGetId($d + ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_customer_id' => $this->customer, 'created_by' => $this->owner->id, 'device_brand' => 'Sample', 'device_model' => 'One', 'fault' => 'Screen', 'quote_pence' => 5000, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function custom(string $name = 'Call customer', string $stage = 'waiting_approval'): int
    {
        $this->actingAs($this->owner)->post('/pos/repair-statuses', ['name' => $name, 'stage' => $stage, 'colour' => 'pink'])->assertSessionHasNoErrors();
        return (int) DB::table('ra_ticket_statuses')->where('name', $name)->value('id');
    }

    private function url(int $id): string { return route('ra.repairs.status', \App\Support\RaRepairSlug::key($id)); }

    public function test_off_means_the_old_pages_exactly(): void
    {
        DB::table('ra_feature_preferences')->where('ra_shop_id', $this->shop)->delete();
        $id = $this->repair();
        foreach (['/pos/repair-calendar', '/pos/repair-statuses', '/pos/repair-calculator'] as $p) $this->actingAs($this->owner)->get($p)->assertForbidden();
        $this->get('/pos/repairs')->assertOk()->assertDontSee('Tick tickets');
        $this->get(route('ra.repairs.show', \App\Support\RaRepairSlug::key($id)))->assertOk()->assertDontSee('Private comments');
        $this->patch($this->url($id), ['status' => 'ready'])->assertSessionHasNoErrors();
        $this->assertSame('ready', DB::table('ra_repairs')->value('status'));
        $this->assertSame(0, DB::table('ra_repair_extras')->count());
    }

    public function test_own_statuses_sit_inside_a_stage(): void
    {
        $id = $this->repair(['status' => 'waiting_approval']);
        $s = $this->custom();
        $this->post('/pos/repair-statuses', ['name' => 'call CUSTOMER', 'stage' => 'ready', 'colour' => 'pink'])->assertSessionHasErrors('name');
        $this->patch($this->url($id), ['status' => "s$s"])->assertSessionHasNoErrors();
        // The stage did not change, so nothing that messages customers sees a change.
        $e = DB::table('ra_repair_events')->latest('id')->first();
        $this->assertSame(['waiting_approval', 'waiting_approval', 'Status: Waiting approval to Call customer.'], [$e->old_status, $e->new_status, $e->note]);
        $this->patch($this->url($id), ['status' => "s$s"])->assertSessionHasErrors('status');
        $this->get('/pos/repairs')->assertSee('Call customer');
        $this->get("/pos/repairs?status=s$s")->assertSee('#RA-R'.$id);
        $main = DB::table('ra_ticket_statuses')->where('ra_shop_id', $this->shop)->where('stage', 'waiting_approval')->where('is_main', true)->value('id');
        $this->get("/pos/repairs?status=s$main")->assertDontSee('#RA-R'.$id);
        // Something else moves the stage: the shop's own name no longer applies.
        DB::table('ra_repairs')->where('id', $id)->update(['status' => 'ready']);
        $this->assertSame('Ready', T::show(T::statuses($this->shop), 'ready', $s)->name);
        $this->delete("/pos/repair-statuses/$main")->assertSessionHasErrors('status');
        $this->delete("/pos/repair-statuses/$s")->assertSessionHasNoErrors();
        $this->assertNull(DB::table('ra_repair_extras')->value('ra_ticket_status_id'));
        $this->patch($this->url($id), ['status' => 'collected'])->assertStatus(423);
        [, $other] = $this->make('other');
        $this->actingAs($other)->post("/pos/repair-statuses/$main", ['name' => 'Mine', 'colour' => 'red'])->assertNotFound();
        $this->actingAs($this->cashier)->get('/pos/repair-statuses')->assertForbidden();
    }

    public function test_order_is_kept(): void
    {
        $s = $this->custom();
        $ids = T::statuses($this->shop)->pluck('id')->all();
        $this->postJson('/pos/repair-statuses/order', ['ids' => [$s, ...array_diff($ids, [$s])]])->assertOk();
        $this->assertSame($s, (int) T::statuses($this->shop)->first()->id);
        $this->assertCount(10, T::statuses($this->shop));
    }

    public function test_many_tickets_at_once(): void
    {
        $x = $this->repair(); $y = $this->repair(); $gone = $this->repair(['status' => 'collected']); $far = $this->repair(['ra_branch_id' => $this->b->id]);
        T::statuses($this->shop);
        $st = fn ($stage) => 's'.DB::table('ra_ticket_statuses')->where('ra_shop_id', $this->shop)->where('stage', $stage)->value('id');
        $this->actingAs($this->cashier)->post('/pos/repair-tools/bulk', ['ids' => [$x, $y, $gone, $far], 'do' => 'status', 'status' => $st('in_progress')])->assertSessionHas('message', '2 tickets updated. Not changed: #RA-R'.$gone.'.');
        $this->assertSame(['in_progress', 'in_progress', 'collected', 'pending'], DB::table('ra_repairs')->orderBy('id')->pluck('status')->all());
        $this->post('/pos/repair-tools/bulk', ['ids' => [$x], 'do' => 'status', 'status' => $st('collected')])->assertSessionHasErrors('status');
        $this->post('/pos/repair-tools/bulk', ['ids' => [$x, $far], 'do' => 'tech', 'tech' => $this->tech->id]);
        $this->assertSame([$this->tech->id, null], [DB::table('ra_repairs')->where('id', $x)->value('assigned_to'), DB::table('ra_repairs')->where('id', $far)->value('assigned_to')]);
        $this->post('/pos/repair-tools/bulk', ['ids' => [$y], 'do' => 'tech', 'tech' => $this->cashier->id]);
        $this->assertNull(DB::table('ra_repairs')->where('id', $y)->value('assigned_to'));
        $this->post('/pos/repair-tools/bulk', ['ids' => [$x], 'do' => 'rush']);
        $this->get('/pos/repairs?show=rush')->assertSee('#RA-R'.$x)->assertDontSee('#RA-R'.$y);
        $this->post('/pos/repair-tools/bulk', ['ids' => [$x], 'do' => 'due', 'due_date' => '2026-07-14'])->assertSessionHasErrors('due_date');
        $this->actingAs($this->tech)->post('/pos/repair-tools/bulk', ['ids' => [$x], 'do' => 'rush'])->assertForbidden();
    }

    public function test_job_details_pins_timer_and_comments(): void
    {
        $x = $this->repair(['assigned_to' => $this->tech->id]); $y = $this->repair(['assigned_to' => $this->tech->id]); $z = $this->repair();
        $this->actingAs($this->tech)->post("/pos/repair-tools/$z/timer", ['do' => 'start'])->assertNotFound();
        $this->post("/pos/repair-tools/$x/timer", ['do' => 'start']);
        $this->travel(90)->minutes();
        $this->post("/pos/repair-tools/$y/timer", ['do' => 'start']); // stops the first one
        $this->travel(5)->minutes();
        $this->patch($this->url($y), ['status' => 'completed']); // finishing stops it
        $this->travel(60)->minutes();
        $this->assertSame([5400, 300], [T::time($x, $this->tech->id)['seconds'], T::time($y, $this->tech->id)['seconds']]);
        $this->assertSame('1h 30m', T::hm(5400));
        $this->post("/pos/repair-tools/$y/timer", ['do' => 'start'])->assertSessionHasErrors('timer');
        $this->post("/pos/repair-tools/$x/details", ['rush' => 1, 'task_type' => 'check', 'due_date' => '2026-07-20']);
        $this->assertNull(DB::table('ra_repairs')->where('id', $x)->value('due_date')); // technicians do not change due dates
        $this->post("/pos/repair-tools/$x/comments", ['body' => 'Screw is <b>missing</b>']);
        $this->post("/pos/repair-tools/$x/pin");
        $this->actingAs($this->cashier)->get(route('ra.repairs.show', \App\Support\RaRepairSlug::key($x)))->assertOk()->assertSee('Screw is <b>missing</b>')->assertSee('1h 30m')->assertSee('Rush');
        $this->assertStringContainsString('#RA-R'.$x, strstr($this->get('/pos/repairs')->content(), '<tbody>', false) ? substr(strstr($this->get('/pos/repairs')->content(), '<tbody>'), 0, 900) : '');
        [, $other] = $this->make('other');
        $this->actingAs($other)->post("/pos/repair-tools/$x/comments", ['body' => 'x'])->assertNotFound();
    }

    public function test_calendar(): void
    {
        $x = $this->repair(['due_date' => '2026-07-10', 'device_model' => 'Late one']); $this->repair(['due_date' => '2026-07-15', 'device_model' => 'Today one', 'assigned_to' => $this->tech->id]);
        $this->repair(['due_date' => '2026-07-15', 'device_model' => 'Finished one', 'status' => 'collected']); $this->repair(['due_date' => '2026-07-15', 'device_model' => 'Far one', 'ra_branch_id' => $this->b->id]);
        $this->actingAs($this->owner)->get('/pos/repair-calendar')->assertOk()->assertSee('Late one')->assertSee('Far one')->assertDontSee('Finished one');
        $this->actingAs($this->cashier)->get('/pos/repair-calendar')->assertSee('Today one')->assertDontSee('Far one');
        $this->get('/pos/repair-calendar?branch='.$this->b->id)->assertForbidden();
        $this->postJson("/pos/repair-tools/$x/due", ['due_date' => '2026-07-21'])->assertOk();
        $this->assertStringContainsString('10 Jul 2026 to 21 Jul 2026', DB::table('ra_repair_events')->value('note'));
        $this->actingAs($this->tech)->get('/pos/repair-calendar')->assertSee('Today one')->assertDontSee('Late one');
        $this->postJson("/pos/repair-tools/$x/due", ['due_date' => '2026-07-22'])->assertForbidden();
        $this->get('/pos/repairs?show=due')->assertSee('Today one');
    }

    public function test_calculator(): void
    {
        $s = (object) ['hour_pence' => 3000, 'markup_bps' => 5000, 'least_pence' => 0, 'add_vat' => false, 'rounding' => 'none'];
        $this->assertSame([4500, 2500, 55.6], [($p = RaRepairCalculator::price($s, 2000, 30))['price'], $p['left'], $p['margin']]);
        $s->add_vat = true; $s->rounding = '99';
        $this->assertSame([5499, 916, 2583], [($p = RaRepairCalculator::price($s, 2000, 30))['price'], $p['vat'], $p['left']]);
        $s->least_pence = 10000;
        $this->assertTrue(RaRepairCalculator::price($s, 2000, 30)['least']);
        $s->least_pence = 0;
        $this->assertSame(0, RaRepairCalculator::price($s, 0, 0)['price']);
    }

    public function test_calculator_page_and_price_list(): void
    {
        $this->actingAs($this->owner)->post('/pos/repair-calculator', ['hour' => '60', 'markup' => '100', 'least' => '0', 'rounding' => 'pound'])->assertSessionHasNoErrors();
        $this->getJson('/pos/repair-calculator?part=10.10&minutes=15')->assertOk()->assertJson(['price' => 3600, 'left' => 2590]);
        $id = DB::table('ra_repair_services')->insertGetId(['ra_shop_id' => $this->shop, 'device_brand' => 'Sample', 'device_model' => 'One', 'repair_name' => 'Screen', 'model_key' => 'one', 'repair_key' => 'screen', 'price_pence' => 5000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/pos/repair-calculator?find=scre&part=10')->assertOk()->assertSee('Sample One, Screen');
        $this->post('/pos/repair-calculator/apply', ['service_id' => $id, 'price' => '36'])->assertSessionHasNoErrors();
        $this->assertSame(3600, (int) DB::table('ra_repair_services')->value('price_pence'));
        [, $other] = $this->make('other');
        $this->actingAs($other)->post('/pos/repair-calculator/apply', ['service_id' => $id, 'price' => '1'])->assertNotFound();
        $this->actingAs($this->cashier)->get('/pos/repair-calculator')->assertForbidden();
    }
}
