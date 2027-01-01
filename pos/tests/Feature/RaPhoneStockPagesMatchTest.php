<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{OldStockPages, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The stock, price, stock alert, place and item pages in the words and the order of a phone trader's old POS (switch RA_PHONE_MATCH_SHOPS).
 * Only words and order: what a form posts and what is saved stay the same. Made-up people, phones and numbers.
 */
class RaPhoneStockPagesMatchTest extends TestCase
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
        // The same phones in both: three iPhone 13 and two Galaxy S23.
        $this->stock($this->owner, $this->branch, 1); $this->stock($this->other, $this->otherBranch, 101);
    }

    private function shop(string $n): array
    {
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "stockmatch-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "stockmatch-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function imei(int $n): string
    {
        $b = '35000000'.str_pad((string) $n, 6, '0', STR_PAD_LEFT); $t = 0;
        foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; }
        return $b.((10 - $t % 10) % 10);
    }

    private function stock(User $by, RaBranch $at, int $from): void
    {
        $phone = fn (int $i, string $make, string $model) => ['type' => 'Phone', 'make' => $make, 'model' => $model, 'capacity' => '128', 'grade' => 'Pristine', 'colour' => 'Black', 'imei' => $this->imei($i), 'purchase' => '100', 'sale' => '150'];
        PhoneStock::save((int) $by->ra_shop_id, (int) $at->id, (int) $by->id, [$phone($from, 'Apple', 'iPhone 13'), $phone($from + 1, 'Apple', 'iPhone 13'), $phone($from + 2, 'Apple', 'iPhone 13'), $phone($from + 3, 'Samsung', 'Galaxy S23'), $phone($from + 4, 'Samsung', 'Galaxy S23')],
            ['new_supplier' => 'North Supply', 'reference' => 'D'.$from, 'received_on' => now('Europe/London')->toDateString(), 'request_key' => (string) Str::uuid()]);
    }

    /** A page as this person gets it. */
    private function page(User $u, string $path): string
    {
        return $this->actingAs($u)->get('/pos/phones'.$path)->assertOk()->getContent();
    }

    /** The words of the page from its heading down, tags, scripts and styles taken out. */
    private function words(string $html): string
    {
        $a = strpos($html, 'class="pagehead"'); $this->assertNotFalse($a);
        return html_entity_decode(trim(preg_replace('/\s+/', ' ', preg_replace('/<[^>]+>/', ' ', preg_replace('/<(script|style|datalist)\b.*?<\/\1>/s', '', substr($html, $a))))), ENT_QUOTES);
    }

    /** These words come in this order, each after the one before. */
    private function inOrder(array $words, string $text): void
    {
        $at = 0;
        foreach ($words as $w) { $p = strpos($text, $w, $at); $this->assertNotFalse($p, "\"$w\" is not there, or not after the word before it"); $at = $p + strlen($w); }
    }

    private function none(array $words, string $text): void
    {
        foreach ($words as $w) $this->assertStringNotContainsString($w, $text, "\"$w\" should not be there");
    }

    /** The headings of the first table on a page, in order. */
    private function heads(string $html): array
    {
        preg_match('/<thead>(.*?)<\/thead>/s', $html, $m);
        preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $m[1] ?? '', $all);
        return array_values(array_filter(array_map(fn ($h) => trim(html_entity_decode(strip_tags($h))), $all[1]), 'strlen'));
    }

    /** A cost on the first phone of this person's shop, and a place and a grade of their own, so every list has a row with its buttons. */
    private function fill(User $u, int $first): void
    {
        $this->actingAs($u)->post('/pos/phones/costs', ['imeis' => $this->imei($first), 'cost' => '12.50', 'what' => 'New screen'])->assertSessionHasNoErrors();
        $this->post('/pos/phones/names', ['of' => 'place', 'name' => 'Upstairs', 'sells' => '1'])->assertSessionHasNoErrors();
        $this->post('/pos/phones/names', ['of' => 'grade', 'name' => 'Pristine'])->assertSessionHasNoErrors();
    }

    public function test_with_the_switch_off_every_page_has_our_words_and_none_of_the_old_ones(): void
    {
        config(['ra_phone_layout.match' => '0']);
        $this->fill($this->owner, 1);
        $see = function (string $path, array $ours, array $old, bool $raw = false) {
            $html = $this->page($this->owner, $path);
            $text = $raw ? html_entity_decode($html, ENT_QUOTES) : $this->words($html);
            $this->inOrder($ours, $text);
            $this->none($old, html_entity_decode($html, ENT_QUOTES));
        };
        $see('/list', ['Stock list', 'Export', 'Print', 'Reset', 'Excel for buyers', 'Group by', 'Make', 'Model', 'Capacity', 'Grade', 'Colour', 'Then', 'Show', 'Phone', 'In stock', 'Set aside', 'Ready', 'Price', 'Apple', 'iPhone 13', '128GB', 'Pristine', 'Black'],
            ['Stock List', 'View IMEI List', 'Grouping', 'AvailableStock', 'Manufacturer', '>Excel<']);
        $see('?place=in_stock', ['Phones in stock', 'Add phones', 'Export', 'Date', 'IMEI', '0 chosen', 'Label size', 'Copies', 'Print labels', 'Add an extra cost or info', 'Sell these'],
            ['ITEMS IN STOCK', 'Print Selected Labels', 'Choose label size', 'View Details', 'Print Barcode', 'Update Sale Price', 'Update Extra Info', 'Actions', 'ph-types', 'Select..', 'type="date"']);
        $see('/items', ['All IMEIs', 'Export', '0 chosen', 'Label size', 'Print labels'], ['All IMEI Items', 'Print Selected Labels', 'Choose label size', 'View Details', 'Actions', 'type="date"']);
        $see('/other-items', ['Other items by supplier', 'Change a count', 'Tick items to print their labels', 'Label size', 'How many', 'Print labels', 'Export'], ['ITEMS IN NON-IMEI STOCK', 'Print Selected Labels', 'Choose label size']);
        $see('/prices', ['Phone prices', 'Export', 'Set price', 'Type', 'Make'], ['Items Set Rate', 'Select..', 'rt-types', 'Set-Rate']);
        $see('/costs', ['Extra costs', 'Extra cost', 'What for', 'Cost for each phone', 'Extra info', 'Extra info on the phone', 'IMEI, up to 200 phones', 'Save', 'What for', 'Cost'],
            ['Type or select description', 'Extra Info Line', 'IMEI/Barcode', 'Needs both a description', 'printed on the barcode label', 'Rows:', 'Total extra cost', 'Open item details', 'Open Extra Costs', 'Delete this extra cost', 'placeholder="0.00"']);
        $see('/costs?list=1', ['Open this phone', 'Take this cost off'], ['Open item details', 'Open Extra Costs', 'Delete this extra cost'], true);
        $see('/levels', ['Stock against orders', 'Available can be sold now.', 'Reorder', 'Show', 'Every model', 'In stock or ordered', 'Low', 'More ordered than here', 'Make', 'Model', 'Size', 'Lowest to keep'],
            ['Show All', 'Show Items Below Stock Minimum Level Only', 'Differnce', 'Set Qty', 'Click on Set-Min-Qty', 'Set-Min-Qty', 'lv-d"']);
        $see('/reorder', ['Reorder', 'Export', 'Item', 'From', 'To', 'Show', 'In stock', 'Sold', 'Order the ticked items', 'Supplier', 'Put the ticked items on a draft order'], ['Show Report', 'Date range', 'Last 7 days', 'Last 2 weeks', 'Last 1 month', 'Add ticked to a purchase order']);
        $see('/names?of=place', ['Places', 'New place', 'Phones there', 'Can be sold', "Can't be sold", 'Add', 'Place', 'Upstairs', 'Rename', 'New name', 'Back', 'Rename'], ['Locations List', 'Create New Location', 'Location Type', 'Create!', 'Update Location', 'Update!']);
        $see('/names?of=place', ['Stop offering it', 'Rename Upstairs'], [], true);
        $see('/names?of=make', ['Makes', 'New make', 'Add', 'Make', 'Apple'], ['Manufacturers', 'View Models', 'Disable']);
        $see('/names?of=model', ['Models', 'Make', 'New model', 'Add', 'iPhone 13'], ['Item Models', 'View IMEI Items', 'Disable', 'Correct a mistyped name']);
        $see('/names?of=grade', ['Grades', 'New grade', 'Add', 'Pristine'], ['Item Gradings', 'View IMEI Items', 'Disable', 'Correct a mistyped grade name']);
        $see('/names?of=grade', ['Stop offering it', 'Rename Pristine'], [], true);
    }

    public function test_the_grouped_stock_page_is_stock_list_with_the_old_grouping(): void
    {
        $html = $this->page($this->owner, '/list');
        $this->assertStringContainsString('<h1>Stock List</h1>', $html);
        // "Excel", "View IMEI List", then ours; "Grouping" with its five boxes in the old order, then ours; what can be sold first of the numbers.
        $this->inOrder(['Stock List', 'Excel', 'View IMEI List', 'Print', 'Reset', 'Excel for buyers', 'Grouping', 'Manufacturer', 'Model', 'Grade', 'Capacity', 'Colour', 'VAT type', 'Supplier', 'Then', 'Price', 'Show', 'Open or close all',
            'Phone', 'AvailableStock', 'In stock', 'Set aside', 'Price', 'Apple', 'iPhone 13', 'Pristine', '128GB', 'Black', 'Samsung'], $this->words($html));
        $this->none(['Group by', 'Ready', '>Export<', '>Make<'], $html);
        $this->assertStringContainsString('href="'.route('ra.phones').'">View IMEI List</a>', $html);
        // The values of a choice are ours, and the first three levels are chosen in the old order: make, model, grade.
        foreach (['make', 'model', 'grade', 'capacity', 'colour'] as $i => $k) $this->assertMatchesRegularExpression('/<select id="t-'.$i.'" name="by\[\]">.*?<option value="'.$k.'" selected>/s', $html);
        // A grouping the person chose is kept, and the Excel file still comes.
        $this->inOrder(['Black', 'Apple', 'Samsung'], $this->words($this->page($this->owner, '/list?by[]=colour&by[]=make')));
        $this->actingAs($this->owner)->get('/pos/phones/list?format=full')->assertOk();
        // In a row the number that can be sold comes first: three of three iPhone 13, one put aside.
        DB::table('ra_serial_units')->where('serial', $this->imei(1))->update(['status' => 'qc']);
        $this->inOrder(['iPhone 13 2 3 1 £150.00'], $this->words($this->page($this->owner, '/list')));
        // The other trader has ours: in stock, set aside, ready.
        DB::table('ra_serial_units')->where('serial', $this->imei(101))->update(['status' => 'qc']);
        $this->inOrder(['iPhone 13 3 1 2 £150.00'], $this->words($this->page($this->other, '/list')));
    }

    public function test_the_list_of_single_phones_has_the_old_buttons_and_row_buttons(): void
    {
        $html = $this->page($this->owner, '?place=in_stock');
        $this->assertStringContainsString('<h1>ITEMS IN STOCK</h1>', $html);
        // The main button and the label size stand above the list bar, then ours; the list has "Actions" last.
        $this->inOrder(['ITEMS IN STOCK', 'Print Selected Labels', 'Choose label size', 'Copies', 'Skip used labels', 'Show the price', 'Show extra info', 'Label file (CSV)', '0 chosen', 'Add an extra cost or info', 'Sell these', 'Export', 'Print', 'Reset', 'Reload', 'Date', 'At Location Days', 'IMEI', 'Category', 'Supplier', 'Actions', $this->imei(5)], $this->words($html));
        $this->none(['>Print labels<', 'Label size<'], $html);
        $this->assertSame('Actions', last($this->heads($html)));
        // The four buttons of a row, in the old order, and the old name on the extra info.
        $row = substr($html, strpos($html, 'data-u="'), 6000);
        $this->inOrder(['title="Update Extra Info"', 'title="View Details"', 'title="Print Barcode"', 'data-print="', 'title="Update Sale Price"', 'data-price="1"', 'title="Extra Costs"'], $row);
        $this->assertStringContainsString(e(route('ra.phones.costs', ['imeis' => $this->imei(5), 'f' => ['serial' => $this->imei(5)]])), $row);
        $this->assertStringContainsString(route('ra.phones.find', ['q' => $this->imei(5)]), $row);
        // Under "Date" a date, under "Category" the old list, as words to choose from.
        $this->assertStringContainsString('<input form="pl-f" type="date" name="f[since]"', $html);
        $this->assertMatchesRegularExpression('/name="f\[type\]"[^>]*list="ph-types" placeholder="Select.."/', $html);
        preg_match('/<datalist id="ph-types">(.*?)<\/datalist>/s', $html, $m);
        $this->inOrder(array_map(fn ($t) => 'value="'.$t.'"', ['Phone', 'Tablet', 'Computer', 'Watch', 'Earbuds', 'Console', 'Gadget', 'Misc']), $m[1]);
        // The date finds the phones that came in that day, and the type box still finds a type.
        $today = now('Europe/London')->toDateString();
        $this->actingAs($this->owner)->get('/pos/phones?place=in_stock&f[since]='.$today)->assertOk()->assertSee($this->imei(1));
        $this->get('/pos/phones?place=in_stock&f[since]=2020-01-01')->assertOk()->assertDontSee($this->imei(1))->assertSee('No phones match.');
        $this->get('/pos/phones?place=in_stock&f[type]=Tablet')->assertOk()->assertDontSee($this->imei(1));
        $this->get('/pos/phones?place=in_stock&f[type]=Phone')->assertOk()->assertSee($this->imei(1));
        // The old POS has a title for Stock only: the other places and the whole list keep ours.
        $this->assertStringContainsString('<h1>Phones in stock</h1>', $this->page($this->owner, ''));
        $this->assertStringContainsString('<h1>Quality control stock</h1>', $this->page($this->owner, '?place=qc'));

        // Items > IMEI Items: the same buttons above the list, and only the eye on a row.
        $html = $this->page($this->owner, '/items');
        $this->inOrder(['All IMEI Items', 'Print Selected Labels', 'Choose label size', 'Copies', 'Label file (CSV)', '0 chosen', 'Export', 'Created At', 'Imei', 'Manufacturer', 'Extra Cost / Info', 'Actions'], $this->words($html));
        $this->assertStringContainsString('title="View Details"', $html);
        $this->none(['Print Barcode', 'Update Sale Price', 'title="Extra Costs"', 'Add an extra cost or info', 'ph-types'], $html);
        $this->assertStringContainsString('<input form="pl-f" type="date" name="f[since]"', $html);
        // The form posts what it posted: the same fields, to the same place.
        foreach (['name="units"', 'name="layout"', 'name="copies"', 'name="skip"', 'name="price" value="1" checked', 'name="info" value="1"', 'name="as" value="csv"', 'action="'.route('ra.phones.labels').'" target="_blank"'] as $f) $this->assertStringContainsString($f, $html);
    }

    public function test_the_other_pages_have_the_old_words_in_the_old_order(): void
    {
        $this->fill($this->owner, 1);

        // Stock > Non-IMEI Stock (list)
        $html = $this->page($this->owner, '/other-items');
        $this->assertStringContainsString('<h1>ITEMS IN NON-IMEI STOCK</h1>', $html);
        $this->inOrder(['ITEMS IN NON-IMEI STOCK', 'Change a count', 'Print Selected Labels', 'Choose label size', 'How many', 'Skip used labels', 'Show the price', 'Tick items to print their labels', 'Export', 'Print', 'Reset', 'Reload', 'SKU', 'Category', 'Manufacturer'], $this->words($html));
        $this->none(['Other items by supplier', '>Print labels<', '>Label size<'], $html);
        foreach (['name="layout"', 'name="copies"', 'name="own"', 'name="skip"', 'name="price" value="1" checked', 'action="'.route('ra.phones.other.labels').'"'] as $f) $this->assertStringContainsString($f, $html);

        // Rate & Costs > IMEI: under "Type" the old list, without "Computer"
        $html = $this->page($this->owner, '/prices');
        $this->assertSame(['Set-Rate', 'Type', 'Manufacturer', 'Model', 'Grade', 'Capacity', 'Total'], array_slice($this->heads($html), 0, 7));
        $this->assertMatchesRegularExpression('/name="f\[type\]"[^>]*list="rt-types" placeholder="Select.."/', $html);
        preg_match('/<datalist id="rt-types">(.*?)<\/datalist>/s', $html, $m);
        $this->inOrder(array_map(fn ($t) => 'value="'.$t.'"', ['Phone', 'Tablet', 'Watch', 'Earbuds', 'Console', 'Gadget', 'Misc']), $m[1]);
        $this->assertStringNotContainsString('Computer', $m[1]);
        $this->actingAs($this->owner)->get('/pos/phones/prices?f[type]=Phone')->assertOk()->assertSee('iPhone 13');
        $this->get('/pos/phones/prices?f[type]=Tablet')->assertOk()->assertDontSee('iPhone 13');

        // Rate & Costs > Add Bulk Extra Cost/Info
        $html = $this->page($this->owner, '/costs');
        $this->inOrder(['Extra cost', "added to the device's cost (repairs, parts)", 'Description', 'Amount', 'Needs both a description and an amount. Leave both empty to add no cost.', 'Extra info', 'printed on the barcode label', 'Extra Info Line',
            "Replaces the device's current extra info.", 'Leave empty to keep it as is.', 'IMEI/Barcode', 'Save', 'Added', 'IMEI', 'Item', 'Grade', 'Location', 'Description', 'Amount', 'Added By', 'Actions'], $this->words($html));
        $this->none(['What for', 'Cost for each phone', 'Extra info on the phone', 'IMEI, up to', 'placeholder="Screen"', 'placeholder="£"', 'Leave empty to keep it"'], html_entity_decode($html, ENT_QUOTES));
        $this->inOrder(['name="what" maxlength="120" placeholder="Type or select description"', 'name="cost" inputmode="decimal" placeholder="0.00"', 'name="info" maxlength="300" placeholder="Type or select extra info"', 'name="imeis"',
            '"rows":"Rows:"', '"total":"Total extra cost:"', '"devices":"Devices getting extra info:"', '"max":200'], $html);

        // Rate & Costs > Items with Extra Costs: the buttons of a row
        $html = html_entity_decode($this->page($this->owner, '/costs?list=1'), ENT_QUOTES);
        $this->inOrder(['title="Open item details"', 'title="Open Extra Costs"', 'title="Delete this extra cost"'], $html);
        $this->assertStringContainsString(route('ra.phones.costs', ['imeis' => $this->imei(1), 'f' => ['serial' => $this->imei(1)]]), $html);
        $this->none(['Open this phone', 'Take this cost off"'], $html);
        $this->assertStringContainsString('Take this cost off the phone?', $html); // our question before a cost is taken off stays
        // "Extra Costs" opens the page for adding one, with this phone in the box and only its costs under it.
        $this->actingAs($this->owner)->get(route('ra.phones.costs', ['imeis' => $this->imei(1), 'f' => ['serial' => $this->imei(1)]]))->assertOk()->assertSee('New screen')->assertSee($this->imei(1));

        // Stock Alert > IMEI
        $kind = fn (string $h) => preg_match('/class="lv" data-kind="([0-9a-f]{20})"[^>]*aria-label="Lowest to keep of Samsung Galaxy S23 128GB"/', $h, $m) ? $m[1] : $this->fail('no box for the Galaxy');
        $this->actingAs($this->owner)->postJson('/pos/phones/levels', ['kind' => $kind($this->page($this->owner, '/levels')), 'low' => 5])->assertOk();
        $html = $this->page($this->owner, '/levels?show=low');
        $this->inOrder(['IMEI Set Minimum Stock Quantity Stock', 'Click on Set-Min-Qty field to set the quantity for a specific item', 'Available can be sold now.', 'Reorder', 'Show', 'Show All', 'Show Items Below Stock Minimum Level Only', 'In stock or ordered', 'More ordered than here',
            'Current Stock', 'Set-Min-Qty', 'Differnce Stock-MinQty', 'Sold last 30 days', 'Return last 30 days', 'Manufacturer', 'Model', 'Capacity', 'Samsung'], $this->words($html));
        $this->inOrder(['<option value="">Show All</option>', '<option value="low" selected>Show Items Below Stock Minimum Level Only</option>', '<option value="here">In stock or ordered</option>', '<option value="short">More ordered than here</option>'], preg_replace('/\s+>/', '>', $html));
        $this->none(['Every model', '>Low</option>'], $html);
        // Two in stock, five to keep: three short, and the box of a model without a number says "Set Qty".
        $this->assertStringContainsString('<td class="ph-num lv-d">-3</td>', $html);
        $all = $this->page($this->owner, '/levels');
        $this->assertStringContainsString('<td class="ph-num lv-d"></td>', $all);
        $this->assertStringContainsString('placeholder="Set Qty"', $all);
        $this->assertSame(['Current Stock', 'Set-Min-Qty', 'Differnce Stock-MinQty', 'Sold last 30 days', 'Return last 30 days', 'Type', 'Manufacturer', 'Model', 'Capacity', 'Grade', 'Colour'], array_slice($this->heads($all), 0, 11));

        // Stock Alert > Sold vs Stock
        $html = $this->page($this->owner, '/reorder');
        $this->inOrder(['Reorder', 'Export', 'Print', 'Reset', 'Date range', 'From', 'To', 'Last 7 days', 'Last 2 weeks', 'Last 1 month', 'Item', 'Show Report', 'In stock', 'Sold', 'Order the ticked items', 'Supplier', 'Add ticked to a purchase order', 'Order from an Excel file'], $this->words($html));
        $this->none(['>Show<', 'Put the ticked items on a draft order'], $html);
        $day = now('Europe/London')->startOfDay();
        foreach ([[$day->copy()->subDays(6), 'Last 7 days'], [$day->copy()->subDays(13), 'Last 2 weeks'], [$day->copy()->subMonth()->addDay(), 'Last 1 month']] as [$from, $w])
            $this->assertStringContainsString('href="'.e(route('ra.phones.reorder', ['from' => $from->format('Y-m-d'), 'to' => $day->format('Y-m-d')])).'">'.$w.'</a>', $html);
        $this->actingAs($this->owner)->get(route('ra.phones.reorder', ['from' => $day->copy()->subDays(6)->format('Y-m-d'), 'to' => $day->format('Y-m-d')]))->assertOk()->assertSee('value="'.$day->copy()->subDays(6)->format('Y-m-d').'"', false);

        // Locations > View, with Create and "Update Location"
        $html = $this->page($this->owner, '/names?of=place');
        $this->assertStringContainsString('<h1>Locations List</h1>', $html);
        $this->inOrder(['Locations List', 'Create New Location', 'Name', 'Location Type', 'Stock', "Can't be sold", 'Create!', 'Export', 'Name', 'Upstairs', 'Update Location', 'Name', 'Back', 'Update!'], $this->words($html));
        $this->inOrder(['<option value="1">Stock</option>', '<option value="0"', "Can't be sold</option>"], html_entity_decode($html, ENT_QUOTES));
        $this->none(['>Places<', 'New place', 'Phones there<', '>Can be sold<', '>Add<', '>Rename<', 'New name'], $html);
        $this->inOrder(['title="Rename Upstairs"', 'title="Stop offering it"'], $html); // the pencil first, as there; no old word for ours

        // Items > Manufacturers, Item Models, Item Gradings
        $html = html_entity_decode($this->page($this->owner, '/names?of=make'), ENT_QUOTES);
        $this->assertStringContainsString('<h1>Manufacturers</h1>', $html);
        $this->inOrder(['Manufacturers', 'New make', 'Add', 'Manufacturer', 'Active', 'Actions', 'Apple'], $this->words($html));
        $this->inOrder(['title="View Models"', 'title="Rename Apple"', 'title="Disable"'], $html);
        $this->assertStringContainsString(route('ra.phones.names', ['of' => 'model', 'f' => ['make' => 'Apple']]), $html);
        $this->actingAs($this->owner)->get(route('ra.phones.names', ['of' => 'model', 'f' => ['make' => 'Apple']]))->assertOk()->assertSee('iPhone 13')->assertDontSee('Galaxy S23');
        $html = html_entity_decode($this->page($this->owner, '/names?of=model'), ENT_QUOTES);
        $this->assertStringContainsString('<h1>Item Models</h1>', $html);
        $this->inOrder(['title="View IMEI Items"', 'title="Disable"', 'title="Correct a mistyped name"'], $html);
        $this->assertStringContainsString(route('ra.phones.items', ['f' => ['model' => 'Galaxy S23']]), $html);
        $html = html_entity_decode($this->page($this->owner, '/names?of=grade'), ENT_QUOTES);
        $this->assertStringContainsString('<h1>Item Gradings</h1>', $html);
        $this->inOrder(['title="View IMEI Items"', 'title="Disable"', 'title="Correct a mistyped grade name"'], $html);
        // What a button posts is as before: the name, and "off".
        $this->inOrder(['name="of" value="grade"', 'name="name" value="Pristine"', 'name="do" value="off"', 'title="Disable"'], $html);
        $this->actingAs($this->owner)->post('/pos/phones/names', ['of' => 'grade', 'name' => 'Pristine', 'make' => '', 'do' => 'off'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('title="Offer it again"', $this->page($this->owner, '/names?of=grade'));

        // Pages the old POS has no words for keep ours.
        $this->inOrder(['IMEI history', 'IMEI or serial number', 'Search'], $this->words($this->page($this->owner, '/find')));
    }

    /** What these tables hold for a shop, without the numbers that differ from shop to shop. */
    private function held(int $shop): array
    {
        $phones = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->orderBy('id')->pluck('id')->flip()->all();
        $bare = fn ($rows, array $drop = []) => array_map(fn ($x) => array_diff_key((array) $x, array_flip(['id', 'ra_shop_id', 'created_by', 'updated_by', 'created_at', 'updated_at', ...$drop])), $rows->all());
        return [
            'costs' => array_map(fn ($c) => ['phone' => $phones[$c['ra_serial_unit_id']]] + array_diff_key($c, ['ra_serial_unit_id' => 1]), $bare(DB::table('ra_unit_costs')->where('ra_shop_id', $shop)->orderBy('id')->get())),
            'details' => $bare(DB::table('ra_unit_details')->where('ra_shop_id', $shop)->orderBy('ra_serial_unit_id')->get(['purchase_pence', 'sale_pence', 'tax', 'extra_info'])),
            'names' => $bare(DB::table('ra_phone_names')->where('ra_shop_id', $shop)->orderBy('id')->get()),
            'kinds' => $bare(DB::table('ra_phone_kinds')->where('ra_shop_id', $shop)->orderBy('scope')->orderBy('kind')->get(), ['ra_purchase_order_id']),
            'orders' => DB::table('ra_purchase_order_lines as l')->join('ra_purchase_orders as o', 'o.id', '=', 'l.ra_purchase_order_id')->join('ra_po_suppliers as s', 's.id', '=', 'o.ra_po_supplier_id')->join('ra_products as p', 'p.id', '=', 'l.ra_product_id')->where('o.ra_shop_id', $shop)->orderBy('l.id')
                ->get(['o.status', 's.name as supplier', 'p.name', 'l.quantity', 'l.unit_cost_pence'])->map(fn ($x) => (array) $x)->all(),
        ];
    }

    /** One save on each form of these pages, as the page sends it. Returns what the pages answered. */
    private function saves(User $u, RaBranch $at, int $first): array
    {
        $said = [];
        $this->actingAs($u)->post('/pos/phones/costs', ['imeis' => $this->imei($first)."\n".$this->imei($first + 1), 'cost' => '12.50', 'what' => 'New screen', 'info' => 'Boxed'])->assertSessionHasNoErrors();
        $this->post('/pos/phones/costs', ['imeis' => $this->imei($first + 2), 'cost' => '', 'what' => '', 'info' => 'No charger'])->assertSessionHasNoErrors();
        $this->from('/pos/phones/costs')->post('/pos/phones/costs', ['imeis' => $this->imei($first + 2), 'cost' => '5', 'what' => '', 'info' => ''])->assertSessionHasErrors('what'); // a cost still needs its description
        foreach ([['of' => 'place', 'name' => 'Upstairs', 'sells' => '1'], ['of' => 'place', 'name' => 'Back room', 'sells' => '0'], ['of' => 'place', 'name' => 'Upstairs', 'make' => '', 'do' => 'rename', 'to' => 'Top floor'], ['of' => 'model', 'make' => 'Samsung', 'name' => 'Fold 9'], ['of' => 'grade', 'name' => 'Like new'], ['of' => 'grade', 'name' => 'Like new', 'make' => '', 'do' => 'off']] as $d)
            $this->post('/pos/phones/names', $d)->assertSessionHasNoErrors();
        preg_match('/class="lv" data-kind="([0-9a-f]{20})"[^>]*aria-label="Lowest to keep of Apple iPhone 13 128GB"/', $this->page($u, '/levels'), $m);
        $said[] = $this->postJson('/pos/phones/levels', ['kind' => $m[1], 'low' => '2'])->assertOk()->json();
        preg_match('/class="rt" data-key="([0-9a-f]{20})" data-n="(\d+)"[^>]*>(?:(?!<\/form>).)*iPhone 13/s', $this->page($u, '/prices'), $m);
        $said[] = $this->postJson('/pos/phones/prices', ['key' => $m[1], 'count' => $m[2], 'price' => '165.50'])->assertOk()->json();
        $said[] = $this->postJson('/pos/phones/trade-price', ['key' => $m[1], 'price' => '140'])->assertOk()->json();
        $unit = (int) DB::table('ra_serial_units')->where('serial', $this->imei($first + 4))->value('id');
        foreach (['sale' => '199', 'purchase' => '120', 'info' => 'Dual SIM'] as $what => $v) $said[] = $this->postJson("/pos/phones/unit/$unit", ['what' => $what, 'value' => $v])->assertOk()->json();
        preg_match('/name="pick\[\]" value="(\d+)"[^>]*aria-label="Order Apple iPhone 13/', $this->page($u, '/reorder'), $m);
        $this->post('/pos/phones/reorder', ['branch_id' => $at->id, 'new_supplier' => 'East Supply', 'pick' => [$m[1]], 'qty' => [$m[1] => '4'], 'cost' => [$m[1] => '95.00']])->assertSessionHasNoErrors()->assertRedirect();
        $said[] = $this->post('/pos/phones/labels', ['units' => (string) $unit, 'copies' => '1', 'layout' => array_key_first(\App\Services\RaLabels::layouts((int) $u->ra_shop_id)), 'price' => '1', 'as' => 'csv'])->assertOk()->headers->get('content-type');
        return $said;
    }

    public function test_a_save_on_each_form_stores_the_same_with_the_switch_on_and_off(): void
    {
        // The matched shop and the other trader do the same things with the same phones.
        $on = $this->saves($this->owner, $this->branch, 1);
        $off = $this->saves($this->other, $this->otherBranch, 101);
        $this->assertSame($off, $on);
        $a = $this->held($this->shop); $b = $this->held((int) $this->other->ra_shop_id);
        foreach ($a as $what => $rows) { $this->assertNotEmpty($rows, $what); $this->assertSame($b[$what], $rows, $what); }
        // And it is what was typed: the cost on two phones, the info on three, the place renamed, the level, the prices, the order.
        $this->assertSame([['phone' => 0, 'what' => 'New screen', 'pence' => 1250], ['phone' => 1, 'what' => 'New screen', 'pence' => 1250]], array_map(fn ($c) => array_intersect_key($c, ['phone' => 1, 'what' => 1, 'pence' => 1]), $a['costs']));
        $this->assertSame(['Boxed', 'Boxed', 'No charger', null, 'Dual SIM'], array_column($a['details'], 'extra_info'));
        $this->assertEquals([16550, 16550, 16550, 15000, 19900], array_column($a['details'], 'sale_pence'));
        $this->assertSame(['Top floor', 'Back room', 'Fold 9', 'Like new'], array_column($a['names'], 'name'));
        $this->assertEquals([1, 0, 1, 1], array_column($a['names'], 'sells'));
        $this->assertEquals([['low', 2, null], ['trade', null, 14000]], array_map(fn ($k) => [$k['scope'], $k['low_quantity'], $k['trade_pence']], $a['kinds']));
        $this->assertEquals([['status' => 'draft', 'supplier' => 'East Supply', 'name' => $a['orders'][0]['name'], 'quantity' => 4, 'unit_cost_pence' => 9500]], $a['orders']);
        // The same again with the switch off in the same shop changes nothing that is held.
        config(['ra_phone_layout.match' => '0']);
        $this->actingAs($this->owner)->post('/pos/phones/costs', ['imeis' => $this->imei(4), 'cost' => '12.50', 'what' => 'New screen', 'info' => 'Boxed'])->assertSessionHasNoErrors();
        config(['ra_phone_layout.match' => (string) $this->shop]);
        $this->actingAs($this->other)->post('/pos/phones/costs', ['imeis' => $this->imei(104), 'cost' => '12.50', 'what' => 'New screen', 'info' => 'Boxed'])->assertSessionHasNoErrors();
        $this->assertSame($this->held((int) $this->other->ra_shop_id), $this->held($this->shop));
    }

    public function test_another_trader_keeps_our_words_and_a_cashier_cannot_open_the_pages(): void
    {
        $this->fill($this->other, 101);
        // The other trader has the phone screens but is not matched.
        $old = ['Stock List', 'View IMEI List', 'Grouping', 'AvailableStock', 'ITEMS IN STOCK', 'Print Selected Labels', 'Choose label size', 'View Details', 'ITEMS IN NON-IMEI STOCK', 'Select..', 'Extra Info Line', 'IMEI/Barcode', 'Open item details', 'Delete this extra cost',
            'Show All', 'Differnce', 'Set Qty', 'Show Report', 'Date range', 'Add ticked to a purchase order', 'Locations List', 'Create New Location', 'Create!', 'Update!', 'Manufacturers', 'Item Models', 'Item Gradings', 'View Models', 'View IMEI Items', 'Disable', 'Correct a mistyped'];
        foreach (['/list' => 'Stock list', '?place=in_stock' => 'Phones in stock', '/items' => 'All IMEIs', '/other-items' => 'Other items by supplier', '/prices' => 'Phone prices', '/costs' => 'What for', '/costs?list=1' => 'Take this cost off', '/levels' => 'Every model', '/levels?show=low' => 'Stock against orders',
            '/reorder' => 'Put the ticked items on a draft order', '/names?of=place' => 'New place', '/names?of=make' => 'Makes', '/names?of=model' => 'Models', '/names?of=grade' => 'Grades', '/find' => 'IMEI history'] as $path => $ours) {
            $html = html_entity_decode($this->page($this->other, $path), ENT_QUOTES);
            $this->assertStringContainsString($ours, $html, $path);
            $this->none($old, $html);
        }
        // Their grouped list starts in our order: capacity before grade.
        $this->inOrder(['Apple', 'iPhone 13', '128GB', 'Pristine', 'Black'], $this->words($this->page($this->other, '/list')));
        // A cashier of the matched shop still cannot open any of them, or save on them.
        $this->actingAs($this->person('till', 'cashier', $this->shop));
        foreach (['/list', '', '?place=in_stock', '/items', '/other-items', '/prices', '/costs', '/costs?list=1', '/levels', '/reorder', '/names?of=place', '/names?of=make', '/find', '/grid-prices'] as $path) $this->get('/pos/phones'.$path)->assertForbidden();
        $this->post('/pos/phones/costs', ['imeis' => $this->imei(1), 'cost' => '1', 'what' => 'x'])->assertForbidden();
        $this->post('/pos/phones/names', ['of' => 'place', 'name' => 'Shelf'])->assertForbidden();
        $this->postJson('/pos/phones/unit/1', ['what' => 'sale', 'value' => '1'])->assertForbidden();
        // Nobody sees another shop's phones on these pages, switch or no switch.
        $this->actingAs($this->owner)->get('/pos/phones/items')->assertOk()->assertSee($this->imei(1))->assertDontSee($this->imei(101));
        $this->get('/pos/phones/costs?list=1')->assertOk()->assertDontSee($this->imei(101));
    }

    public function test_every_old_word_of_these_pages_is_in_one_place_and_has_a_word_of_ours(): void
    {
        $all = OldStockPages::all();
        foreach ($all['words'] as $page => $words) foreach ($words as $ours => $old) { $this->assertNotSame('', trim($ours), $page); $this->assertNotSame('', trim($old), $page); }
        $this->assertSame(['make', 'model', 'grade', 'capacity', 'colour'], array_keys($all['choices']['grouping']));
        $this->assertSame($all['grouping'], array_keys($all['choices']['grouping']));
        $this->assertSame([], array_diff($all['grouping'], array_keys(\App\Services\Phones\PhoneReports::LEVELS)));
        // Without the switch the helper gives our words back, whoever asks.
        foreach ([null, $this->other, $this->person('till', 'cashier', $this->shop)] as $u) {
            $this->assertSame('Stock list', OldStockPages::say($u, 'Stock list', 'tree'));
            $this->assertSame(['a' => 'A', 'make' => 'Make'], OldStockPages::choices($u, 'grouping', ['a' => 'A', 'make' => 'Make']));
            $this->assertSame([['x', 'u', 'eye', []]], OldStockPages::costRow($u)('1', [['x', 'u', 'eye', []]]));
            $this->assertSame([['x', 'u', 'pen', []]], OldStockPages::nameRow($u, 'make', 'Apple', [['x', 'u', 'pen', []]]));
        }
        $this->assertSame('Stock List', OldStockPages::say($this->owner, 'Stock list', 'tree'));
        $this->assertSame('A word of ours', OldStockPages::say($this->owner, 'A word of ours', 'tree'));
        $this->assertSame(['make' => 'Manufacturer', 'a' => 'A'], OldStockPages::choices($this->owner, 'grouping', ['a' => 'A', 'make' => 'Make']));
    }
}
