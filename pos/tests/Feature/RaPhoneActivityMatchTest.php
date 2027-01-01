<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{Accounts, OldActivity, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The Activity Report in the words and order of a phone trader's old POS (switch RA_PHONE_MATCH_SHOPS).
 * Made-up people, phones and numbers. Every figure the report shows is checked against a sum worked out by hand here.
 */
class RaPhoneActivityMatchTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $manager; private User $other; private RaBranch $branch; private RaBranch $second; private RaBranch $far; private int $shop;

    private const OLD = ['Simple', 'Detailed', 'Sale', 'Sale &amp; Purchase', 'Purchase', 'IMEIs Sold'];
    private const OURS = ['Sales', 'Sold and bought by model', 'Day by day', 'Phones bought', 'Returns', 'By sale type', 'Best customers'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        [$this->owner, $this->branch] = $this->shop('one');
        [$this->other, $this->far] = $this->shop('two');
        $this->shop = (int) $this->owner->ra_shop_id;
        $this->second = RaBranch::create(['ra_shop_id' => $this->shop, 'name' => 'Second one', 'address' => '2 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 2ST']);
        $this->manager = $this->person('mia', 'manager', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->manager->id, 'created_at' => now(), 'updated_at' => now()]);
        // Both shops have the phone trader screens. Only the first is matched to its old POS.
        config(['ra_phone_trade.shops' => $this->shop.','.$this->other->ra_shop_id, 'ra_phone_layout.match' => (string) $this->shop, 'ra_financial.actions_enabled' => true]);
    }

    private function shop(string $n): array
    {
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "activity-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "activity-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function imei(int $n): string
    {
        $b = '35000000'.str_pad((string) $n, 6, '0', STR_PAD_LEFT); $t = 0;
        foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; }
        return $b.((10 - $t % 10) % 10);
    }

    /** $n phones bought for £100 each. */
    private function stock(User $by, int $branch, int $from, int $n, string $model = 'iPhone 13'): void
    {
        PhoneStock::save((int) $by->ra_shop_id, $branch, (int) $by->id, array_map(fn ($i) => ['type' => 'Phone', 'make' => 'Apple', 'model' => $model, 'capacity' => '128', 'grade' => 'A', 'colour' => 'Black', 'imei' => $this->imei($i), 'purchase' => '100', 'sale' => '150'], range($from, $from + $n - 1)),
            ['new_supplier' => 'North Supply', 'reference' => 'D'.$from, 'received_on' => now('Europe/London')->toDateString(), 'request_key' => (string) Str::uuid()]);
    }

    /** @param array<int, string> $prices phone number => price in pounds */
    private function sell(User $by, int $branch, array $prices, ?int $customer, array $d, ?int $expect = null): int
    {
        $lines = []; foreach ($prices as $n => $p) $lines[] = ['s' => $this->imei($n), 'p' => $p];
        $url = $this->actingAs($by)->postJson('/pos/phones/sale', $d + ['token' => (string) Str::uuid(), 'branch_id' => $branch, 'sale_type' => 'Wholesale', 'customer_id' => $customer, 'lines' => $lines, 'expect' => $expect ?? (int) round(array_sum($prices) * 100)])->assertOk()->json('url');
        return (int) preg_replace('/\D+/', '', parse_url($url, PHP_URL_PATH));
    }

    private function add(string $name, string $kind = 'customer'): object
    {
        $this->actingAs($this->owner)->post('/pos/accounts/new', ['name' => $name, 'kind' => $kind])->assertSessionHasNoErrors();
        return Accounts::find($this->shop, (int) DB::table('ra_trade_accounts')->max('id'));
    }

    /** Every card on the page: title => its rows, each a list of the words in its cells. The first row of a table is its headings. */
    private function cards(string $html): array
    {
        $out = [];
        foreach (array_slice(explode('<div class="card"><h2>', $html), 1) as $part) {
            [$title, $rest] = explode('</h2>', $part, 2);
            preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/s', $rest, $rows);
            $out[html_entity_decode($title)] = array_map(function ($r) { preg_match_all('/<t[hd]\b[^>]*>(.*?)<\/t[hd]>/s', $r, $c); return array_map(fn ($x) => trim(html_entity_decode(strip_tags($x))), $c[1]); }, $rows[1]);
        }
        return $out;
    }

    private function report(User $as, string $form, array $more = []): array
    {
        return $this->cards($this->actingAs($as)->get('/pos/phones/activity?'.http_build_query(['form' => $form] + $more))->assertOk()->getContent());
    }

    /** The headings, the lines and the foot of the one list on a page. */
    private function listed(string $html): array
    {
        $cells = function (string $part) { preg_match_all('/<t[hd]\b[^>]*>(.*?)<\/t[hd]>/s', $part, $c); return array_map(fn ($x) => trim(html_entity_decode(strip_tags($x))), $c[1]); };
        preg_match('/<thead>(.*?)<\/thead><tbody>(.*?)<\/tbody>\s*(?:<tfoot>(.*?)<\/tfoot>)?/s', $html, $m);
        preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/s', $m[2], $rows);
        return [$cells($m[1]), array_map($cells, $rows[1]), $cells($m[3] ?? '')];
    }

    public function test_with_the_switch_off_the_page_is_as_before(): void
    {
        config(['ra_phone_layout.match' => '0']);
        $this->stock($this->owner, (int) $this->branch->id, 1, 1);
        $this->sell($this->owner, (int) $this->branch->id, [1 => '150'], null, ['pay' => 'cash', 'cash' => '150']);
        $page = $this->actingAs($this->owner)->get('/pos/phones/activity')->assertOk()->assertSee('<h1>Activity</h1>', false)->assertSee('Show activity')->assertSeeInOrder(['From', 'To', 'Report', 'IMEIs sold', 'Every phone sold, with its price, cost and profit.', ...self::OURS])
            ->assertDontSee('Activity Report')->assertDontSee('Report Type')->assertDontSee('Date Range')->assertDontSee('Show Activity')->assertDontSee('Leave empty for today only.')->assertDontSee('Nothing in these dates');
        foreach (['Quick overview of sales', 'Full breakdown with item activity', 'Monthly Sales Spreadsheet', 'IMEIs Sold'] as $w) $page->assertDontSee($w);
        // The first of our own choices is still the one that is ticked, and it still has our columns.
        $this->assertMatchesRegularExpression('/name="form" value="imeis"\s+checked/', $page->getContent());
        [$heads, $rows, $foot] = $this->listed($this->get('/pos/phones/activity?form=imeis')->assertOk()->assertSee('<h1>IMEIs sold</h1>', false)->assertDontSee('Page Total')->getContent());
        $this->assertSame(['Date', 'Sale', 'Customer', 'Type', 'IMEI', 'Item', 'Price', 'Cost', 'Profit', 'VAT'], $heads);
        $this->assertSame([$this->imei(1), '£150.00', '£100.00', '£50.00'], [$rows[0][4], $rows[0][6], $rows[0][7], $rows[0][8]]);
        $this->assertSame('Total', $foot[0]);
        // The old report types are not ours to open.
        foreach (array_diff(array_keys(OldActivity::FORMS), ['imeis']) as $f) $this->get("/pos/phones/activity?form=$f")->assertSessionHasErrors('form');
        // The other trader was never matched, with the switch on or off.
        config(['ra_phone_layout.match' => (string) $this->shop]);
        $this->actingAs($this->other)->get('/pos/phones/activity')->assertOk()->assertSee('Show activity')->assertDontSee('Report Type');
        $this->get('/pos/phones/activity?form=simple')->assertSessionHasErrors('form');
    }

    public function test_the_form_has_the_old_words_in_the_old_order(): void
    {
        $page = $this->actingAs($this->owner)->get('/pos/phones/activity')->assertOk()->assertSee('<h1>Activity Report</h1>', false)
            ->assertSeeInOrder(['Date Range', 'Leave empty for today only.', 'Report Type',
                'Simple', 'Quick overview of sales, purchases, expenses and cash position.',
                'Detailed', 'Full breakdown with item activity, account balances, profit/loss and stock value.',
                'Sale', 'Sales activity only, broken down by item.',
                'Sale &amp; Purchase', 'Sales and purchases side by side.',
                'Purchase', 'Purchases activity only, broken down by item.',
                'IMEIs Sold', 'List of individual IMEI devices sold in the period.',
                ...self::OURS, 'Show Activity'], false)
            ->assertDontSee('Show activity')->assertDontSee('Monthly Sales Spreadsheet')->assertDontSee('Nothing in these dates')->assertDontSee('Sales Amount');
        $html = $page->getContent();
        // Six old choices, then our seven, and nothing else. The first one is chosen. Our own "IMEIs sold" gave way to the old "IMEIs Sold".
        preg_match_all('/name="form" value="([a-z]+)"/', $html, $m);
        $this->assertSame(['simple', 'detailed', 'sale', 'both', 'purchase', 'imeis', 'sales', 'models', 'days', 'bought', 'returns', 'types', 'customers'], $m[1]);
        $this->assertMatchesRegularExpression('/name="form" value="simple"\s+checked/', $html);
        $this->assertSame(1, preg_match_all('/name="form" value="[a-z]+"\s+checked/', $html));
        $this->assertStringNotContainsString('IMEIs sold', $html);
        // Empty dates: nothing is filled in, and the report is for today only.
        $this->assertMatchesRegularExpression('/name="from" value=""/', $html);
        $this->assertMatchesRegularExpression('/name="to" value=""/', $html);
        $today = now('Europe/London')->format('d/m/Y');
        $this->get('/pos/phones/activity?form=simple&from=&to=')->assertOk()->assertSee('<h1>Simple Activity Report</h1>', false)->assertSee("$today to $today")->assertSee('Print Receipt');
        // The button is the first thing after the choices, at the left as every button of ours is: no other button stands before it in the form.
        $form = substr($html, strpos($html, '<form method="get"'));
        $this->assertSame('Show Activity', trim(strip_tags(substr($form, strpos($form, '<button'), strpos($form, '</button>') - strpos($form, '<button')))));
        // A manager of the matched shop gets the same form.
        $this->actingAs($this->manager)->get('/pos/phones/activity')->assertOk()->assertSee('Report Type')->assertSee('Show Activity');
    }

    public function test_imeis_sold_has_the_old_columns_and_a_page_total(): void
    {
        $b = (int) $this->branch->id;
        $this->stock($this->owner, $b, 1, 4);
        // One phone got a new screen for £12.50 before it was sold.
        PhoneStock::cost($this->shop, (int) DB::table('ra_serial_units')->where('serial', $this->imei(2))->value('id'), (int) $this->owner->id, 1250, 'New screen');
        $buyer = $this->add('Buyer Ltd');
        // A bulk sale of three phones on account: £150.00 + £160.00 + £170.50 = £480.50.
        $this->sell($this->owner, $b, [1 => '150', 2 => '160', 3 => '170.50'], (int) $buyer->ra_customer_id, ['pay' => 'account']);
        $today = now('Europe/London')->format('d/m/Y');
        $page = $this->actingAs($this->owner)->get('/pos/phones/activity?form=imeis')->assertOk()->assertSee("<h1>Sold IMEIs Report $today to $today</h1>", false);
        [$heads, $rows, $foot] = $this->listed($page->getContent());
        $this->assertSame(['#', 'Created At', 'Company', 'Sale Type', 'IMEI', 'Manufacturer', 'Model', 'Grade', 'Capacity', 'Colour', 'Purchase Price', 'Extra Costs', 'Sale Price', 'Profit/Loss', 'User'], $heads);
        $this->assertCount(3, $rows);
        $line = fn (int $n) => array_merge(array_slice($rows[$n], 0, 1), array_slice($rows[$n], 2));
        $unit = DB::table('ra_phone_products')->where('ra_shop_id', $this->shop)->first();
        $same = ['Buyer Ltd', 'Wholesale'];
        $this->assertSame(['1', ...$same, $this->imei(1), 'Apple', 'iPhone 13', 'A', $unit->capacity, 'Black', '£100.00', '£0.00', '£150.00', '£50.00', 'Person one'], $line(0));
        // £160.00 less £100.00 and the £12.50 screen = £47.50
        $this->assertSame(['2', ...$same, $this->imei(2), 'Apple', 'iPhone 13', 'A', $unit->capacity, 'Black', '£100.00', '£12.50', '£160.00', '£47.50', 'Person one'], $line(1));
        $this->assertSame(['3', ...$same, $this->imei(3), 'Apple', 'iPhone 13', 'A', $unit->capacity, 'Black', '£100.00', '£0.00', '£170.50', '£70.50', 'Person one'], $line(2));
        $this->assertStringStartsWith(now('Europe/London')->format('d M Y'), $rows[0][1]);
        // Page Total: £300.00 bought, £12.50 extra, £480.50 sold, and £480.50 - £312.50 = £168.00 profit. Nothing under the other headings.
        $this->assertSame(['Page Total', '', '', '', '', '', '', '', '', '', '£300.00', '£12.50', '£480.50', '£168.00', ''], $foot);

        // A cost written on a phone after it was sold is not what that sale cost: its two cost cells stay empty, and so do their totals.
        PhoneStock::cost($this->shop, (int) DB::table('ra_serial_units')->where('serial', $this->imei(3))->value('id'), (int) $this->owner->id, 900, 'Late invoice');
        [, $rows, $foot] = $this->listed($this->get('/pos/phones/activity?form=imeis')->assertOk()->getContent());
        $this->assertSame(['', '', '£170.50', '£70.50'], array_slice($rows[2], 10, 4));
        $this->assertSame(['', '', '£480.50', '£168.00'], array_slice($foot, 10, 4));

        // The file and the receipt print carry the same headings.
        $csv = $this->get('/pos/phones/activity?form=imeis&format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('#,"Created At",Company,"Sale Type",IMEI,Manufacturer,Model,Grade,Capacity,Colour,"Purchase Price","Extra Costs","Sale Price",Profit/Loss,User', $csv);
        $this->assertStringContainsString($this->imei(2), $csv);
        $this->get('/pos/phones/activity?form=imeis&format=slip')->assertOk()->assertSee('Sold IMEIs Report')->assertSee('Sale Price')->assertSee('£480.50');
    }

    public function test_simple_and_detailed_show_a_small_day_to_the_penny(): void
    {
        $b = (int) $this->branch->id;
        // Bought today: six phones at £100.00 = £600.00.
        $this->stock($this->owner, $b, 1, 6);
        $buyer = $this->add('Buyer Ltd'); $c = (int) $buyer->ra_customer_id;
        // Sold today: one for cash, two on account, one by card. 4 phones, £600.00.
        $this->sell($this->owner, $b, [1 => '150'], null, ['pay' => 'cash', 'cash' => '150']);
        $this->sell($this->owner, $b, [2 => '150', 3 => '150'], $c, ['pay' => 'account']);
        $this->sell($this->owner, $b, [4 => '150'], $c, ['pay' => 'card']);
        // One of the two left goes to QC.
        $this->actingAs($this->owner)->post('/pos/phones/move', ['to' => 'qc', 'imeis' => $this->imei(5)])->assertSessionHasNoErrors();
        // A repair booked in for £40.00 and handed over the same day for cash, with £5.00 extra: £45.00 on the receipt.
        $this->postJson('/pos/phones/repairs/new', ['request_key' => (string) Str::uuid(), 'branch_id' => $b, 'name' => 'Harbour Mobiles', 'phone' => '07700900123', 'items' => [['make' => 'Apple', 'model' => 'iPhone 11', 'imei' => $this->imei(90), 'fault' => 'Cracked screen', 'cost' => '40', 'warranty' => 30]]])->assertOk();
        $repair = (int) DB::table('ra_repairs')->where('ra_shop_id', $this->shop)->value('id');
        $this->postJson('/pos/phones/repairs/handover', ['request_key' => (string) Str::uuid(), 'items' => [['id' => $repair, 'charge' => '40', 'outcome' => 'repaired']], 'receiver' => 'Sam Lee', 'method' => 'customer_collection', 'checked' => true, 'pay' => 'cash', 'extra' => '5', 'expect' => 4500, 'expect_back' => 0])->assertOk();
        // Paid out today: £20.00 rent in cash on the Expenses page, and £50.00 to the supplier by bank.
        $rent = DB::table('ra_expense_categories')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Rent', 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_expenses')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $b, 'ra_expense_category_id' => $rent, 'spent_on' => now('Europe/London')->toDateString(), 'paid_to' => 'Landlord', 'total_pence' => 2000, 'vat_pence' => 0, 'method' => 'cash', 'request_key' => (string) Str::uuid(), 'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        Accounts::sync($this->shop);
        $supplier = (int) DB::table('ra_trade_accounts')->where('ra_shop_id', $this->shop)->whereNotNull('ra_po_supplier_id')->value('id');
        $this->post("/pos/accounts/$supplier/money", ['direction' => 'out', 'amount' => '50', 'method' => 'bank', 'paid_on' => now('Europe/London')->toDateString(), 'request_key' => (string) Str::uuid(), 'branch_id' => $b])->assertSessionHasNoErrors();
        $phone = 'Phone Apple iPhone 13 '.DB::table('ra_phone_products')->where('ra_shop_id', $this->shop)->where('model', 'iPhone 13')->value('capacity').' A';

        // ---- Simple
        $page = $this->actingAs($this->owner)->get('/pos/phones/activity?form=simple')->assertOk()->assertSee('<h1>Simple Activity Report</h1>', false)->assertSee('Print Receipt')
            ->assertSeeInOrder(['Sales &amp; Shop Repairs', 'Shop Repairs Only', 'Money Paid Out', 'Item Breakdown — IMEI'], false)->assertDontSee('Cash Account Balance')->assertDontSee('Download PDF');
        $s = $this->cards($page->getContent());
        $this->assertSame(['Sales & Shop Repairs', 'Shop Repairs Only', 'Money Paid Out', 'Item Breakdown — IMEI'], array_keys($s));
        // £600.00 of phones, £45.00 of repair in cash: £645.00. Cash £150.00 + £45.00, card £150.00, on account £300.00.
        $this->assertSame([
            ['Description', 'Amount', 'Qty'],
            ['Sales Amount', '£600.00', '4'], ['Sales Discount', '£0.00', '-'], ['Sales Return', '£0.00', '0'], ['Sales Return Discount', '£0.00', '-'],
            ['Shop Repair Cash', '£45.00', '-'], ['Shop Repair Card', '£0.00', '-'], ['Sales Total', '£645.00', ''],
            ['Sales & Shop Repairs Breakdown', '', ''], ['Cash', '£195.00', ''], ['Card', '£150.00', ''], ['Bank', '£0.00', ''], ['Credit', '£300.00', ''],
        ], $s['Sales & Shop Repairs']);
        // Booked in today and handed over today, never marked repaired in between.
        $this->assertSame([['Description', 'Amount'], ['Shop Repairs Amount — booked', '£40.00'], ['Shop Repairs Amount — repaired', '£0.00'], ['Shop Repairs Amount — handed over', '£40.00'], ['Shop Repairs Additional Charges', '£5.00']], $s['Shop Repairs Only']);
        $this->assertSame([['Description', 'Amount'], ['Expenses - Cash', '£20.00'], ['Expenses - Bank', '£0.00'], ['Total Expenses', '£20.00'], ['Suppliers & others - Cash', '£0.00'], ['Suppliers & others - Bank', '£50.00'], ['Total to Suppliers & others', '£50.00'], ['Total Paid Out', '£70.00']], $s['Money Paid Out']);
        $this->assertSame([['Description', 'Qty', 'Amount', 'Discount', 'After discount'], [$phone, '4', '£600.00', '£0.00', '£600.00'], ['Total', '4', '£600.00', '£0.00', '£600.00']], $s['Item Breakdown — IMEI']);
        // The receipt print is the same report.
        $this->get('/pos/phones/activity?form=simple&format=slip')->assertOk()->assertSee('Simple Activity Report')->assertSeeInOrder(['Sales Amount', '£600.00', 'Sales Total', '£645.00', 'Credit', '£300.00', 'Total Paid Out', '£70.00'])->assertSee('80mm');

        // ---- Detailed
        $page = $this->get('/pos/phones/activity?form=detailed')->assertOk()->assertSee('<h1>Activity Report (Detailed)</h1>', false)->assertSee('>Back</a>', false)
            ->assertDontSee('Export to PDF')->assertDontSee('Account Activity')->assertDontSee('IMEI Items Sold Profit/Loss')->assertDontSee('Print Receipt');
        $d = $this->cards($page->getContent());
        $stockAt = array_values(array_filter(array_keys($d), fn ($k) => str_starts_with($k, 'Stock with Value at ')))[0];
        // The left half top to bottom, then the right half.
        $this->assertSame(['Sales', 'Item Sales', 'Shop Repairs', $stockAt, 'Purchases', 'Item Purchases'], array_keys($d));
        $this->assertMatchesRegularExpression('/^Stock with Value at \d\d\/\d\d\/\d{4} \d\d:\d\d$/', $stockAt);
        // Without the repair: £600.00, cash £150.00, card £150.00, on account £300.00.
        $sales = [
            ['Description', 'Amount', 'Quantity'],
            ['Sales Amount', '£600.00', '4'], ['Sales Discount', '£0.00', ''], ['Sales Return', '£0.00', '0'], ['Sales Return Discount', '£0.00', ''], ['Sales Total', '£600.00', ''],
            ['Sales breakdown', '', ''], ['Cash', '£150.00', ''], ['Card', '£150.00', ''], ['Bank', '£0.00', ''], ['Credit', '£300.00', ''],
        ];
        $this->assertSame($sales, $d['Sales']);
        $items = [['IMEI Item', 'Quantity', 'Amount'], ['Category: Phone', '4', '£600.00'], [$phone, '4', '£600.00'], ['NON IMEI Item', 'Quantity', 'Amount', 'Cost', 'Profit'], ['GRAND TOTAL', '0', '£0.00', '£0.00', '£0.00']];
        $this->assertSame($items, $d['Item Sales']);
        $repairs = [['Description', 'Amount', 'Quantity'], ['Shop Repairs Amount — booked', '£40.00', '1'], ['Shop Repairs Amount — repaired', '£0.00', '0'], ['Shop Repairs Amount — handed over', '£40.00', '1'], ['Shop Repairs Additional Charges', '£5.00', '1']];
        $this->assertSame($repairs, $d['Shop Repairs']);
        // Two phones are left, £100.00 each: one in QC, one in stock.
        $this->assertSame([['Location', 'Qty', 'Value'], ['Unprocessed', '0', '£0.00'], ['Repairs', '0', '£0.00'], ['Quality Control', '1', '£100.00'], ['Stock', '1', '£100.00'], ['Non-Imei', '0', '£0.00'], ['Total', '2', '£200.00']], $d[$stockAt]);
        $bought = [['Description', 'Amount', 'Quantity'], ['Purchase Amount', '£600.00', '6'], ['Purchase Return', '£0.00', '0'], ['Purchase Total', '£600.00', '']];
        $this->assertSame($bought, $d['Purchases']);
        $boughtItems = [['IMEI Item', 'Quantity', 'Amount'], [$phone, '6', '£600.00'], ['GRAND TOTAL', '6', '£600.00'], ['NON IMEI Item', 'Quantity', 'Amount'], ['GRAND TOTAL', '0', '£0.00']];
        $this->assertSame($boughtItems, $d['Item Purchases']);

        // ---- The three smaller ones are parts of Detailed, in the old order.
        $this->assertSame(['Sales' => $sales, 'Item Sales' => $items, 'Shop Repairs' => $repairs], $this->report($this->owner, 'sale'));
        $this->assertSame(['Sales' => $sales, 'Item Sales' => $items, 'Shop Repairs' => $repairs, 'Purchases' => $bought, 'Item Purchases' => $boughtItems], $this->report($this->owner, 'both'));
        $this->assertSame(['Purchases' => $bought, 'Item Purchases' => $boughtItems], $this->report($this->owner, 'purchase'));
        $this->get('/pos/phones/activity?form=sale')->assertSee('<h1>Activity Report (Sale Only)</h1>', false)->assertSee('>Back</a>', false);
        $this->get('/pos/phones/activity?form=both')->assertSee('<h1>Activity Report (Sale &amp; Purchase)</h1>', false);
        $this->get('/pos/phones/activity?form=purchase')->assertSee('<h1>Activity Report (Purchase Only)</h1>', false);
        // Yesterday had none of it.
        $y = now('Europe/London')->subDay()->toDateString();
        $this->assertSame(['Sales Amount', '£0.00', '0'], $this->report($this->owner, 'detailed', ['from' => $y, 'to' => $y])['Sales'][1]);
        $this->assertSame(['Purchase Amount', '£0.00', '0'], $this->report($this->owner, 'detailed', ['from' => $y, 'to' => $y])['Purchases'][1]);

        // ---- A phone comes back and the £150.00 stays on the customer's account: £600.00 - £150.00 = £450.00.
        $this->post('/pos/phones/returns/new/customer', ['imeis' => $this->imei(3), 'place' => 'in_stock', 'money' => 'account', 'category' => 'unwanted', 'reason' => 'Not needed now', 'request_key' => (string) Str::uuid(), 'expect' => 15000])->assertSessionHasNoErrors();
        $d = $this->report($this->owner, 'detailed');
        // How it was paid is left out on a day with a return, because it no longer comes to the total.
        $this->assertSame([['Description', 'Amount', 'Quantity'], ['Sales Amount', '£600.00', '4'], ['Sales Discount', '£0.00', ''], ['Sales Return', '£150.00', '1'], ['Sales Return Discount', '£0.00', ''], ['Sales Total', '£450.00', '']], $d['Sales']);
        $this->assertSame(['Stock', '2', '£200.00'], $d[array_keys($d)[3]][4]);
        $s = $this->report($this->owner, 'simple');
        $this->assertSame([['Description', 'Amount', 'Qty'], ['Sales Amount', '£600.00', '4'], ['Sales Discount', '£0.00', '-'], ['Sales Return', '£150.00', '1'], ['Sales Return Discount', '£0.00', '-'], ['Shop Repair Cash', '£45.00', '-'], ['Shop Repair Card', '£0.00', '-'], ['Sales Total', '£495.00', '']], $s['Sales & Shop Repairs']);
        $this->get('/pos/phones/activity?form=simple')->assertSee('left out');
    }

    public function test_a_discount_and_money_kept_back_on_a_return(): void
    {
        $b = (int) $this->branch->id;
        $this->stock($this->owner, $b, 1, 3);
        $buyer = $this->add('Buyer Ltd'); $c = (int) $buyer->ra_customer_id;
        // Two phones at £150.00 with £10.00 off the sale, by card: £290.00. One more for £150.00 in cash.
        $this->sell($this->owner, $b, [1 => '150', 2 => '150'], $c, ['pay' => 'card', 'discount' => '10'], 29000);
        $this->sell($this->owner, $b, [3 => '150'], $c, ['pay' => 'cash', 'cash' => '150']);
        $d = $this->report($this->owner, 'detailed');
        // Before the discount £450.00, the discount £10.00, so £440.00: card £290.00, cash £150.00.
        $this->assertSame([['Description', 'Amount', 'Quantity'], ['Sales Amount', '£450.00', '3'], ['Sales Discount', '£10.00', ''], ['Sales Return', '£0.00', '0'], ['Sales Return Discount', '£0.00', ''], ['Sales Total', '£440.00', ''],
            ['Sales breakdown', '', ''], ['Cash', '£150.00', ''], ['Card', '£290.00', ''], ['Bank', '£0.00', ''], ['Credit', '£0.00', '']], $d['Sales']);
        // What one phone was before the discount is not kept, so the amount of each kind is left out. How many is certain.
        $this->assertSame(['IMEI Item', 'Quantity'], $d['Item Sales'][0]);
        $this->assertSame(['Category: Phone', '3'], $d['Item Sales'][1]);
        $this->assertSame(['NON IMEI Item', 'Quantity', 'Cost', 'Profit'], $d['Item Sales'][3]);
        $s = $this->report($this->owner, 'simple');
        $this->assertSame(['Description', 'Qty', 'After discount'], $s['Item Breakdown — IMEI'][0]);
        $this->assertSame(['Total', '3', '£440.00'], end($s['Item Breakdown — IMEI']));

        // The cash phone comes back and the shop keeps £15.00 of the £150.00: £135.00 goes back in cash.
        $this->post('/pos/phones/returns/new/customer', ['imeis' => $this->imei(3), 'place' => 'in_stock', 'money' => 'cash', 'keep' => '15', 'category' => 'unwanted', 'reason' => 'Not needed now', 'request_key' => (string) Str::uuid(), 'expect' => 15000])->assertSessionHasNoErrors();
        $this->assertSame(1500, (int) DB::table('ra_phone_returns')->where('ra_shop_id', $this->shop)->value('kept_pence'));
        // £450.00 - £10.00 - £150.00 + £15.00 = £305.00
        $this->assertSame([['Description', 'Amount', 'Quantity'], ['Sales Amount', '£450.00', '3'], ['Sales Discount', '£10.00', ''], ['Sales Return', '£150.00', '1'], ['Sales Return Discount', '£15.00', ''], ['Sales Total', '£305.00', '']], $this->report($this->owner, 'detailed')['Sales']);
    }

    public function test_how_it_was_paid_is_what_was_paid_at_the_sale_itself(): void
    {
        $b = (int) $this->branch->id;
        $this->stock($this->owner, $b, 1, 3);
        $buyer = $this->add('Buyer Ltd'); $c = (int) $buyer->ra_customer_id;
        // £150.00 in cash from a £200.00 note: the £50.00 change is not a sale.
        $this->sell($this->owner, $b, [1 => '150'], $c, ['pay' => 'cash', 'cash' => '200']);
        // £150.00 paid £50.00 in cash and £40.00 by card, so £60.00 stays on the account.
        $this->sell($this->owner, $b, [2 => '150'], $c, ['pay' => 'split', 'cash' => '50', 'card' => '40']);
        // £150.00 all on account.
        $this->sell($this->owner, $b, [3 => '150'], $c, ['pay' => 'account']);
        // Cash £150.00 + £50.00, card £40.00, on account £60.00 + £150.00: £450.00.
        $want = [['Description', 'Amount', 'Quantity'], ['Sales Amount', '£450.00', '3'], ['Sales Discount', '£0.00', ''], ['Sales Return', '£0.00', '0'], ['Sales Return Discount', '£0.00', ''], ['Sales Total', '£450.00', ''],
            ['Sales breakdown', '', ''], ['Cash', '£200.00', ''], ['Card', '£40.00', ''], ['Bank', '£0.00', ''], ['Credit', '£210.00', '']];
        $this->assertSame($want, $this->report($this->owner, 'detailed')['Sales']);
        // The customer then pays £100.00 off the account by bank. That is money received, not a sale: the day's sales stay as they were,
        // and money coming in is never "paid out".
        $this->actingAs($this->owner)->post("/pos/accounts/$buyer->id/money", ['direction' => 'in', 'amount' => '100', 'method' => 'bank', 'paid_on' => now('Europe/London')->toDateString(), 'request_key' => (string) Str::uuid(), 'branch_id' => $b])->assertSessionHasNoErrors();
        $this->assertSame(11000, Accounts::balance($this->shop, Accounts::find($this->shop, (int) $buyer->id)));
        $this->assertSame($want, $this->report($this->owner, 'detailed')['Sales']);
        $s = $this->report($this->owner, 'simple');
        $this->assertSame(['Total Paid Out', '£0.00'], end($s['Money Paid Out']));
        $this->assertSame(['Credit', '£210.00', ''], end($s['Sales & Shop Repairs']));
    }

    public function test_another_shop_and_another_branch_never_show_and_a_cashier_cannot_open_it(): void
    {
        $b = (int) $this->branch->id; $two = (int) $this->second->id;
        $this->stock($this->owner, $b, 1, 1);
        $this->stock($this->owner, $two, 11, 2, 'iPhone 12');
        $this->stock($this->other, (int) $this->far->id, 21, 3, 'iPhone 11');
        // Main branch £150.00, second branch £160.00, the other shop £170.00. All cash, all today.
        $this->sell($this->owner, $b, [1 => '150'], null, ['pay' => 'cash', 'cash' => '150']);
        $this->sell($this->owner, $two, [11 => '160'], null, ['pay' => 'cash', 'cash' => '160']);
        $this->sell($this->other, (int) $this->far->id, [21 => '170'], null, ['pay' => 'cash', 'cash' => '170']);

        // The owner works at both branches: £310.00, and never the other shop's £170.00.
        $o = $this->report($this->owner, 'detailed');
        $this->assertSame(['Sales Amount', '£310.00', '2'], $o['Sales'][1]);
        $this->assertSame(['Purchase Amount', '£300.00', '3'], $o['Purchases'][1]);
        $this->assertSame(['Total', '1', '£100.00'], end($o[array_keys($o)[3]]));
        // The manager works at the main branch only.
        $m = $this->report($this->manager, 'detailed');
        $this->assertSame(['Sales Amount', '£150.00', '1'], $m['Sales'][1]);
        $this->assertSame(['Cash', '£150.00', ''], $m['Sales'][7]);
        $this->assertSame(['Purchase Amount', '£100.00', '1'], $m['Purchases'][1]);
        $this->assertSame(['Total', '0', '£0.00'], end($m[array_keys($m)[3]]));
        $this->assertSame(['Total', '1', '£150.00', '£0.00', '£150.00'], end($this->report($this->manager, 'simple')['Item Breakdown — IMEI']));
        foreach (['simple', 'detailed', 'sale', 'both', 'purchase', 'imeis'] as $f) {
            $html = $this->actingAs($this->manager)->get("/pos/phones/activity?form=$f")->assertOk()->getContent();
            foreach (['iPhone 12', 'iPhone 11', $this->imei(11), $this->imei(21), '£160.00', '£170.00', '£310.00'] as $no) $this->assertStringNotContainsString($no, $html, "$f: $no");
            $html = $this->actingAs($this->owner)->get("/pos/phones/activity?form=$f")->assertOk()->getContent();
            foreach (['iPhone 11', $this->imei(21), '£170.00'] as $no) $this->assertStringNotContainsString($no, $html, "$f: $no");
        }
        [, $rows, $foot] = $this->listed($this->actingAs($this->manager)->get('/pos/phones/activity?form=imeis')->getContent());
        $this->assertCount(1, $rows);
        $this->assertSame(['£100.00', '£0.00', '£150.00', '£50.00'], array_slice($foot, 10, 4));

        // Goods that came in on a purchase order are not in the deliveries these cards add up, so with one in the dates the purchases are left out, not shown short.
        DB::table('ra_goods_receipts')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $two, 'ra_purchase_order_id' => 1, 'ra_purchase_order_line_id' => 1, 'ra_product_id' => 1, 'received_by' => $this->owner->id, 'quantity' => 5, 'idempotency_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(['Sales', 'Item Sales', 'Shop Repairs'], array_slice(array_keys($this->report($this->owner, 'detailed')), 0, 3));
        $this->assertArrayNotHasKey('Purchases', $this->report($this->owner, 'detailed'));
        $this->actingAs($this->owner)->get('/pos/phones/activity?form=purchase')->assertOk()->assertSee('nothing is shown')->assertDontSee('Purchase Amount');
        // It came in at the second branch, so the manager of the main branch still has the purchases there.
        $this->assertSame(['Purchase Amount', '£100.00', '1'], $this->report($this->manager, 'purchase')['Purchases'][1]);

        // A cashier of the matched shop still cannot open the page, whatever the report.
        $cashier = $this->person('cas', 'cashier', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $b, 'user_id' => $cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['', '?form=simple', '?form=detailed', '?form=imeis', '?form=customers', '?form=simple&format=slip'] as $q) $this->actingAs($cashier)->get('/pos/phones/activity'.$q)->assertForbidden();
    }

    public function test_our_own_reports_stay_after_the_old_ones(): void
    {
        $b = (int) $this->branch->id;
        $this->stock($this->owner, $b, 1, 2);
        $buyer = $this->add('Corner Phones');
        $this->sell($this->owner, $b, [1 => '150', 2 => '150'], (int) $buyer->ra_customer_id, ['pay' => 'account']);
        $ranking = '/pos/phones/activity?form=customers&ranking=1';
        $this->actingAs($this->owner)->get($ranking.'&limit=10&months=3')->assertOk()->assertSee('Most profitable customers')->assertSee('Corner Phones');
        $this->get($ranking.'&minimum=1000')->assertOk()->assertDontSee('Corner Phones');
        $this->getJson($ranking.'&limit=999')->assertUnprocessable();
        // The standard activity report remains available.
        $page = $this->actingAs($this->owner)->get('/pos/phones/activity?form=customers')->assertOk()->assertSee('<h1>Best customers</h1>', false)->assertSee('Report Type')->assertSee('Show Activity')->assertSee('Send by WhatsApp');
        [$heads, $rows, $foot] = $this->listed($page->getContent());
        $this->assertSame(['Customer', 'Sales', 'Items kept', 'Total after returns', 'Cost', 'Profit', 'Last sale'], $heads);
        $this->assertSame(['Corner Phones', '1', '2', '£300.00', '£200.00', '£100.00'], array_slice($rows[0], 0, 6));
        $this->assertSame('Total', $foot[0]);
        $this->assertMatchesRegularExpression('/name="form" value="customers"\s+checked/', $page->getContent());
        foreach (OldActivity::OURS as $f) {
            $this->get("/pos/phones/activity?form=$f")->assertOk()->assertSee('<h1>'.\App\Services\Phones\PhoneReports::FORMS[$f].'</h1>', false)->assertDontSee('Page Total');
            $this->get("/pos/phones/activity?form=$f&format=xlsx")->assertOk();
        }
        $this->get('/pos/phones/activity?form=sales&format=slip')->assertOk()->assertSee('80mm')->assertSee('£300.00');
        // A report type that is neither old nor ours is refused.
        $this->get('/pos/phones/activity?form=monthly')->assertSessionHasErrors('form');
    }
}
