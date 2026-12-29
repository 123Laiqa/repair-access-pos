<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\AgentChat\RaAgentBooking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The typed chat opens Book Repair filled in (owner, 29 Dec 2026). It never saves the booking. */
class RaAgentBookingTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private User $owner; private User $till; private array $id = []; private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => 'all']);
        $this->shop = RaShop::create(['name' => 'Booking Test', 'slug' => 'booking-test', 'contact_email' => 'b@example.test', 'status' => 'approved']);
        $next = RaShop::create(['name' => 'Next Door', 'slug' => 'next-door', 'contact_email' => 'n@example.test', 'status' => 'approved']);
        $b = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Main', 'is_active' => true]);
        $user = fn ($role) => User::create(['name' => ucfirst($role), 'email' => "$role@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
        [$this->owner, $this->till] = [$user('owner'), $user('cashier')];
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $b->id, 'user_id' => $this->till->id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['Apple', 'iPhone 17', ['Screen' => 19900, 'Battery' => 7900]], ['Apple', 'iPhone 17 Pro', ['Screen' => 29900]], ['Apple', 'iPhone 13', ['Screen LCD' => 5000, 'Screen OLED' => 9000, 'Charging Port' => 4500]],
            ['Samsung', 'Galaxy S24', ['Screen' => 15000]], ['Apple', 'iPhone 16 Pro', ['Screen' => 1]], ['Apple', 'iPhone 16 Plus', ['Screen' => 1]]] as [$brand, $model, $list]) $this->add($this->shop->id, $brand, $model, $list);
        $this->add($next->id, 'Nokia', 'Nokia 3310', ['Screen' => 1000]);
    }

    private function add(int $shop, string $brand, string $model, array $list): void
    {
        foreach ($list as $name => $p) $this->id[$model][$name] = DB::table('ra_repair_services')->insertGetId(['ra_shop_id' => $shop, 'device_brand' => $brand, 'device_model' => $model, 'repair_name' => $name, 'model_key' => strtolower($model),
            'repair_key' => strtolower($name), 'price_pence' => $p, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function go(string $body): ?array
    {
        $r = RaAgentBooking::ask($this->owner, $body);
        if (!$r) return null;
        parse_str((string) parse_url((string) $r[2], PHP_URL_QUERY), $q);
        $this->assertSame('/pos/repairs/fast/new', parse_url((string) $r[2], PHP_URL_PATH), $body);
        return $q;
    }

    public function test_it_reads_the_request_with_small_typing_mistakes(): void
    {
        $full = ['add' => (string) $this->id['iPhone 17']['Screen'], 'walk_in' => '1'];
        foreach (['can you book iPhone 17 screen repair for n walk in customer', // the owner's own words
            'book iphone17 screen for a walk-in', 'Bok iphnoe 17 scren repiar for walkin custmer', 'please book an iphone 17 display repair, walk in', 'boook ihpone 17 screan repair walk in costumer',
            'create a booking for iphone 17 screen walk in customer', 'iphone 17 screen, walk in customer, book it in', 'I need to book a repair for iPhone 17 cracked screen walk in'] as $say) $this->assertEquals($full, $this->go($say), $say);
        $this->assertEquals(['add' => (string) $this->id['iPhone 17 Pro']['Screen']], $this->go('book iphone 17 pro screen'));
        $this->assertEquals(['add' => (string) $this->id['Galaxy S24']['Screen'], 'walk_in' => '1'], $this->go('book samsng s24 screen for walk in'));
        $this->assertEquals(['add' => $this->id['iPhone 17']['Battery'].','.$this->id['iPhone 17']['Screen']], $this->go('book iphone 17 screen and battery'));
        $this->assertEquals(['add' => (string) $this->id['iPhone 13']['Screen OLED']], $this->go('book iphone 13 oled screen'));
        $this->assertSame([], $this->go('Book a repair'));
        $this->assertSame(['walk_in' => '1'], $this->go('book a walk in customer'));
    }

    public function test_it_never_guesses_a_model_or_a_repair(): void
    {
        $this->assertSame(['q' => 'iPhone 13 screen'], $this->go('book iphone 13 screen'));      // LCD or OLED: the person picks
        $this->assertSame(['q' => 'iPhone 16'], $this->go('book iphone 16 screen'));             // Pro or Plus
        $this->assertSame(['q' => 'iPhone 17'], $this->go('book iphone 17'));                    // which repair?
        $this->assertSame(['q' => 'nokia 3310 screen'], $this->go('book nokia 3310 screen'));    // only next door has it
        $this->assertStringContainsString("can't find that model", RaAgentBooking::ask($this->owner, 'book nokia 3310 screen')[0]);
        $this->assertSame(['q' => 'iPhone 17', 'repair' => 'charging', 'walk_in' => '1'], $this->go('book iphone 17 charging port walk in'));
        // In the shop's models but with no price at all: never shown the price of a longer name (iPhone 13 Pro).
        $id = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $this->shop->id, 'brand' => 'Apple', 'model' => 'iPhone 12', 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->add($this->shop->id, 'Apple', 'iPhone 12 Pro', ['Screen' => 12000]);
        $this->assertSame(['model' => (string) $id, 'repair' => 'screen', 'walk_in' => '1'], $this->go('book iphone 12 screen for a walk in'));
        $this->assertStringContainsString('has no charging repair in your price list yet', RaAgentBooking::ask($this->owner, 'book iphone 17 charging port')[0]);
    }

    public function test_a_phone_listed_twice_and_a_shop_with_no_models(): void
    {
        $dev = fn (string $brand) => DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $this->shop->id, 'brand' => $brand, 'model' => 'iPhone 11', 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        [$a, $b] = [$dev('Apple'), $dev('Apple iPhone')];
        $this->add($this->shop->id, 'Apple', 'iPhone 11', ['Screen' => 6000]);
        DB::table('ra_repair_services')->where('id', $one = $this->id['iPhone 11']['Screen'])->update(['device_id' => $b]);
        $this->assertSame(['add' => (string) $one], $this->go('book iphone 11 screen'));
        $this->add($this->shop->id, 'Apple', 'iPhone 11', ['Screen OEM' => 9000]);
        DB::table('ra_repair_services')->where('id', $this->id['iPhone 11']['Screen OEM'])->update(['device_id' => $a]);
        $this->assertSame(['q' => 'iPhone 11 screen'], $this->go('book iphone 11 screen'));
        DB::table('ra_repair_services')->where('ra_shop_id', $this->shop->id)->delete(); DB::table('ra_catalog_devices')->where('ra_shop_id', $this->shop->id)->delete();
        $this->assertSame(['walk_in' => '1'], $this->go('can you book iPhone 17 screen repair for n walk in customer'));
        $this->assertStringContainsString('has no phone models or repair prices yet', RaAgentBooking::ask($this->owner, 'book iphone 17 screen')[0]);
    }

    public function test_other_messages_are_left_alone(): void
    {
        foreach (['how do I book a repair?', 'cancel the booking for iphone 17 screen', 'take me to the repair booking offers page', 'open repair booking', 'show me iphone 17 screen bookings', 'how many repairs were booked today',
            'Make a banner. Book your iPhone 17 screen repair today', 'book a courier', 'book me a holiday', 'what is the price of iphone 17 screen', 'back glass price for iphone 17', 'hello', 'look at iphone 17 screen', 'refund the iphone 17 screen booking',
            'where is my facebook page', 'repair prices', 'send a text about the iphone 17 screen booking'] as $say) $this->assertNull(RaAgentBooking::ask($this->owner, $say), $say);
    }

    public function test_the_chat_opens_the_page_filled_in_and_saves_nothing(): void
    {
        $say = fn (User $u) => $this->actingAs($u)->postJson('/pos/agent/messages', ['body' => 'can you book iPhone 17 screen repair for n walk in customer', 'token' => 'token-00000'.++$this->n])->assertSuccessful();
        foreach ([$this->owner, $this->till] as $u) {
            $r = $say($u);
            $this->assertSame('Opening Book Repair with iPhone 17 and Screen filled in for a walk-in customer. Check it and save it yourself. Nothing is booked yet.', $r->json('messages.1.text'));
            $page = $this->get($r->json('go'))->assertOk();
            $this->assertSame(['walkIn' => true, 'model' => 0, 'repair' => null], $page->viewData('prefill'));
            $this->assertSame([[$this->id['iPhone 17']['Screen'], '199.00']], array_map(fn ($x) => [$x['id'], $x['repair_price']], $page->viewData('restoredServices')));
        }
        $this->assertSame(0, DB::table('ra_repairs')->count());
        // Another shop's repair, or repairs of two devices, never get on the slip.
        $this->assertSame([], $this->get('/pos/repairs/fast/new?add='.$this->id['Nokia 3310']['Screen'])->assertOk()->viewData('restoredServices'));
        $this->assertCount(1, $this->get('/pos/repairs/fast/new?add='.$this->id['iPhone 17']['Screen'].','.$this->id['Galaxy S24']['Screen'])->viewData('restoredServices'));
        $this->get('/pos/repairs/fast/new?add[]=1&q[]=2&walk_in[]=1&repair[]=3&model[]=4')->assertOk();
    }
}
