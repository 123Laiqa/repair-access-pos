<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{OldDashboard, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The phone trader dashboard in the words and the order of the shop's old POS (switch RA_PHONE_MATCH_SHOPS).
 * Only words and order: every number is the one the page had before. Made-up people, phones and numbers.
 */
class RaPhoneDashboardMatchTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $other; private RaBranch $branch; private RaBranch $otherBranch; private int $shop;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        [$this->owner, $this->branch] = $this->shop('one');
        [$this->other, $this->otherBranch] = $this->shop('two');
        $this->shop = (int) $this->owner->ra_shop_id;
        // Both shops have the phone trader screens. Only the first is matched to its old POS.
        config(['ra_phone_trade.shops' => $this->shop.','.$this->other->ra_shop_id, 'ra_phone_layout.match' => (string) $this->shop, 'ra_financial.actions_enabled' => true]);
    }

    private function shop(string $n): array
    {
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "dashmatch-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "dashmatch-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function imei(int $n): string
    {
        $b = '35000000'.str_pad((string) $n, 6, '0', STR_PAD_LEFT); $t = 0;
        foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; }
        return $b.((10 - $t % 10) % 10);
    }

    private function stock(User $by, RaBranch $at, int $from, int $n): void
    {
        PhoneStock::save((int) $by->ra_shop_id, (int) $at->id, (int) $by->id, array_map(fn ($i) => ['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128', 'grade' => 'A', 'colour' => 'Black', 'imei' => $this->imei($i), 'purchase' => '100', 'sale' => '150'], range($from, $from + $n - 1)),
            ['new_supplier' => 'North Supply', 'reference' => 'D'.$from, 'received_on' => now()->toDateString(), 'request_key' => (string) Str::uuid()]);
    }

    private function sell(User $by, RaBranch $at, array $imeis): void
    {
        $this->actingAs($by)->postJson('/pos/phones/sale', ['pay' => 'cash', 'token' => (string) Str::uuid(), 'branch_id' => $at->id, 'sale_type' => 'Wholesale', 'customer_id' => null, 'lines' => array_map(fn ($n) => ['s' => $this->imei($n), 'p' => '150'], $imeis), 'expect' => 15000 * count($imeis)])->assertOk();
    }

    /** Some phones in each place, two sold, and a repair booked in today. */
    private function busy(): void
    {
        $this->stock($this->owner, $this->branch, 1, 7);
        $this->sell($this->owner, $this->branch, [1, 2]);
        $this->actingAs($this->owner)->post('/pos/phones/move', ['imeis' => $this->imei(3)."\n".$this->imei(4), 'to' => 'qc'])->assertSessionHasNoErrors();
        $this->post('/pos/phones/move', ['imeis' => $this->imei(5), 'to' => 'technician'])->assertSessionHasNoErrors();
        DB::table('ra_repairs')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'ra_customer_id' => DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sample Customer', 'created_at' => now(), 'updated_at' => now()]), 'created_by' => $this->owner->id, 'device_brand' => 'Apple', 'device_model' => 'iPhone 12', 'fault' => 'Screen', 'quote_pence' => 4000, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function page(User $u, string $more = ''): string
    {
        return $this->actingAs($u)->get('/pos/phones/dashboard'.$more)->assertOk()->getContent();
    }

    /** The words of one part of the page, tags taken out. */
    private function part(string $html, string $from, string $to): string
    {
        $a = strpos($html, $from); $this->assertNotFalse($a, $from);
        $b = strpos($html, $to, $a); $this->assertNotFalse($b, $to);
        return html_entity_decode(trim(preg_replace('/\s+/', ' ', preg_replace('/<[^>]+>/', ' ', preg_replace('/<(script|style|datalist)\b.*?<\/\1>/s', '', substr($html, $a, $b - $a))))), ENT_QUOTES);
    }

    /** These words come in this order, each after the one before. */
    private function inOrder(array $words, string $text): void
    {
        $at = 0;
        foreach ($words as $w) { $p = strpos($text, $w, $at); $this->assertNotFalse($p, "\"$w\" is not there, or not after the word before it"); $at = $p + strlen($w); }
    }

    /** Every old word this page adds: none of them may show with the switch off. */
    private const OLD = ['Sales Over Time', "Today's activity", 'Activity report for today', 'Collapse / expand', 'Amount', 'Top Selling Items', 'Quantity', 'Shop Repairs — today', 'Summary report', 'Booked in today', 'Repaired today', 'Handed over today',
        'Payments taken today', 'Refunds paid today', 'IMEI stock pipeline', 'Quality control', 'IMEI ITEMS', 'IMEI Unprocessed', 'IMEI Repair', 'IMEI Quality Control', 'IMEI Stock', 'NON IMEI ITEMS', 'hm-c', 'hm-4'];

    public function test_with_the_switch_off_the_page_has_our_words_and_none_of_the_old_ones(): void
    {
        config(['ra_phone_layout.match' => '0']);
        $this->busy();
        $this->assertFalse(OldDashboard::on($this->owner));
        $this->assertSame('Phones by place', OldDashboard::say($this->owner, 'Phones by place', 'home'));
        $this->assertSame('QC', OldDashboard::say($this->owner, 'QC', 'places'));
        $this->assertSame('Dashboard', OldDashboard::title($this->owner, 'Dashboard'));
        $html = $this->page($this->owner);
        $this->assertStringContainsString('<div class="pagehead"><div><h1>Dashboard</h1></div><form method="get" class="ph-row ph-hide"><div class="field"><label for="h-f">From</label>', $html);
        $this->assertSame('Sales £300.00 from 1 sale, before returns', $this->part($html, '<div class="hm">', '<div class="hm-bars"'));
        $this->assertStringStartsWith('Top selling How many sold Apple iPhone 13 ', $this->part($html, '<h2>Top selling</h2>', '<h2>Repairs today</h2>'));
        $this->assertStringEndsWith(' 2', $this->part($html, '<h2>Top selling</h2>', '<h2>Repairs today</h2>'));
        $this->assertSame('Repairs today 1 Booked in 0 Repaired 0 Handed over 1 In progress 0 Ready to collect £0.00 Payments taken £0.00 Refunds paid', $this->part($html, '<h2>Repairs today</h2>', '<h2>Phones by place</h2>'));
        $this->assertSame('Phones by place Unprocessed 0 Repair 1 QC 2 Stock 2 Returned in these dates 0 Other items in stock 0', $this->part($html, '<h2>Phones by place</h2>', '<script>'));
        foreach (self::OLD as $old) $this->assertStringNotContainsString($old, $html, $old);
    }

    public function test_with_the_switch_on_the_page_has_the_old_words_in_the_old_order(): void
    {
        $this->busy();
        $this->assertTrue(OldDashboard::on($this->owner));
        $html = $this->page($this->owner);
        // The shop's own name is over the page, and the dates are at the left under it, with no words beside them.
        $this->assertStringContainsString('<div class="pagehead"><div><h1>Trade one</h1><form method="get" class="ph-row ph-hide"', $html);
        $this->assertStringContainsString('<label class="sr-only" for="h-f">From</label><input id="h-f" type="date" name="from"', $html);
        $this->assertStringContainsString('<label class="sr-only" for="h-t">To</label><input id="h-t" type="date" name="to"', $html);
        $this->actingAs($this->owner)->get('/pos/phones/dashboard')->assertSeeInOrder(['Trade one', 'Sales Over Time', "Today's activity", 'Collapse / expand', 'Amount', 'Sales', 'Top Selling Items', 'Collapse / expand', 'Item', 'Quantity',
            'Shop Repairs — today', 'Summary report', 'Collapse / expand', 'Booked in today', 'Repaired today', 'Handed over today', 'In progress', 'Ready to collect', 'Payments taken today', 'Refunds paid today',
            'IMEI stock pipeline', 'Collapse / expand', 'Unprocessed', 'Repair', 'Quality control', 'Stock', 'IMEI ITEMS', 'IMEI Unprocessed', 'IMEI Repair', 'IMEI Quality Control', 'IMEI Stock', 'NON IMEI ITEMS']);
        // Card by card, whole: the old words in the old order, then what only we have. In a box the words come before its number.
        $this->assertSame('Sales Over Time Today\'s activity Amount', $this->part($html, '<div class="hm">', '<div class="hm-bars"'));
        $this->assertSame('Sales £300.00 from 1 sale, before returns Show as a table', $this->part($html, '<ul class="hm-key">', '</summary>'));
        $this->assertStringStartsWith('Top Selling Items Item Quantity Apple iPhone 13 ', $this->part($html, '<h2>Top Selling Items</h2>', '<h2>Shop Repairs — today</h2>'));
        $this->assertStringEndsWith(' 2', $this->part($html, '<h2>Top Selling Items</h2>', '<h2>Shop Repairs — today</h2>'));
        $this->assertSame('Shop Repairs — today Summary report Booked in today 1 Repaired today 0 Handed over today 0 In progress 1 Ready to collect 0 Payments taken today £0.00 Refunds paid today £0.00', $this->part($html, '<h2>Shop Repairs — today</h2>', '<h2>IMEI stock pipeline</h2>'));
        $this->assertSame('IMEI stock pipeline Unprocessed 0 Repair 1 Quality control 2 Stock 2 Returned in these dates 0', $this->part($html, '<h2>IMEI stock pipeline</h2>', '<h2 class="hm-t">'));
        $this->assertSame('IMEI ITEMS IMEI Unprocessed 0 IMEI Repair 1 IMEI Quality Control 2 IMEI Stock 2 NON IMEI ITEMS Other items in stock 0', $this->part($html, '<h2 class="hm-t">', '<script>'));
        foreach (['<h1>Dashboard</h1>', '<h2>Sales</h2>', 'Top selling', 'How many sold', 'Repairs today', 'Phones by place', '>QC<', '>Booked in<', '>Payments taken<'] as $ours) $this->assertStringNotContainsString($ours, $html, $ours);
        // The links: today's Activity Report, the day by day repair report, and each place's own list. The button at the right of each heading folds its own card.
        $day = now('Europe/London')->format('Y-m-d');
        $this->assertStringContainsString('href="'.e(route('ra.phones.activity', ['from' => $day, 'to' => $day])).'" title="Activity report for today">Today&#039;s activity</a>', $html);
        $this->assertStringContainsString('href="'.route('ra.phones.repairs.report', 'days').'">Summary report</a>', $html);
        $this->get(route('ra.phones.activity', ['from' => $day, 'to' => $day]))->assertOk();
        $this->get(route('ra.phones.repairs.report', 'days'))->assertOk();
        $this->inOrder(['<h2>Sales Over Time</h2>', 'aria-controls="hm-b1"', 'id="hm-b1"', '<h2>Top Selling Items</h2>', 'aria-controls="hm-b2"', 'id="hm-b2"', '<h2>Shop Repairs — today</h2>', 'aria-controls="hm-b3"', 'id="hm-b3"', '<h2>IMEI stock pipeline</h2>', 'aria-controls="hm-b4"', 'id="hm-b4"'], $html);
        $this->assertSame(4, substr_count($html, 'title="Collapse / expand" aria-label="Collapse / expand" aria-expanded="true"'));
        foreach (['unprocessed' => 'IMEI Unprocessed', 'technician' => 'IMEI Repair', 'qc' => 'IMEI Quality Control', 'in_stock' => 'IMEI Stock'] as $place => $word) $this->assertStringContainsString('<a href="'.route('ra.phones', ['place' => $place]).'"><span>'.$word.'</span><strong>', $html);
        // A box of the old page whose number this page does not work out is not there at all.
        foreach (['Broken/Returned Non Imei', 'Non IMEI Items', 'Repair refunds', 'Zoom In', 'Download CSV'] as $no) $this->assertStringNotContainsString($no, $html, $no);
        // Nothing sold: our own line stays, and the two chart words have no chart to stand over.
        $empty = $this->page($this->owner, '?from=2020-01-01&to=2020-01-31');
        $this->assertSame('Top Selling Items Nothing sold in these dates.', $this->part($empty, '<h2>Top Selling Items</h2>', '<h2>Shop Repairs — today</h2>'));
    }

    public function test_every_number_is_the_same_with_the_switch_on_and_off_and_the_dates_ask_the_same(): void
    {
        $this->busy();
        // The page saves nothing. Its one form asks for dates: the same names, the same answers, the same refusal.
        $numbers = function (string $html): array {
            preg_match_all('/<strong>([^<]*)<\/strong>/', $html, $m);
            preg_match_all('/data-t="([^"]*)"/', $html, $bars);
            preg_match('/[£\d.,]+ from \d+ sales?, before returns/', $html, $sum);
            $all = $m[1]; sort($all);
            return [$sum[0], $bars[1], $all];
        };
        foreach (['', '?from='.now('Europe/London')->subDays(3)->format('Y-m-d').'&to='.now('Europe/London')->format('Y-m-d'), '?from=2026-01-01&to=2026-12-31'] as $dates) {
            config(['ra_phone_layout.match' => (string) $this->shop]);
            $on = $this->page($this->owner, $dates);
            config(['ra_phone_layout.match' => '0']);
            $off = $this->page($this->owner, $dates);
            [$a, $b] = [$numbers($on), $numbers($off)];
            $this->assertSame($b[0], $a[0]); $this->assertSame($b[1], $a[1]);
            // With the switch on, the four places are there twice: in the card, and in the row of boxes.
            $twice = array_map(fn ($k) => preg_match('/>'.$k.'<strong>([^<]*)</', $off, $x) ? $x[1] : null, ['Unprocessed', 'Repair', 'QC', 'Stock']); $more = [...$b[2], ...$twice]; sort($more);
            $this->assertSame($more, $a[2]);
            foreach (['name="from" value="', 'name="to" value="'] as $box) $this->assertSame(substr($off, strpos($off, $box), 40), substr($on, strpos($on, $box), 40));
        }
        config(['ra_phone_layout.match' => (string) $this->shop]);
        $this->actingAs($this->owner)->get('/pos/phones/dashboard?from=2020-01-01&to=2026-12-31')->assertSessionHasErrors('from');
        $this->get('/pos/phones/dashboard?from=2026-02-01&to=2026-01-01')->assertSessionHasErrors('to');
    }

    public function test_the_numbers_stay_inside_the_shop_and_the_branches_a_person_works_at(): void
    {
        $this->busy();
        // Another shop's phones and sale, and a second branch of this shop where the manager does not work.
        $this->stock($this->other, $this->otherBranch, 20, 5);
        $this->sell($this->other, $this->otherBranch, [20, 21, 22]);
        $far = RaBranch::create(['ra_shop_id' => $this->shop, 'name' => 'Far one', 'address' => '2 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 2ST']);
        $this->stock($this->owner, $far, 30, 3);
        $mia = $this->person('mia', 'manager', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $mia->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue(OldDashboard::on($mia));
        $owner = $this->page($this->owner); $hers = $this->page($mia);
        $this->assertStringContainsString('<span>IMEI Stock</span><strong>5</strong>', $owner);
        $this->assertStringContainsString('<span>IMEI Stock</span><strong>2</strong>', $hers);
        foreach ([$owner, $hers] as $html) { $this->assertStringContainsString('£300.00 from 1 sale, before returns', $html); $this->assertStringNotContainsString('£450.00', $html); $this->assertStringNotContainsString('Trade two', $html); }
        // No cost and no profit is on the page, for anybody: it has none today.
        foreach (['Cost', 'Profit', 'Purchase', '£100.00', '£700.00'] as $no) $this->assertStringNotContainsString($no, $this->part($hers, '<div class="hm">', '<script>'), $no);
        // The two links go to reports. A manager the owner has not given the reports to does not get them, and still gets the page.
        $this->assertStringContainsString('>Summary report</a>', $hers);
        DB::table('ra_phone_people')->insert(['user_id' => $mia->id, 'ra_shop_id' => $this->shop, 'off' => json_encode(['reports']), 'updated_by' => $this->owner->id, 'updated_at' => now()]);
        $hers = $this->page($mia);
        $this->assertStringNotContainsString("Today's activity", html_entity_decode($hers, ENT_QUOTES)); $this->assertStringNotContainsString('Summary report', $hers);
        $this->inOrder(['Sales Over Time', 'Collapse / expand', 'Shop Repairs — today', 'Collapse / expand', 'Booked in today'], $hers);
        $this->actingAs($mia)->get(route('ra.phones.activity'))->assertForbidden();
    }

    public function test_another_trader_shop_keeps_our_words_and_a_cashier_still_cannot_open_the_page(): void
    {
        $this->busy();
        $this->stock($this->other, $this->otherBranch, 20, 2);
        $this->assertFalse(OldDashboard::on($this->other));
        $html = $this->page($this->other);
        $this->assertStringContainsString('<h1>Dashboard</h1>', $html);
        $this->actingAs($this->other)->get('/pos/phones/dashboard')->assertSeeInOrder(['Dashboard', 'From', 'To', 'Show', 'Sales', 'Top selling', 'How many sold', 'Repairs today', 'Booked in', 'Repaired', 'Handed over', 'In progress', 'Ready to collect', 'Payments taken', 'Refunds paid',
            'Phones by place', 'Unprocessed', 'Repair', 'QC', 'Stock', 'Returned in these dates', 'Other items in stock']);
        foreach (self::OLD as $old) $this->assertStringNotContainsString($old, $html, $old);
        // A cashier is not let in, with the switch on or off, and is never matched to the old POS.
        $cas = $this->person('cas', 'cashier', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $cas->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse(OldDashboard::on($cas));
        $this->actingAs($cas)->get('/pos/phones/dashboard')->assertForbidden();
        config(['ra_phone_layout.match' => '0']);
        $this->actingAs($cas)->get('/pos/phones/dashboard')->assertForbidden();
    }
}
