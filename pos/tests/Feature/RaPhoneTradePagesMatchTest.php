<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{Accounts, OldTradePages, OldWords, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The buying and selling pages of the phone trader screens in the words and the order of a trader's old POS (switch RA_PHONE_MATCH_SHOPS):
 * parcels, returns both ways, sale orders, trade-ins, the list of sales, and the pages that open from their lists.
 * Only words and order: what is posted and what is saved stay the same. Made-up people, phones and numbers.
 */
class RaPhoneTradePagesMatchTest extends TestCase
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
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "tradematch-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "tradematch-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function imei(int $n): string
    {
        $b = '35000000'.str_pad((string) $n, 6, '0', STR_PAD_LEFT); $t = 0;
        foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; }
        return $b.((10 - $t % 10) % 10);
    }

    /** A delivery of $n phones at £100 each, to sell at £150. Its number comes back. */
    private function stock(User $by, RaBranch $at, int $from, int $n, string $ref = ''): int
    {
        return (int) PhoneStock::save((int) $by->ra_shop_id, (int) $at->id, (int) $by->id, array_map(fn ($i) => ['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128', 'grade' => 'A', 'colour' => 'Black', 'imei' => $this->imei($i), 'purchase' => '100', 'sale' => '150'], range($from, $from + $n - 1)),
            ['new_supplier' => 'North Supply', 'reference' => $ref ?: 'D'.$from, 'received_on' => now()->toDateString(), 'request_key' => (string) Str::uuid()])->id;
    }

    private function account(User $by, string $name, string $kind = 'customer'): object
    {
        $this->actingAs($by)->post('/pos/accounts/new', ['name' => $name, 'kind' => $kind])->assertSessionHasNoErrors();
        return Accounts::find((int) $by->ra_shop_id, (int) DB::table('ra_trade_accounts')->max('id'));
    }

    /** A bulk sale of these phones at £150 each. Its number comes back. */
    private function sell(User $by, RaBranch $at, array $phones, ?int $customer = null): int
    {
        $url = $this->actingAs($by)->postJson('/pos/phones/sale', ['token' => (string) Str::uuid(), 'branch_id' => $at->id, 'sale_type' => 'Wholesale', 'customer_id' => $customer, 'pay' => 'cash',
            'lines' => array_map(fn ($n) => ['s' => $this->imei($n), 'p' => '150'], $phones), 'expect' => 15000 * count($phones)])->assertOk()->json('url');
        return (int) preg_replace('/\D+/', '', parse_url($url, PHP_URL_PATH));
    }

    private function html(User $u, string $url): string
    {
        return $this->actingAs($u)->get($url)->assertOk()->getContent();
    }

    /** The words of the page itself, from its title down: no menu, no tabs, no scripts, tags taken out. */
    private function words(string $html, string $from = 'class="pagehead"'): string
    {
        $a = strpos($html, $from); $this->assertNotFalse($a, $from);
        return html_entity_decode(trim(preg_replace('/\s+/', ' ', preg_replace('/<[^>]+>/', ' ', preg_replace('/<(script|style|datalist|nav)\b.*?<\/\1>/s', '', substr($html, $a))))), ENT_QUOTES);
    }

    private function page(User $u, string $url): string
    {
        return $this->words($this->html($u, $url));
    }

    /** These words come in this order, each after the one before. */
    private function inOrder(array $words, string $text): void
    {
        $at = 0;
        foreach ($words as $w) { $p = strpos($text, $w, $at); $this->assertNotFalse($p, "\"$w\" is not there, or not after the word before it"); $at = $p + strlen($w); }
    }

    private function none(array $words, string $text): void
    {
        foreach ($words as $w) $this->assertStringNotContainsString($w, $text);
    }

    /** The headings of the first table on the page that has this heading in it. */
    private function headings(string $html, string $with): array
    {
        preg_match_all('/<thead>(.*?)<\/thead>/s', $html, $m);
        foreach ($m[1] as $head) {
            preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $head, $th);
            $cells = array_map(fn ($c) => html_entity_decode(trim(preg_replace('/[▾▴]/u', '', strip_tags($c))), ENT_QUOTES), $th[1]);
            if (in_array($with, $cells, true)) return $cells;
        }
        $this->fail("No table has the heading \"$with\"");
    }

    /** What a button of a row says, for every row button on the page, in order. */
    private function rowButtons(string $html): array
    {
        preg_match('/<div class="pl-do[^"]*">(.*?)<\/div>/s', $html, $m);
        $this->assertNotEmpty($m, 'no row buttons');
        preg_match_all('/aria-label="([^"]*)"/', $m[1], $w);
        return array_map(fn ($x) => html_entity_decode($x, ENT_QUOTES), $w[1]);
    }

    /** Every name that a form on the page posts, and for each list the values it can post and the one chosen when the page opens. */
    private function posts(string $html): array
    {
        $html = preg_replace('/<script\b.*?<\/script>/s', '', $html);
        preg_match_all('/<(?:input|textarea|select)\b[^>]*\bname="([^"]+)"/', $html, $n);
        $names = array_values(array_unique($n[1])); sort($names);
        $lists = [];
        preg_match_all('/<select\b[^>]*\b(?:name|id)="([^"]+)"[^>]*>(.*?)<\/select>/s', $html, $s, PREG_SET_ORDER);
        foreach ($s as [, $name, $in]) {
            preg_match_all('/<option\b([^>]*)>/', $in, $o);
            $values = []; $chosen = null;
            foreach ($o[1] as $i => $attrs) {
                $v = preg_match('/\bvalue="([^"]*)"/', $attrs, $x) ? $x[1] : '#'.$i;
                $values[] = $v;
                if (preg_match('/\bselected\b/', $attrs)) $chosen = $v;
            }
            // Nothing marked: the browser takes the first one. Lists that post their words (no value) are compared by how many there are.
            $chosen ??= $values[0] ?? null; sort($values);
            $lists[$name] = [str_starts_with((string) $chosen, '#') ? 'by words' : $chosen, array_map(fn ($v) => str_starts_with($v, '#') ? '#' : $v, $values)];
        }
        ksort($lists);
        return [$names, $lists];
    }

    private function off(): void
    {
        config(['ra_phone_layout.match' => '0']);
    }

    private function on(): void
    {
        config(['ra_phone_layout.match' => (string) $this->shop]);
    }

    // ------------------------------------------------------------------ (a) switch off

    public function test_with_the_switch_off_every_page_has_our_words_and_none_of_the_old_ones(): void
    {
        $batch = $this->stock($this->owner, $this->branch, 1, 4);
        $c = $this->account($this->owner, 'Harbour Mobiles');
        $this->sell($this->owner, $this->branch, [1, 2], (int) $c->ra_customer_id);
        $this->post('/pos/phones/returns/new/customer', ['imeis' => $this->imei(1), 'place' => 'in_stock', 'money' => 'account', 'category' => 'unwanted', 'reason' => 'Not needed now', 'request_key' => (string) Str::uuid(), 'expect' => 15000])->assertSessionHasNoErrors();
        $return = (int) DB::table('ra_phone_returns')->max('id');
        $this->off();
        $this->assertFalse(OldTradePages::on($this->owner));
        $this->assertSame('Supplier', OldTradePages::say($this->owner, 'Supplier', 'add'));

        $pages = [
            '/pos/phones/add' => [['Stock in', 'Delivery', 'Date', 'Supplier', 'New supplier', 'Note', 'Their invoice number', 'Phones expected', 'Other accessories, only noted', 'Currency', 'Pounds', 'Put them in', 'Stock', 'QC', 'Unprocessed', 'Scan or type', 'Check these', 'From Excel', 'Download the example', 'Check the file'],
                ['Add New Parcel', 'Import Parcel', 'Create a new account', 'IMEI Quantity', 'Other Quantity', 'Send To', 'QualityControl', '£ GBP', 'XR', 'Show Imports!', 'Download Sample']],
            "/pos/phones/deliveries/$batch" => [["Delivery $batch", 'Phones', 'State', 'Average purchase', 'Average extra costs', 'Average total cost', 'Each model', 'Model', 'Quantity', 'Average purchase', 'Total cost', 'Change supplier, date or details', 'Supplier', 'Date', 'Save', 'Share a cost', 'Labels', 'IMEI', 'Phone', 'Colour', 'Extra info', 'Purchase', 'Extra costs', 'Sale price', 'Place'],
                ['Qty', 'Rate', 'Avg Cost', 'Grand total', 'Total Extra Costs', 'New Account', 'New Date', 'Confirm Change', 'Item Detail', 'Current Location']],
            '/pos/phones/returns/new/customer' => [['Customer return', 'Date', 'Customer', 'New account', 'Put them in', 'Stock, checked and fine to sell', 'QC, to be checked first', 'What happened, if you want to say', 'Reason', 'Money', 'Keep it on their account', 'Cash', 'Card', 'Bank transfer', 'Split between them', 'Sale number', 'Currency', 'Pounds', 'IMEI, or paste many', 'Check these'],
                ['Create New Sales Return', 'Or Create New', 'Send To', 'QualityControl', 'IMEI/Barcode', 'Confirm Amount', '£ GBP', 'Cash Amount', 'Credit']],
            '/pos/phones/returns/new/supplier' => [['Return to supplier', 'Date', 'Supplier', 'New account', 'Their reference', 'Why', 'Credit for each phone', 'Money', 'Take it off what you owe', 'They paid you in cash', 'Bank account', 'IMEI, or paste many', 'Accessories', 'Check these'],
                ['Create New Bulk Purchase Return', 'Purchase Price', 'Add items', 'IMEI/Barcode', 'Create!', 'Bank Account']],
            "/pos/phones/returns/$return" => [["Customer return $return", 'Why:', 'IMEI', 'Item', 'Sale', 'Sale type', 'Went to', 'Price'], ['Sale Return Details', 'Item Detail', 'Rate', 'Location', 'Note:']],
            '/pos/phones/orders/new' => [['New order', 'Date', 'Customer', 'New account', 'Note', 'Sale type', 'Currency', 'Pounds', 'Discount', 'Items', 'Add a new model', 'Lines from Excel', 'Example file', 'Find an item', 'Make', 'Model', 'Capacity', 'Grade', 'Colour', '#', 'Item', 'Quantity', 'Price', 'Total', 'Bank details', 'Terms', 'Save order'],
                ['Create New Sale Order', 'Order Type', 'Add item to the order', 'Import Items from Excel', 'Download template', 'Qty', 'Rate', 'Action', 'Terms And Conditions', 'Create Sale Order!', '£ GBP']],
            '/pos/phones/trade-in' => [['Trade-in', 'Seller', 'Name', 'Mobile', 'Email', 'Address', 'Date', 'Note', 'Customer accounts', 'Draft sales', 'Items', 'You buy', 'You sell', 'IMEI or serial', 'Type', 'Make', 'Model', 'Grade', 'Capacity', 'Colour', 'Extra info', 'You give, £', 'You will sell it for, £', 'Goes to', 'Stock', 'QC', 'Unprocessed', 'A technician', 'Condition note', 'Add',
                'Accessory', 'Quantity', 'You give each, £', '#', 'Type', 'IMEI', 'Item', 'Grade', 'Condition', 'Goes to', 'Quantity', 'You give', 'Total', 'IMEI, or ; and a name for accessories', 'Price each', 'Declaration and payment', 'Confirm', 'You buy', 'You sell', 'To settle'],
                ['What changes hands', 'Trade in (we buy)', 'Sell (optional)', 'Required', 'IMEI *', 'Manufacturer', 'Buy price', 'Sell price', 'Location', 'QualityControl', 'Kind', 'Line total', 'Bought total', 'Sold total', 'Seller ID & declaration', 'Bought from seller', 'Sold to seller', 'Nothing to settle', 'Net to settle', 'drafts', 'Scan or type', 'Select a Make']],
        ];
        foreach ($pages as $url => [$ours, $old]) {
            $html = $this->html($this->owner, $url); $text = $this->words($html);
            $this->inOrder($ours, $text);
            $this->none($old, $text);
            $this->assertStringNotContainsString('t-words', $html, $url);
        }
        // The lists: our titles, our headings, our row buttons.
        foreach (['/pos/phones/deliveries?state=open' => 'Deliveries', '/pos/phones/deliveries?state=finished' => 'Deliveries', '/pos/phones/purchase-orders' => 'Orders to suppliers', '/pos/phones/returns?kind=customer' => 'Returns', '/pos/phones/returns?kind=supplier' => 'Returns',
            '/pos/phones/orders' => 'Orders to send', '/pos/phones/orders?state=done' => 'Finished orders', '/pos/phones/trade-ins' => 'Finished trade-ins', '/pos/accounts/sales' => 'Sales list'] as $url => $title) $this->assertStringContainsString("<h1>$title</h1>", $this->html($this->owner, $url), $url);
        $this->assertSame(['Print on A4', 'View or edit', 'Print labels', 'Open again for late phones'], $this->rowButtons($this->html($this->owner, '/pos/phones/deliveries')));
        $this->assertSame(['View', 'Print on A4'], $this->rowButtons($this->html($this->owner, '/pos/phones/returns?kind=customer')));
        $this->assertSame(['Print receipt', 'Invoice on A4', 'Email the PDF', 'View', 'Correct this sale', 'Take it back', 'Excel with IMEIs', 'Email the Excel', 'Send on WhatsApp'], $this->rowButtons($this->html($this->owner, '/pos/accounts/sales')));
        $this->assertSame(['Sale', 'Date', 'Customer', 'Phone', 'Quantity', 'Amount', 'Discount', 'Grand total', 'Left to pay', 'Note', 'Type', 'User', 'Payment', 'Actions'], $this->headings($this->html($this->owner, '/pos/accounts/sales'), 'Sale'));
    }

    // ------------------------------------------------------------------ (b) switch on, page by page

    public function test_add_new_parcel_and_import_parcel_have_the_old_words_in_the_old_order(): void
    {
        $text = $this->page($this->owner, '/pos/phones/add');
        // "Add New Parcel": Date, Account, Create a new account, Note, IMEI Quantity, Other Quantity, Currency, XR. Ours stay, after the old ones of their row.
        $this->inOrder(['Add New Parcel', 'Date', 'Account', 'Create a new account', 'Note', 'Their invoice number', 'IMEI Quantity', 'Other Quantity', 'Currency', '£ GBP', '$ USD', '€ EUR', '₹ INR', 'Rs PKR', 'AED AED', 'XR', 'Enter rate',
            'Send To', 'QualityControl', 'Stock', 'UnProcessed', 'Scan or type', 'Check these', 'Import Parcel', 'Download Sample', 'Excel or CSV file', 'Show Imports!'], $text);
        $this->none(['Stock in', 'New supplier', 'Phones expected', 'Other accessories, only noted', 'Put them in', 'Pounds', 'From Excel', 'Check the file', 'Download the example'], $text);
        // The menu line "Import Parcel" can open the same page with the file first.
        $file = $this->page($this->owner, '/pos/phones/add?import=1');
        $this->inOrder(['Import Parcel', 'Account', 'Send To', 'Import Parcel', 'Show Imports!', 'Scan or type', 'Check these'], $file);
        $this->assertStringContainsString('<h1>Import Parcel</h1>', $this->html($this->owner, '/pos/phones/add?import=1'));
        // Stock is still what is chosen when the page opens, wherever it stands in the list.
        $this->assertSame('in_stock', $this->posts($this->html($this->owner, '/pos/phones/add'))[1]['place'][0]);
    }

    public function test_a_parcel_opened_from_the_list_has_the_old_words_in_the_old_order(): void
    {
        $batch = $this->stock($this->owner, $this->branch, 1, 3);
        $html = $this->html($this->owner, "/pos/phones/deliveries/$batch"); $text = $this->words($html);
        // The parcel, the box that changes it, its items, the sums under them, the labels, every phone.
        $this->inOrder(["Delivery $batch", 'Qty', '3', 'State', 'Change supplier, date or details', 'New Account', 'New supplier', 'New Date', 'Confirm Change', 'Each model', 'Item', 'Qty', 'Rate', 'Amount', 'Extra Costs', 'Avg Cost', 'Average extra costs', 'Total cost',
            'Grand total', '£300.00', 'Total Extra Costs', '£0.00', 'Avg Cost / Device', '£100.00', 'Average purchase', 'Share a cost', 'Labels', 'IMEI', 'Item Detail', 'Current Location', 'Colour', 'Extra info', 'Purchase', 'Extra costs', 'Sale price', '3 phones'], $text);
        $this->assertSame(['Item', 'Qty', 'Rate', 'Amount', 'Extra Costs', 'Avg Cost', 'Average extra costs', 'Total cost'], $this->headings($html, 'Avg Cost'));
        $this->assertSame(['IMEI', 'Item Detail', 'Current Location', 'Colour', 'Extra info', 'Purchase', 'Extra costs', 'Sale price'], $this->headings($html, 'IMEI'));
        $this->assertStringContainsString('Apple iPhone 13 128GB 3 £100.00 £300.00 £0.00 £100.00 £0.00 £300.00', $text);
        // Every phone of the row still stands under its own heading: the place is the third cell now, and the foot row is as wide.
        $this->assertMatchesRegularExpression('/'.$this->imei(1).'<\/a><\/td><td>[^<]*<\/td><td>Stock<\/td><td>Black<\/td>/', $html);
        $this->assertStringContainsString('<td colspan="5">3 phones</td>', $html);
    }

    public function test_the_bulk_return_from_customers_has_the_old_words_in_the_old_order(): void
    {
        $this->stock($this->owner, $this->branch, 1, 3);
        $this->sell($this->owner, $this->branch, [1, 2]);
        $html = $this->html($this->owner, '/pos/phones/returns/new/customer'); $text = $this->words($html);
        $this->inOrder(['Create New Sales Return', 'Date', 'Account', 'Or Create New', 'Send To', 'QualityControl', 'Stock', 'UnProcessed', 'Note', 'Currency', '£ GBP', 'XR', 'Reason', 'Money', 'Cash', 'Card', 'Credit', 'Bank', 'Split',
            'Keep back from the money', 'Cash Amount', 'Card Amount', 'Bank Amount', 'Sale number', 'IMEI/Barcode', 'Confirm Amount'], $text);
        $this->none(['Customer return', 'Put them in', 'What happened', 'Keep it on their account', 'Bank transfer', 'Split between them', 'IMEI, or paste many', 'Check these', 'Pounds'], $text);
        $this->assertStringContainsString('placeholder="Select Account"', $html);
        // What is chosen when the page opens is what it was: the money stays on their account, the phones go to stock.
        [, $lists] = $this->posts($html);
        $this->assertSame('account', $lists['money'][0]);
        $this->assertSame('in_stock', $lists['place'][0]);
        // After "Confirm Amount": the list, and the button that makes the return.
        $check = $this->words($this->actingAs($this->owner)->post('/pos/phones/returns/new/customer/check', ['imeis' => $this->imei(1), 'place' => 'in_stock', 'money' => 'account', 'category' => 'unwanted', 'reason' => 'Not needed now'])->assertOk()->getContent());
        $this->inOrder(['1 ready', 'IMEI', 'Item Details', 'Sale', 'Sold', 'Customer', 'Price paid', 'Give back', $this->imei(1), 'Create Sales Return'], $check);
        $this->none(['Return 1 phone'], $check);
    }

    public function test_the_bulk_return_to_a_supplier_has_the_old_words_in_the_old_order(): void
    {
        $this->stock($this->owner, $this->branch, 1, 2);
        $html = $this->html($this->owner, '/pos/phones/returns/new/supplier'); $text = $this->words($html);
        // The account comes first, as there; our date and reference stay, after it. The price of each phone stands under the scan box.
        $this->inOrder(['Create New Bulk Purchase Return', 'Account', 'New account', 'Date', 'Note', 'Their reference', 'Money', 'Cash', 'Card', 'Credit', 'Bank', 'Bank Account', 'They take off', 'They add', 'Add items', 'IMEI/Barcode', 'Purchase Price', 'Accessories', 'Create!'], $text);
        $this->none(['Return to supplier', 'Supplier', 'Why', 'Credit for each phone', 'Take it off what you owe', 'They paid you', 'IMEI, or paste many', 'Check these'], $text);
        [$names, $lists] = $this->posts($html);
        $this->assertSame('account', $lists['way'][0]);
        $this->assertContains('each', $names);
        $this->assertSame(1, substr_count($html, 'name="each"'));
        $supplier = (int) DB::table('ra_po_suppliers')->where('ra_shop_id', $this->shop)->value('id');
        $check = $this->words($this->actingAs($this->owner)->post('/pos/phones/returns/new/supplier/check', ['imeis' => $this->imei(1), 'supplier_id' => $supplier, 'returned_on' => now('Europe/London')->toDateString()])->assertOk()->getContent());
        $this->inOrder(['1 ready', 'IMEI', 'Item Details', 'Location', 'Usual credit', $this->imei(1), 'Create Purchase Return'], $check);
    }

    public function test_one_return_from_a_customer_has_the_old_words_and_a_return_to_a_supplier_keeps_ours(): void
    {
        $this->stock($this->owner, $this->branch, 1, 3);
        $this->sell($this->owner, $this->branch, [1]);
        $this->post('/pos/phones/returns/new/customer', ['imeis' => $this->imei(1), 'place' => 'qc', 'money' => 'cash', 'category' => 'faulty', 'reason' => 'Screen fault', 'request_key' => (string) Str::uuid(), 'expect' => 15000])->assertSessionHasNoErrors();
        $id = (int) DB::table('ra_phone_returns')->max('id');
        $html = $this->html($this->owner, "/pos/phones/returns/$id"); $text = $this->words($html);
        $this->inOrder(['Sale Return Details', "Id $id", 'Note:', 'Screen fault', 'IMEI', 'Item Detail', 'Rate', 'Sale', 'Sale type', 'Location', $this->imei(1), '£150.00'], $text);
        $this->assertSame(['IMEI', 'Item Detail', 'Rate', 'Sale', 'Sale type', 'Location'], $this->headings($html, 'IMEI'));
        $this->assertStringContainsString('<h1>Sale Return Details</h1>', $html);
        // The printed slip reads its own words from the page, and they are ours.
        $this->assertStringContainsString('data-label="Went to"', $html);

        $supplier = (int) DB::table('ra_po_suppliers')->where('ra_shop_id', $this->shop)->value('id');
        $this->post('/pos/phones/returns/new/supplier', ['imeis' => $this->imei(2), 'supplier_id' => $supplier, 'returned_on' => now('Europe/London')->toDateString(), 'request_key' => (string) Str::uuid(), 'expect' => 10000])->assertSessionHasNoErrors();
        $to = (int) DB::table('ra_phone_returns')->max('id');
        $this->assertNotSame($id, $to);
        $html = $this->html($this->owner, "/pos/phones/returns/$to");
        $this->assertStringContainsString("<h1>Supplier return $to</h1>", $html);
        $this->assertSame(['IMEI', 'Item', 'Credit'], $this->headings($html, 'IMEI'));
    }

    public function test_a_new_sale_order_has_the_old_words_in_the_old_order(): void
    {
        $html = $this->html($this->owner, '/pos/phones/orders/new'); $text = $this->words($html);
        $this->inOrder(['Create New Sale Order', 'Date', 'Account', 'Create a new account', 'Note', 'Order Type', 'Currency', '£ GBP', 'XR', 'Enter rate', 'Discount', 'Add item to the order', 'Add a new model', 'Import Items from Excel', 'Download template', 'Find an item',
            'Make', 'Model', 'Grade', 'Capacity', 'Colour', 'Item', 'Qty', 'Rate', 'Total', '#', 'Action', 'Bank Details', 'Terms And Conditions', 'Create Sale Order!'], $text);
        $this->none(['New order', 'Customer', 'New account', 'Sale type', 'Lines from Excel', 'Example file', 'Quantity', 'Price', 'Save order', 'Pounds'], $text);
        $this->assertSame(['Category', 'Make', 'Model', 'Grade', 'Item', 'Qty', 'Rate', 'Total', '#', 'Action'], $this->headings($html, 'Rate'));
        // The script puts each line in the same order as the headings.
        preg_match('/<script type="application\/json" id="o-set">(.*?)<\/script>/s', $html, $m);
        $this->assertSame(OldTradePages::ORDER_LINE, json_decode($m[1], true)['order']);
        $this->assertStringContainsString("(set.order || ['number', 'item', 'tax', 'quantity', 'price', 'total', 'off'])", file_get_contents(public_path('js/ra-phone-order.js')));

        // An order that is there already keeps its number over it and its own button.
        $c = $this->account($this->owner, 'Harbour Mobiles');
        $this->stock($this->owner, $this->branch, 1, 1);
        $product = (int) DB::table('ra_serial_units')->where('serial', $this->imei(1))->value('ra_product_id');
        $this->actingAs($this->owner)->post('/pos/phones/orders/new', ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer_id' => $c->ra_customer_id, 'ordered_on' => now()->toDateString(), 'lines' => [['i' => $product, 'q' => 2, 'p' => '100']]])->assertSessionHasNoErrors();
        $id = (int) DB::table('ra_phone_orders')->max('id');
        $this->inOrder(["Order $id", 'Account', 'Order Type', 'Add item to the order', 'Save order'], $this->page($this->owner, "/pos/phones/orders/$id"));
    }

    public function test_the_trade_in_page_has_the_old_words_in_the_old_order(): void
    {
        $html = $this->html($this->owner, '/pos/phones/trade-in'); $text = $this->words($html);
        $this->inOrder(['Trade-in', 'Seller', 'Required', 'Name *', 'Mobile', 'Email', 'Address', 'Date', 'Note', 'drafts', 'What changes hands', 'Trade in (we buy)', 'Required', 'Sell (optional)', 'Optional',
            'IMEI Items (Phone, Tablet, Watch..)', 'One row per phone, identified by its IMEI.', 'IMEI *', 'Type', 'Manufacturer *', 'Model *', 'Grade', 'Capacity', 'Colour', 'Extra info', 'Buy price', 'Sell price', 'Location', 'QualityControl', 'Stock', 'Technician', 'UnProcessed', 'Technician *', 'Condition note', 'Add',
            'Non-IMEI (Accessories)', 'Accessory', 'Qty *', 'Buy price', 'Sell price', '#', 'Kind', 'IMEI', 'Item', 'Grade', 'Condition', 'Location', 'Qty', 'Buy price', 'Line total', 'Action', 'Bought total',
            'Optional — only if the seller is buying from you in the same visit.', 'IMEI/Barcode', 'to search non-imei items type ; (semicolon)', '#', 'IMEI', 'Item Details', 'Qty', 'Rate', 'Total', 'Action', 'Sold total',
            'Seller ID & declaration', "I checked the seller's ID. They told me the devices are theirs to sell.", 'Bought from seller', 'Sold to seller', 'Nothing to settle', 'Confirm'], $text);
        $this->none(['You buy', 'You sell', 'IMEI or serial', 'You give', 'You will sell it for', 'Goes to', 'A technician', 'Declaration and payment', 'To settle', 'Draft sales', 'Price each'], $text);
        foreach (['Scan or type', 'Select a Make', 'Select a Model', 'Select grade', 'optional'] as $grey) $this->assertStringContainsString('placeholder="'.$grey.'"', $html);
        $this->assertStringContainsString('title="All saved drafts"', $html);
        $this->assertSame(['#', 'Kind', 'IMEI', 'Item', 'Grade', 'Condition', 'Location', 'Qty', 'Buy price', 'Line total', 'Action'], $this->headings($html, 'Kind'));
        $this->assertSame(['#', 'IMEI', 'Item Details', 'Qty', 'Rate', 'Total', 'Action'], $this->headings($html, 'Item Details'));
        // The main button comes after the three sums, at the right, as there.
        $this->assertMatchesRegularExpression('/id="b-in".*id="b-out".*id="b-net".*id="t-go"/s', $html);
        // The script gets the old words from the page, and has none of them itself.
        preg_match('/<script id="t-words" type="application\/json">(.*?)<\/script>/s', $html, $m);
        $this->assertSame(['places' => ['qc' => 'QualityControl', 'in_stock' => 'Stock', 'unprocessed' => 'UnProcessed'], 'net' => 'Net to settle', 'nothing' => 'Nothing to settle', 'none' => 'Add at least one trade-in item (step 2)'], json_decode($m[1], true));
        $js = file_get_contents(public_path('js/ra-phone-trade-in.js'));
        foreach (['QualityControl', 'Net to settle', 'Nothing to settle', 'Add at least one trade-in item'] as $w) $this->assertStringNotContainsString($w, $js);
        // Stock is still what is chosen when the page opens.
        $this->assertSame('in_stock', $this->posts($html)[1]['n-place'][0]);
    }

    public function test_the_lists_have_the_old_headings_and_the_old_words_on_the_buttons_of_a_row(): void
    {
        $open = $this->stock($this->owner, $this->branch, 1, 4);
        DB::table('ra_phone_batches')->where('id', $open)->update(['finished' => 0, 'expected_count' => 9]);
        $done = $this->stock($this->owner, $this->branch, 11, 1);
        DB::table('ra_phone_batches')->where('id', $done)->update(['finished' => 1]);
        $c = $this->account($this->owner, 'Harbour Mobiles');
        $sale = $this->sell($this->owner, $this->branch, [1, 2], (int) $c->ra_customer_id);
        $this->post('/pos/phones/returns/new/customer', ['imeis' => $this->imei(1), 'place' => 'in_stock', 'money' => 'account', 'category' => 'unwanted', 'reason' => 'Not needed now', 'request_key' => (string) Str::uuid(), 'expect' => 15000])->assertSessionHasNoErrors();

        // "Parcels View (In-Process)": Add Items, A4, View/Edit, Mark as processed. Our label button stays, after them.
        $html = $this->html($this->owner, '/pos/phones/deliveries?state=open');
        $this->assertSame(['Id', 'Created At', 'Company', 'Contact', 'Location', 'Expected Qty', 'Entered Qty', 'Note', 'User.name'], array_slice($this->headings($html, 'Expected Qty'), 0, 9));
        $this->assertSame(['Add Items', 'A4', 'View/Edit', 'Mark as processed', 'Print labels'], $this->rowButtons($html));
        $this->assertStringContainsString('href="'.route('ra.phones.add', ['delivery' => $open]).'" aria-label="Add Items"', $html);
        // "Parcels View (Processed)": A4, View/Edit, Mark as unprocessed.
        $this->assertSame(['A4', 'View/Edit', 'Mark as unprocessed', 'Print labels'], $this->rowButtons($this->html($this->owner, '/pos/phones/deliveries?state=finished')));

        // "Sales": the buttons of a row in the old words. A finished sale has no Edit and no Delete here: our two safe ways stand in their place.
        $html = $this->html($this->owner, '/pos/accounts/sales');
        $this->inOrder(['id', 'Created At', 'Company', 'Contact', 'Qty', 'Amount Total', 'Discount', 'Grand Total', 'Note', 'Type', 'User.name', 'Payment Type', 'Actions'], implode(' | ', $heads = $this->headings($html, 'Payment Type')));
        $this->assertContains('Left to pay', $heads, 'our own column stays');
        $this->assertSame(['Receipt Printer', 'A4', 'Email PDF', 'View', 'Correct this sale', 'Take it back', 'Download Excel', 'Email Excel', 'Send on WhatsApp'], $this->rowButtons($html));
        $this->assertMatchesRegularExpression('/aria-label="Email PDF" title="Email PDF"\s+data-s="'.$sale.'"/', $html);
        $this->assertStringNotContainsString('aria-label="Edit"', $html);
        $this->assertStringNotContainsString('aria-label="Delete"', $html);

        // "Sale Returns": A4, View. A list of both kinds of return, and returns to suppliers, keep our buttons.
        $html = $this->html($this->owner, '/pos/phones/returns?kind=customer');
        $this->inOrder(['id', 'Created At', 'Account', 'Qty', 'Grand Total', 'Returned To', 'User.name'], implode(' | ', $this->headings($html, 'Returned To')));
        $this->assertSame(['A4', 'View'], $this->rowButtons($html));
        $this->assertSame(['View', 'Print on A4'], $this->rowButtons($this->html($this->owner, '/pos/phones/returns')));

        $this->assertSame(['SO #', 'Created At', 'Company', 'Contact', 'Qty', 'Total', 'Discount', 'Grand Total', 'Balance', 'Type', 'Note', 'User'], array_slice($this->headings($this->html($this->owner, '/pos/phones/orders'), 'SO #'), 0, 12));
        $this->assertSame(['PO #', 'Created At', 'Company', 'Contact', 'Qty', 'Total', 'Discount', 'Grand Total', 'Type', 'Note'], array_slice($this->headings($this->html($this->owner, '/pos/phones/purchase-orders'), 'PO #'), 0, 10));

        // The title over a list is OldWords' to give: each page asks it by this name, and shows ours until the old one is there.
        $titles = OldWords::all()['titles'];
        foreach (['/pos/phones/deliveries?state=open' => ['deliveries-open', 'Deliveries'], '/pos/phones/deliveries?state=finished' => ['deliveries-finished', 'Deliveries'], '/pos/phones/deliveries' => ['deliveries', 'Deliveries'], '/pos/phones/purchase-orders' => ['purchase-orders', 'Orders to suppliers'],
            '/pos/phones/returns?kind=customer' => ['phone-returns-customer', 'Returns'], '/pos/phones/returns?kind=supplier' => ['phone-returns-supplier', 'Returns'], '/pos/phones/returns' => ['phone-returns', 'Returns'], '/pos/phones/orders' => ['orders-open', 'Orders to send'],
            '/pos/phones/orders?state=done' => ['orders-done', 'Finished orders'], '/pos/phones/trade-ins' => ['trade-ins', 'Finished trade-ins'], '/pos/accounts/sales' => ['sales', 'Sales list']] as $url => [$key, $ours]) {
            $this->assertStringContainsString('<h1>'.e($titles[$key] ?? $ours).'</h1>', $this->html($this->owner, $url), $url);
        }
    }

    // ------------------------------------------------------------------ (c) what is posted and saved

    public function test_every_form_posts_the_same_names_and_values_with_the_switch_on_as_with_it_off(): void
    {
        $batch = $this->stock($this->owner, $this->branch, 1, 2);
        DB::table('ra_phone_batches')->where('id', $batch)->update(['finished' => 0]);
        foreach (['/pos/phones/add', '/pos/phones/add?delivery='.$batch, "/pos/phones/deliveries/$batch", '/pos/phones/returns/new/customer', '/pos/phones/returns/new/supplier', '/pos/phones/orders/new', '/pos/phones/trade-in'] as $url) {
            $this->on(); $with = $this->posts($this->html($this->owner, $url));
            $this->off(); $without = $this->posts($this->html($this->owner, $url));
            // The matched trade-in picker also offers Computer. The default, request fields and payment options stay unchanged.
            if ($url === '/pos/phones/trade-in') $without[1]['n-type'][1][] = '#';
            $this->assertSame($without, $with, $url);
        }
    }

    public function test_a_save_on_each_kind_of_form_stores_the_same_with_the_switch_on_as_with_it_off(): void
    {
        $bare = fn (string $table, array $not = []) => DB::table($table)->orderBy('id')->get()->map(fn ($r) => array_diff_key((array) $r, array_flip(array_merge(['id', 'created_at', 'updated_at', 'request_key', 'request_hash'], $not))))->all();
        $c = $this->account($this->owner, 'Harbour Mobiles');
        $seen = [];
        foreach (['on', 'off'] as $n => $switch) {
            $this->$switch();
            $from = $n * 10 + 1;
            // A parcel: checked, then saved, as the page does it.
            $d = ['branch_id' => $this->branch->id, 'new_supplier' => 'East Supply', 'received_on' => now('Europe/London')->toDateString(), 'note' => 'Made-up parcel', 'reference' => 'INV-7', 'expected' => 3, 'place' => 'qc'];
            $page = $this->actingAs($this->owner)->post('/pos/phones/add/check', $d + ['how' => 'type', 'imeis' => $this->imei($from)."\n".$this->imei($from + 1)."\n".$this->imei($from + 2), 'same' => ['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128', 'grade' => 'A', 'colour' => 'Black', 'purchase' => '100', 'sale' => '150']])->assertOk()->getContent();
            $this->assertStringContainsString('3 ready', $page);
            preg_match('/name="key" value="([^"]+)"/', $page, $key);
            $this->post('/pos/phones/add', $d + ['key' => $key[1]])->assertSessionHasNoErrors();
            $batch = (int) DB::table('ra_phone_batches')->max('id');
            // The box on the parcel that changes it.
            $this->post("/pos/phones/deliveries/$batch", ['supplier_id' => DB::table('ra_phone_batches')->where('id', $batch)->value('ra_po_supplier_id'), 'received_on' => now('Europe/London')->subDay()->toDateString(), 'reference' => 'INV-8', 'expected' => 3, 'note' => 'Changed'])->assertSessionHasNoErrors();
            // A sale order.
            $product = (int) DB::table('ra_serial_units')->where('serial', $this->imei($from))->value('ra_product_id');
            $this->post('/pos/phones/orders/new', ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer_id' => $c->ra_customer_id, 'ordered_on' => now()->toDateString(), 'sale_type' => 'Wholesale', 'note' => 'Made-up order', 'discount' => '5', 'discount_type' => 'pounds', 'lines' => [['i' => $product, 'q' => 2, 'p' => '100']]])->assertSessionHasNoErrors();
            // A sale, then a phone back from the customer.
            $more = $this->stock($this->owner, $this->branch, $from + 6, 2, 'D-more');
            $this->sell($this->owner, $this->branch, [$from + 6], (int) $c->ra_customer_id);
            $this->post('/pos/phones/returns/new/customer', ['imeis' => $this->imei($from + 6), 'place' => 'qc', 'money' => 'account', 'category' => 'faulty', 'reason' => 'Screen fault', 'request_key' => (string) Str::uuid(), 'expect' => 15000])->assertSessionHasNoErrors();
            // A phone back to the supplier.
            $this->post('/pos/phones/returns/new/supplier', ['imeis' => $this->imei($from + 7), 'supplier_id' => DB::table('ra_phone_batches')->where('id', $more)->value('ra_po_supplier_id'), 'returned_on' => now('Europe/London')->toDateString(), 'way' => 'cash', 'reason' => 'Wrong model', 'request_key' => (string) Str::uuid(), 'expect' => 10000])->assertSessionHasNoErrors();
            // A trade-in.
            $this->post('/pos/phones/trade-in', ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer' => 'Sam Swap '.$switch, 'declared' => '1', 'then' => 'account', 'received_on' => now('Europe/London')->toDateString(), 'reference' => 'Made-up note',
                'rows' => [['type' => 'Phone', 'make' => 'Samsung', 'model' => 'Galaxy S21', 'capacity' => '128', 'grade' => 'B', 'colour' => 'Grey', 'imei' => $this->imei($from + 5), 'purchase' => '60', 'place' => 'unprocessed', 'info' => 'Small mark']]])->assertSessionHasNoErrors();

            // What is kept, without the numbers and the names that are bound to differ between the two rounds.
            $own = ['ra_po_supplier_id', 'ra_customer_id', 'ra_phone_batch_id', 'ra_phone_order_id', 'ra_phone_return_id', 'ra_serial_unit_id', 'ra_sale_id', 'ra_sale_return_id', 'ra_sale_line_id', 'ra_product_id', 'ra_return_id', 'ra_purchase_return_id', 'number', 'invoice_number'];
            $seen[$switch] = [];
            foreach (['ra_phone_batches', 'ra_phone_orders', 'ra_phone_order_lines', 'ra_phone_returns', 'ra_phone_return_units'] as $t) {
                $rows = $bare($t, $own);
                $seen[$switch][$t] = array_slice($rows, $n ? intdiv(count($rows), 2) : 0, $n ? null : count($rows));
            }
            $seen[$switch]['phones'] = DB::table('ra_serial_units as u')->join('ra_unit_details as i', 'i.ra_serial_unit_id', '=', 'u.id')->whereIn('u.serial', array_map(fn ($k) => $this->imei($from + $k), [0, 1, 2, 5, 6, 7]))->orderBy('u.id')->get(['u.status', 'i.purchase_pence', 'i.sale_pence', 'i.extra_info'])->map(fn ($r) => (array) $r)->all();
        }
        foreach ($seen['on'] as $t => $rows) {
            $this->assertNotEmpty($rows, $t);
            $this->assertEquals($seen['off'][$t], $rows, $t);
        }
    }

    // ------------------------------------------------------------------ (d) who gets it

    public function test_another_trader_shop_keeps_our_words_and_a_cashier_still_cannot_open_the_pages(): void
    {
        $this->assertFalse(OldTradePages::on($this->other));
        $batch = $this->stock($this->other, $this->otherBranch, 1, 2);
        $this->inOrder(['Stock in', 'Supplier', 'New supplier', 'Phones expected', 'Put them in', 'From Excel', 'Check the file'], $text = $this->page($this->other, '/pos/phones/add'));
        $this->none(['Add New Parcel', 'IMEI Quantity', 'Send To', 'Import Parcel'], $text);
        $this->inOrder(["Delivery $batch", 'Phones', 'Average total cost', 'Each model', 'Model', 'Quantity', 'Change supplier, date or details'], $text = $this->page($this->other, "/pos/phones/deliveries/$batch"));
        $this->none(['Avg Cost', 'Grand total', 'Item Detail'], $text);
        $this->inOrder(['Customer return', 'Customer', 'Put them in', 'Check these'], $text = $this->page($this->other, '/pos/phones/returns/new/customer'));
        $this->none(['Create New Sales Return', 'Send To', 'Confirm Amount'], $text);
        $this->inOrder(['Return to supplier', 'Supplier', 'Credit for each phone', 'Check these'], $this->page($this->other, '/pos/phones/returns/new/supplier'));
        $this->inOrder(['New order', 'Customer', 'Sale type', 'Items', 'Save order'], $text = $this->page($this->other, '/pos/phones/orders/new'));
        $this->none(['Create New Sale Order', 'Order Type'], $text);
        $this->inOrder(['Trade-in', 'Seller', 'Items', 'You buy', 'You sell', 'Declaration and payment', 'Confirm', 'To settle'], $text = $this->page($this->other, '/pos/phones/trade-in'));
        $this->none(['What changes hands', 'Bought from seller', 'Kind'], $text);
        $this->assertSame(['Print on A4', 'View or edit', 'Print labels', 'Open again for late phones'], $this->rowButtons($this->html($this->other, '/pos/phones/deliveries')));
        // Nothing of the matched shop is in the other shop's pages, and the other way round.
        $mine = $this->stock($this->owner, $this->branch, 21, 1);
        $this->actingAs($this->other)->get("/pos/phones/deliveries/$mine")->assertNotFound();
        $this->actingAs($this->owner)->get("/pos/phones/deliveries/$batch")->assertNotFound();

        // A cashier of the matched shop: the switch is not theirs, and the pages stay shut.
        $cashier = $this->person('cas', 'cashier', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $cashier->id]);
        $this->assertFalse(OldTradePages::on($cashier));
        $this->assertSame('Supplier', OldTradePages::say($cashier, 'Supplier', 'add'));
        foreach (['/pos/phones/add', "/pos/phones/deliveries/$mine", '/pos/phones/deliveries', '/pos/phones/purchase-orders', '/pos/phones/returns/new/customer', '/pos/phones/returns/new/supplier', '/pos/phones/returns', '/pos/phones/orders', '/pos/phones/orders/new', '/pos/phones/trade-in', '/pos/phones/trade-ins', '/pos/accounts/sales'] as $url) {
            $this->assertContains($this->actingAs($cashier)->get($url)->getStatusCode(), [302, 403, 404], $url);
        }
    }

    public function test_every_old_word_is_one_of_the_owners_list_and_no_value_that_is_posted_is_changed(): void
    {
        $all = OldTradePages::all();
        // Choices are kept by the value that is posted: the old word is only what is shown.
        $this->assertSame(['qc' => 'QualityControl', 'in_stock' => 'Stock', 'technician' => 'Technician', 'unprocessed' => 'UnProcessed'], $all['words']['places']);
        $this->assertSame(['qc', 'in_stock', 'unprocessed'], array_keys(OldTradePages::choices($this->owner, 'places', ['in_stock' => 'Stock', 'qc' => 'QC', 'unprocessed' => 'Unprocessed'])));
        $this->assertSame(['cash' => 'Cash', 'card' => 'Card', 'account' => 'Credit', 'bank' => 'Bank', 'other' => 'Ours'], OldTradePages::choices($this->owner, 'pays', ['account' => 'On account', 'cash' => 'Cash', 'other' => 'Ours', 'card' => 'Card', 'bank' => 'Bank transfer']));
        $this->off();
        $this->assertSame(['in_stock' => 'Stock', 'qc' => 'QC'], OldTradePages::choices($this->owner, 'places', ['in_stock' => 'Stock', 'qc' => 'QC']));
        $this->assertSame([['View', '/x', 'eye', []]], OldTradePages::buttons($this->owner, 'returns-row', [['View', '/x', 'eye', []]]));
        $this->on();
        $this->assertSame([['A4', '/a', 'page', []], ['View', '/x', 'eye', []], ['Ours', '/o', 'pen', []]], OldTradePages::buttons($this->owner, 'returns-row', [['View', '/x', 'eye', []], ['Ours', '/o', 'pen', []], ['Print on A4', '/a', 'page', []]]));
    }
}
