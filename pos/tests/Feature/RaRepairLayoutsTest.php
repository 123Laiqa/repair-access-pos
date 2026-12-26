<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaLayoutPages as P;
use App\Services\RaShopLayouts as L;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Owner, 26 Dec: the Repair counter and Work list layouts, for named shops only. Made-up data. */
class RaRepairLayoutsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private int $other; private User $owner; private User $cashier; private User $tech; private int $customer; private int $screen; private int $battery;

    protected function setUp(): void
    {
        parent::setUp();
        $a = $this->make('a'); $b = $this->make('b');
        [$this->shop, $this->branch, $this->owner, $this->cashier, $this->tech, $this->customer] = $a; $this->other = $b[0];
        config(['ra_starter_menus.enabled' => true, 'ra_layouts.repair_shops' => (string) $this->shop]);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->shop, 'feature' => 'till-extras', 'enabled' => true]);
        $this->screen = $this->service($this->shop, 'Screen replacement', 4900); $this->battery = $this->service($this->shop, 'Battery replacement', 3000);
        $this->service($this->other, 'Other shop repair', 100);
    }

    private function make(string $s): array
    {
        $t = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => "Sample $s", 'slug' => "sample-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'menu_style' => 'starter_retail'] + $t);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => "Branch $s", 'is_active' => 1] + $t);
        DB::table('ra_repair_mode_settings')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'mode' => 'shop_drop_off', 'enabled' => 1, 'charge_pence' => 0] + $t);
        $u = fn ($role) => User::query()->forceCreate(['name' => ucfirst($role)." $s", 'email' => "$role-$s@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        [$o, $c, $te] = [$u('owner'), $u('cashier'), $u('technician')];
        foreach ([$c, $te] as $p) DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $p->id] + $t);
        $cu = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop, 'name' => "Owen $s", 'phone' => '07700 900123'] + $t);
        return [$shop, $branch, $o, $c, $te, $cu];
    }

    private function service(int $shop, string $name, int $pence): int
    {
        return DB::table('ra_repair_services')->insertGetId(['ra_shop_id' => $shop, 'device_brand' => 'Sample', 'device_model' => 'One', 'model_key' => 'one', 'repair_key' => Str::slug($name), 'repair_name' => $name, 'price_pence' => $pence, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function repair(array $with = []): int
    {
        return DB::table('ra_repairs')->insertGetId($with + ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_customer_id' => $this->customer, 'device_brand' => 'Sample', 'device_model' => 'One', 'fault' => 'Screen', 'status' => 'pending', 'quote_pence' => 5000, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function use(string $key): void
    {
        DB::table('ra_shop_layouts')->updateOrInsert(['ra_shop_id' => $this->shop], ['layout' => $key, 'edition' => 2, 'menus' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function booking(array $with = []): array
    {
        return $with + ['branch_id' => $this->branch, 'fulfilment_mode' => 'shop_drop_off', 'counter_booking_key' => (string) Str::uuid(), 'customer_name' => 'New Person', 'customer_phone' => '07700 900456',
            'services' => [['service_id' => $this->screen, 'repair_price' => '49.00']]];
    }

    public function test_only_named_shops_see_try_or_choose_the_two_layouts(): void
    {
        $this->actingAs($this->owner)->get('/pos/layouts')->assertOk()->assertSee('Repair counter')->assertSee('Work list')->assertDontSee('Front desk');
        config(['ra_layouts.repair_shops' => '0']);
        $this->get('/pos/layouts')->assertOk()->assertDontSee('Repair counter')->assertDontSee('Every open repair on one line');
        $this->post('/pos/layouts/try', ['layout' => 'front-desk'])->assertSessionHasErrors('layout');
        $this->post('/pos/layouts', ['layout' => 'work-list'])->assertSessionHasErrors('layout');
        $this->assertNull(DB::table('ra_shop_layouts')->where('ra_shop_id', $this->shop)->first());
        config(['ra_layouts.repair_shops' => (string) $this->other]);
        $this->get('/pos/layouts')->assertDontSee('Repair counter');
    }

    public function test_trying_saves_nothing_and_changes_only_this_persons_screen(): void
    {
        $this->actingAs($this->owner)->post('/pos/layouts/try', ['layout' => 'front-desk']);
        $this->get('/pos')->assertOk()->assertSee('What are we fixing?')->assertSee('l2k-front-desk');
        $this->assertNull(DB::table('ra_shop_layouts')->where('ra_shop_id', $this->shop)->first());
        $this->flushSession();
        $this->actingAs($this->cashier)->get('/pos')->assertOk()->assertDontSee('What are we fixing?');
    }

    public function test_choosing_keeps_the_earlier_arrangement_and_one_tap_brings_it_back(): void
    {
        $custom = json_encode(['menu' => ['stock', 'checkout'], 'basket_left' => true]);
        $this->use('chalk-board'); DB::table('ra_shop_layouts')->where('ra_shop_id', $this->shop)->update(['custom' => $custom]);
        $this->actingAs($this->owner)->get('/pos/layouts')->assertSee('Your shop has its own arrangement');
        $this->post('/pos/layouts', ['layout' => 'work-list']);
        $this->assertSame('work-list', L::saved($this->shop));
        $this->get('/pos/layouts')->assertSee('You can go back');
        $this->post('/pos/layouts', ['layout' => 'front-desk']);
        $this->post('/pos/layouts/back')->assertRedirect('/pos/layouts');
        $this->assertSame('work-list', L::saved($this->shop));
        $this->post('/pos/layouts/back');
        $row = DB::table('ra_shop_layouts')->where('ra_shop_id', $this->shop)->first();
        $this->assertSame(['chalk-board', $custom], [$row->layout, $row->custom]);
        $this->actingAs($this->cashier)->post('/pos/layouts/back')->assertNotFound();
    }

    public function test_closing_the_gate_puts_a_shop_back_as_it_was_even_after_two_changes(): void
    {
        $custom = json_encode(['basket_left' => true]);
        $this->use('chalk-board'); DB::table('ra_shop_layouts')->where('ra_shop_id', $this->shop)->update(['custom' => $custom]);
        $this->actingAs($this->owner)->post('/pos/layouts', ['layout' => 'front-desk']);
        $this->post('/pos/layouts', ['layout' => 'work-list']);
        config(['ra_layouts.repair_shops' => '0']);
        $this->get('/pos')->assertOk()->assertDontSee('l2k-work-list')->assertSee('l2k-chalk-board');
        $row = DB::table('ra_shop_layouts')->where('ra_shop_id', $this->shop)->first();
        $this->assertSame(['chalk-board', $custom], [$row->layout, $row->custom]);
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'layout.closed')->count());
    }

    public function test_a_shop_on_the_full_menu_gets_it_back(): void
    {
        DB::table('ra_shops')->where('id', $this->shop)->update(['menu_style' => 'full']);
        $this->actingAs($this->owner)->post('/pos/layouts', ['layout' => 'front-desk']);
        $this->assertSame('starter_retail', DB::table('ra_shops')->where('id', $this->shop)->value('menu_style'));
        $this->post('/pos/layouts/back');
        $this->assertSame('full', DB::table('ra_shops')->where('id', $this->shop)->value('menu_style'));
    }

    public function test_first_page_shows_real_counts_and_the_right_button_for_each_repair(): void
    {
        $day = P::today(); $late = now()->subDays(3)->toDateString();
        $due = $this->repair(['status' => 'ready']);
        $this->repair(['status' => 'pending', 'due_date' => $day, 'due_time' => '14:00', 'device_model' => 'Two']);
        $old = $this->repair(['status' => 'in_progress', 'due_date' => $late, 'device_model' => 'Three']);
        $this->repair(['status' => 'collected', 'device_model' => 'Gone']);
        $this->use('front-desk');
        $page = $this->actingAs($this->owner)->get('/pos')->assertOk()->assertSee('By 2 PM')->assertSee('days late')->assertSee('Text Owen')->assertSee('£50 to pay')->assertDontSee('Sample Gone');
        $page->assertSee('/pos/checkout?repair='.$due, false)->assertSee('Take payment')->assertDontSee('Quick start');
        // The wording is for staff to read; the page itself has nothing that sends it.
        $page->assertSee('is taking longer than we planned');
        $this->actingAs($this->tech)->get('/pos')->assertOk()->assertDontSee('Take payment')->assertDontSee('Text Owen')->assertDontSee('Sample Three');
        DB::table('ra_repairs')->where('id', $old)->update(['assigned_to' => $this->tech->id]);
        $this->get('/pos')->assertSee('Sample Three')->assertDontSee('Text Owen');
        DB::table('ra_customers')->where('id', $this->customer)->update(['phone' => null]);
        $this->actingAs($this->cashier)->get('/pos')->assertOk()->assertDontSee('Text Owen');
        $this->assertSame(0, DB::table('ra_whatsapp_messages')->count());
    }

    public function test_an_empty_shop_and_quick_buttons_from_its_own_bookings(): void
    {
        $this->use('front-desk');
        $this->actingAs($this->owner)->get('/pos')->assertOk()->assertSee('Nothing is waiting to be collected.')->assertDontSee('Quick start');
        $this->postJson('/pos/repairs/fast/new', $this->booking())->assertCreated();
        $this->get('/pos')->assertSee('Quick start')->assertSee('q=Screen%20replacement', false);
        $this->get('/pos/repairs/fast/new?q=one+screen')->assertOk()->assertSee('id="booking"', false)->assertSee('const find = "one screen"', false)->assertSee('Repair slip')->assertSee('Walk-in customer');
    }

    /** Owner, 26 Dec 2026: a Walk-in customer button in the shop's own booking page. No name is asked, and every such booking shares one record. */
    public function test_a_walk_in_customer_is_booked_without_a_name(): void
    {
        $this->actingAs($this->cashier)->get('/pos/repairs/fast/new')->assertOk()->assertSee('data-walk-in', false);
        $walk = fn () => $this->postJson('/pos/repairs/fast/new', $this->booking(['walk_in' => true, 'customer_name' => '', 'customer_phone' => '']))->assertCreated()->json('repair_id');
        $who = fn ($id) => DB::table('ra_repairs')->where('id', $id)->value('ra_customer_id');
        $one = $walk(); $two = $walk();
        $this->assertNotSame($one, $two);
        $this->assertSame($who($one), $who($two));
        $this->assertSame('Walk-in customer', DB::table('ra_customers')->where('id', $who($one))->value('name'));
        $this->postJson('/pos/repairs/fast/new', $this->booking(['customer_name' => '', 'customer_phone' => '']))->assertUnprocessable()->assertJsonValidationErrors('customer_name');
    }

    public function test_booking_saves_an_optional_day_and_time_and_a_double_tap_makes_one_repair(): void
    {
        Mail::fake();
        $this->use('front-desk'); $day = now()->addDays(2)->toDateString();
        $send = $this->booking(['due_date' => $day, 'due_time' => '15:30', 'notes' => 'Scratch on the back', 'assigned_to' => $this->tech->id]);
        $one = $this->actingAs($this->cashier)->postJson('/pos/repairs/fast/new', $send)->assertCreated()->json('repair_id');
        $this->assertSame($one, $this->postJson('/pos/repairs/fast/new', $send)->json('repair_id'));
        $r = DB::table('ra_repairs')->where('id', $one)->first();
        $this->assertSame([$day, '15:30', 'pending', 4900], [substr($r->due_date, 0, 10), $r->due_time, $r->status, (int) $r->quote_pence]);
        $this->assertSame(1, DB::table('ra_repairs')->where('ra_shop_id', $this->shop)->count());
        $plain = $this->postJson('/pos/repairs/fast/new', $this->booking(['customer_phone' => '07700 900457', 'customer_name' => 'Second Person']))->assertCreated()->json('repair_id');
        $this->assertNull(DB::table('ra_repairs')->where('id', $plain)->value('due_date'));
        $this->postJson('/pos/repairs/fast/new', $this->booking(['due_time' => '15:30']))->assertUnprocessable()->assertJsonValidationErrors('due_date');
        $this->postJson('/pos/repairs/fast/new', $this->booking(['due_date' => now()->subDays(2)->toDateString()]))->assertUnprocessable();
        $this->postJson('/pos/repairs/fast/new', $this->booking(['due_date' => $day, 'due_time' => 'late']))->assertUnprocessable();
    }

    public function test_often_done_together_comes_only_from_this_shops_own_tickets(): void
    {
        $ask = fn () => $this->getJson('/pos/repairs/services/search?together='.$this->screen)->assertOk()->json('services');
        $this->use('front-desk'); $this->actingAs($this->owner);
        $this->assertSame([], $ask());
        foreach (['07700 900461', '07700 900462'] as $i => $n) $this->postJson('/pos/repairs/fast/new', $this->booking(['customer_phone' => $n, 'customer_name' => "Person $i", 'services' => [['service_id' => $this->screen, 'repair_price' => '49.00'], ['service_id' => $this->battery, 'repair_price' => '30.00']]]))->assertCreated();
        $this->assertSame([$this->battery], array_column($ask(), 'id'));
        $this->actingAs(User::query()->where('email', 'owner-b@example.test')->first());
        $this->assertSame([], $ask());
    }

    public function test_work_list_puts_what_is_due_first_with_booking_beside_it(): void
    {
        $day = P::today();
        $this->repair(['device_model' => 'No date']); $this->repair(['device_model' => 'Due today', 'due_date' => $day]); $this->repair(['device_model' => 'Overdue', 'due_date' => now()->subDays(2)->toDateString(), 'status' => 'waiting_parts']);
        $this->use('work-list');
        $this->actingAs($this->owner); $this->assertStringEndsWith('/pos/repairs', L::startPage($this->owner));
        $page = $this->get('/pos/repairs')->assertOk()->assertSeeInOrder(['Sample Overdue', 'Sample Due today', 'Sample No date'])->assertSee('Book it in')->assertSee('aria-label="Waiting', false);
        $this->assertSame(1, substr_count($page->getContent(), 'id="booking"'));
        // Refreshing the list brings the list only, never a second booking form.
        $this->get('/pos/repairs', ['X-Work-List' => '1'])->assertOk()->assertSee('id="wl-main"', false)->assertDontSee('id="booking"', false);
        $id = $this->repair(['device_model' => 'Fresh']);
        $this->get('/pos/repairs?booked='.$id)->assertSee('Just booked');
        $theirs = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->other, 'ra_branch_id' => DB::table('ra_branches')->where('ra_shop_id', $this->other)->value('id'), 'ra_customer_id' => DB::table('ra_customers')->where('ra_shop_id', $this->other)->value('id'), 'device_brand' => 'Sample', 'device_model' => 'Not ours', 'fault' => 'Screen', 'status' => 'pending', 'quote_pence' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/pos/repairs?booked='.$theirs)->assertOk()->assertDontSee('Just booked')->assertDontSee('Not ours');
        $this->actingAs($this->tech)->get('/pos/repairs')->assertOk()->assertDontSee('Sample Overdue')->assertSee('No repairs here.');
    }

    public function test_the_row_buttons_keep_the_shops_own_rules(): void
    {
        $id = $this->repair(); $this->use('work-list');
        $this->actingAs($this->owner)->get('/pos/repairs')->assertSee('Start repair');
        $url = route('ra.repairs.status', \App\Support\RaRepairSlug::key($id));
        $this->patch($url, ['status' => 'in_progress']);
        $this->patch($url, ['status' => 'ready']);
        $this->assertSame('ready', DB::table('ra_repairs')->where('id', $id)->value('status'));
        $page = $this->get('/pos/repairs')->assertSee('Take payment')->assertDontSee('Hand over');
        $this->assertStringContainsString('/pos/checkout?repair='.$id, $page->getContent());
        // No price: nothing to charge, so the ticket opens instead.
        DB::table('ra_repairs')->where('id', $id)->update(['quote_pence' => 0]);
        $this->get('/pos/repairs')->assertDontSee('Take payment')->assertSee('Open repair')->assertSee('No price');
    }

    public function test_the_ordinary_booking_page_is_unchanged_for_other_layouts(): void
    {
        $this->use('chalk-board');
        $this->actingAs($this->owner)->get('/pos/repairs/fast/new')->assertOk()->assertSee('rb-step-1', false)->assertDontSee('id="bk-slip-title"', false)->assertSee('const sheet = null', false);
    }

    public function test_times_read_the_way_people_say_them(): void
    {
        $r = fn ($d, $t, $s = 'pending') => (object) ['due_date' => $d, 'due_time' => $t, 'status' => $s];
        $day = P::today();
        $this->assertSame('By 2 PM', P::when($r($day, '14:00'))[0]);
        $this->assertSame('By 12:30 AM', P::when($r($day, '00:30'))[0]);
        $this->assertSame('Today', P::when($r($day, null))[0]);
        $this->assertSame(['1 day late', true], P::when($r(\Carbon\Carbon::parse($day)->subDay()->toDateString(), '09:00')));
        $this->assertFalse(P::when($r(\Carbon\Carbon::parse($day)->subDay()->toDateString(), null, 'ready'))[1]);
        $this->assertSame([0, 1, 2, 3, 4], array_map([P::class, 'step'], ['pending', 'waiting_parts', 'in_progress', 'ready', 'collected']));
    }
}
