<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{OldSale, PhoneRules, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The bulk sale page in the words and the order of a phone trader's old POS, where it is "Create New Bulk Sales" (switch RA_PHONE_MATCH_SHOPS).
 * Only words and order: what is posted and what is saved stay the same. Made-up people, phones and numbers.
 */
class RaPhoneSaleMatchTest extends TestCase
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
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "salematch-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "salematch-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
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

    /** The sale page as this person gets it. */
    private function page(User $u, string $more = ''): string
    {
        return $this->actingAs($u)->get('/pos/phones/sale'.$more)->assertOk()->getContent();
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

    public function test_with_the_switch_off_the_page_has_our_words_and_none_of_the_old_ones(): void
    {
        config(['ra_phone_layout.match' => '0']);
        $this->assertFalse(OldSale::on($this->owner));
        $this->assertSame('Take payment', OldSale::say($this->owner, 'Take payment'));
        $this->assertSame(['cash' => 'Cash', 'bank' => 'Bank', 'account' => 'On account'], OldSale::choices($this->owner, 'pays', ['cash' => 'Cash', 'bank' => 'Bank', 'account' => 'On account']));
        $html = $this->page($this->owner);
        $this->actingAs($this->owner)->get('/pos/phones/sale')->assertSeeInOrder(['Bulk sale', 'Customer', 'New account', 'Note on the receipt', 'Sale type', 'Items', 'Paste many IMEIs', 'Add them all', 'Grand total', 'Every item', 'Take payment', 'Payment', 'To pay', 'Finish sale']);
        // Our order: the list of every item, then the button at the foot of the card, then the bank details and the terms.
        $this->inOrder(['id="s-models"', 'id="s-items"', 'id="s-go"', 'id="s-w-bank"', 'id="s-w-terms"', '<dialog'], $html);
        $this->assertSame('Every item IMEI Item Extra info Location Cost Quantity Price', $this->part($html, '<h2 style="margin-top:18px">', '<tbody id="s-items">'));
        $this->assertSame('# Model Quantity Price each Total', $this->part($html, '<table class="ph-list" style="min-width:520px">', '<tbody id="s-models">'));
        $this->inOrder(['value="cash"', 'value="card"', 'value="bank"', 'value="account"', 'value="split"'], $html);
        $this->inOrder(['Cash received', 'id="d-cash"', 'id="d-card"', 'id="d-bank"', 'id="d-leftn"'], $html);
        foreach (['Create New Bulk Sales', 'Confirm Amount', 'Confirm Entry Type', 'Create Sales', 'Or Create New', 'Sale Items - Total Qty:', 'SNO', 'Sell Bulk IMEIs', 'Quick Create Product', 'Additional Payment', 'Amount Due', 'Credit Amount', 'Imeis List', '£ GBP', 'BACK MARKET', 'id="s-gq"', 'id="d-credit"', 'id="s-manyx"', 'name="n-kind"', 'id="a-cur"'] as $old) $this->assertStringNotContainsString($old, $html, $old);
        $this->assertStringContainsString('"old":null', $html);
        $this->assertStringContainsString('<option value="Wholesale" selected>Wholesale</option>', $html);
    }

    public function test_with_the_switch_on_the_page_has_the_old_words_in_the_old_order(): void
    {
        $this->assertTrue(OldSale::on($this->owner));
        $html = $this->page($this->owner);
        $this->assertStringContainsString('<title>Create New Bulk Sales', $html);
        // Top to bottom: the two rows of boxes, the search card with the table of models, the bank details and terms, the main button, then the list.
        $this->assertStringContainsString('<h1>Create New Bulk Sales</h1>', $html);
        $top = $this->part($html, '<div class="card"><div class="bs-r1', '<dialog');
        $this->inOrder(['Date', "Leave empty for today's date.", 'Account', 'drafts', 'Or Create New', 'Note', 'Sale Type', 'SHOP', 'BACK MARKET', 'WHOLESALE', 'Currency', '£ GBP', '$ USD', '€ EUR', '₹ INR', 'Rs PKR', 'AED AED', 'XR', 'Enter rate',
            'Search sale items or', 'Quick Create Product', 'Sell Bulk IMEIs', 'IMEI/Barcode', 'to search non-imei items type ; (semicolon)', 'Search', 'Imeis List', 'Total: 0', 'Close', 'Add Items',
            'SNO', 'Model', 'Qty', 'Rate', 'Total', 'Grand Total', 'Bank Details', 'Terms And Conditions', 'Confirm Amount', 'Sale Items - Total Qty: 0', 'IMEI', 'Item Details', 'Location', 'Qty'], $top);
        foreach (['Bulk sale', 'Date of sale', 'Customer', 'Note on the receipt', 'Sale type', 'Take payment', 'Every item', 'Paste many IMEIs', 'Add them all', 'Price each', 'Grand total', 'Pounds', 'US dollars', 'Add a product'] as $ours) $this->assertStringNotContainsString($ours, $top, $ours);
        // Both tables' headings, whole: the old ones first in the old order, then what only we have. The button that takes a line off is at the end of the line.
        $this->assertSame('SNO Model Qty Rate Total', $this->part($html, '<table class="ph-list" style="min-width:520px">', '<tbody id="s-models">'));
        $this->assertSame('Grand Total 0 £0.00', $this->part($html, '<tfoot>', '</tfoot>'));
        $this->assertStringContainsString('<tfoot><tr><td></td><td>Grand Total</td><td class="ph-num" id="s-gq">0</td><td></td><td class="ph-num" id="s-gt">£0.00</td></tr></tfoot>', $html);
        $this->assertSame('IMEI Item Details Location Qty Extra info Cost Price', $this->part($html, '</span></h2><div class="table-wrap" style="max-height:52vh', '<tbody id="s-items">'));
        $this->assertStringContainsString('"old":{"cols":["imei","item","at","qty","info","cost","tax","price","off"]}', $html);
        // The main button is after the bank details and the terms, and before the list of every item; with us it is under the list.
        $this->inOrder(['id="s-models"', 'id="s-w-bank"', 'id="s-w-terms"', 'id="s-go"', 'id="s-count"', 'id="s-items"', '<dialog'], $html);
        $this->assertStringContainsString('title="Create a new account" aria-label="Create a new account">+</button>', $html);
        $this->assertStringContainsString('title="All saved drafts"', $html);
        $this->assertStringContainsString('title="sell bulk IMEIs, it can be one IMEI per line or comma separated list of IMEIs"', $html);
        $this->assertStringContainsString('placeholder="Select Account"', $html);
        // What is posted stays: the sale types and the currencies keep their values, and the shop's own first choice stays chosen.
        $this->inOrder(['<option value="Shop" >SHOP</option>', '<option value="Back Market" >BACK MARKET</option>', '<option value="Wholesale" selected>WHOLESALE</option>'], $html);
        $this->inOrder(['<select id="s-cur"', '<option value="">£ GBP</option>', 'value="USD" data-sign="US$"', 'value="EUR"', 'value="INR"', 'value="PKR"', 'value="AED"', '</select>'], $html);
        // A product that is not in stock yet.
        $new = $this->part($html, '<div id="s-new"', '<div id="s-pick"');
        $this->inOrder(['Quick Create Product', 'IMEI Items (Phone, Tablets..)', 'Non-IMEI (Accessories)', 'Auto Print Barcode Label?', 'Type', 'Phone', 'Tablet', 'Watch', 'Console', 'Make', 'Model', 'Grade', 'Capacity', 'Colour', 'Extra Info',
            'Quantity', 'Purchase Price', 'Sale Price', 'Multi IMEIs (comma separated or IMEI per line)', 'Total: 0', 'Supplier', 'Close', 'Add Item'], $new);
        $this->inOrder(['id="n-type"', 'id="n-make"', 'id="n-model"', 'id="n-grade"', 'id="n-capacity"', 'id="n-colour"', 'id="n-info"', 'id="n-quantity"', 'id="n-purchase"', 'id="n-sale"', 'id="n-imei"', 'id="n-supplier_id"', 'id="n-no"', 'id="n-go"'], $html);
        // The new account.
        $this->inOrder(['Create New Account', 'Company', 'Contact Name', 'Currency', '£ GBP', 'AED AED', 'Phone', 'Email', 'VAT number', 'Cancel', 'Create Account'], $this->part($html, '<dialog class="bs" id="s-new-acc"', '</dialog>'));
        // The pop-up after the main button: the sums, the ways to pay, the amount boxes and the buttons, in the old order.
        $pay = $this->part($html, '<dialog class="bs" id="s-d"', '</dialog>');
        $this->inOrder(['Confirm Entry Type', 'Total Amount', 'Discount', '£', '%', 'Additional Payment', 'Amount Due', 'Cash', 'Card', 'Credit', 'Bank', 'Split', 'Cash Amount', 'Card Amount', 'Credit Amount', 'Bank Amount', 'Draft Print', 'Close', 'Create Sales'], $pay);
        foreach (['>Payment<', 'To pay', 'On account', 'Cash received', 'Finish sale', 'Print a draft', 'Money', 'Back'] as $ours) $this->assertStringNotContainsString($ours, $ours === '>Payment<' ? $html : $pay, $ours);
        $this->inOrder(['id="d-goods"', 'id="d-disc"', 'id="d-kind"', '<option value="pounds">£</option><option value="percent">%</option>', 'id="d-ch"', 'id="d-chn"', 'id="d-due"', 'id="d-vatw"',
            'value="cash" checked', 'value="card"', 'value="account"', 'value="bank"', 'value="split"', 'id="d-cash"', 'id="d-card"', 'id="d-credit" readonly', 'id="d-bank"', 'id="d-leftn"', 'id="d-draft"', 'id="d-back"', 'id="d-save"'], $html);
        $this->assertStringContainsString('title="Save the current lines as a draft and print a DRAFT receipt / PDF (no sale, no stock hold)"', $html);
        // A shop with a bank account: the old order has it between the credit and the bank amount.
        $this->actingAs($this->owner)->post('/pos/accounts/new', ['name' => 'Sample Bank', 'kind' => 'bank'])->assertSessionHasNoErrors();
        $this->inOrder(['id="d-card"', 'id="d-credit"', 'Bank Account', 'id="d-ba"', 'Sample Bank', 'Bank Amount', 'id="d-bank"'], $this->page($this->owner));
        // The shop's own rules still show: a note that is needed, and the way to pay shown first.
        PhoneRules::save($this->shop, (int) $this->owner->id, ['note' => 'yes', 'pay' => 'account'] + PhoneRules::DEFAULTS, []);
        $html = $this->page($this->owner);
        $this->assertStringContainsString('<label for="s-n">Note (needed)</label>', $html);
        $this->assertStringContainsString('value="account" checked>Credit', $html);
        // A draft in another currency opens with its currency and rate, as before, under the old words. The rate is still how many for £1.
        $this->stock($this->owner, $this->branch, 1, 1);
        $id = $this->postJson('/pos/phones/draft', ['branch_id' => $this->branch->id, 'sale_type' => 'Shop', 'lines' => [['s' => $this->imei(1), 'p' => '190.50']], 'currency' => 'USD', 'rate' => '1.27'])->assertOk()->json('id');
        $html = $this->page($this->owner, "?draft=$id");
        $this->assertStringContainsString('<option value="USD" data-sign="US$" selected>$ USD</option>', $html);
        $this->assertStringContainsString('<option value="Shop" selected>SHOP</option>', $html);
        $this->assertMatchesRegularExpression('/<div class="field" id="s-ratew"\s*><label for="s-rate">XR <span class="tiny">Enter rate<\/span><\/label><input id="s-rate" name="rate"[^>]*value="1\.27"[^>]*><span[^>]*>How many for £1<\/span>/', $html);
    }

    public function test_every_old_word_is_used_and_no_posted_value_is_changed(): void
    {
        $all = OldSale::all();
        $this->assertSame(['Shop', 'Back Market', 'Wholesale'], array_keys($all['words']['types']));
        $this->assertSame(\App\Services\Phones\PhoneTrade::SALE_TYPES, array_keys(OldSale::choices($this->owner, 'types', array_combine(\App\Services\Phones\PhoneTrade::SALE_TYPES, \App\Services\Phones\PhoneTrade::SALE_TYPES))));
        $this->assertEqualsCanonicalizing(array_keys(\App\Services\Phones\Currency::LIST), array_keys($all['words']['currencies']));
        $list = OldSale::choices($this->owner, 'currencies', \App\Services\Phones\Currency::LIST);
        $this->assertSame(['USD', 'EUR', 'INR', 'PKR', 'AED'], array_keys($list));
        foreach (\App\Services\Phones\Currency::LIST as $k => [, $sign]) $this->assertSame($sign, $list[$k][1], 'the sign of the money stays ours');
        // A choice only we have stays, after the old ones, with its own word.
        $this->assertSame(['cash' => 'Cash', 'card' => 'Card', 'account' => 'Credit', 'bank' => 'Bank', 'split' => 'Split', 'voucher' => 'Voucher'], OldSale::choices($this->owner, 'pays', ['voucher' => 'Voucher', 'cash' => 'Cash', 'card' => 'Card', 'bank' => 'Bank', 'account' => 'On account', 'split' => 'Split']));
        $this->assertSame('Create New Bulk Sales', OldSale::say($this->owner, 'Bulk sale'));
        $this->assertSame('Close', OldSale::say($this->owner, 'Back', 'pay'));
        $this->assertSame('Cancel', OldSale::say($this->owner, 'Back', 'account'));
        $this->assertSame('A word the old POS has not', OldSale::say($this->owner, 'A word the old POS has not'));
        $this->assertSame('Bulk sale', OldSale::say($this->other, 'Bulk sale'));
        $this->assertSame('Bulk sale', OldSale::say(null, 'Bulk sale'));
        // The page uses every word of the list, for a shop that has a bank account, VAT and a place of its own that sells.
        $this->actingAs($this->owner)->post('/pos/accounts/new', ['name' => 'Sample Bank', 'kind' => 'bank'])->assertSessionHasNoErrors();
        $this->post('/pos/phones/names', ['of' => 'place', 'do' => 'add', 'name' => 'Window', 'sells' => '1'])->assertSessionHasNoErrors();
        DB::table('ra_tax_settings')->insert(['ra_shop_id' => $this->shop, 'vat_registration_status' => 'registered', 'vat_number' => 'GB123456789', 'margin_scheme_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $html = html_entity_decode($this->page($this->owner), ENT_QUOTES);
        $this->inOrder(['Auto Print Barcode Label?', 'Send To', 'Stock', 'Window', 'Tax Category', '<option value="margin">Margin</option><option value="standard" selected>Standard</option>', 'id="n-type"', 'id="n-imei"', 'Supplier', 'Their invoice number', 'Who sold them', 'id="n-no"'], $html);
        foreach ($all['words'] as $part => $words) foreach ($words as $ours => $old) $this->assertStringContainsString($old, $html, "$part: $old");
        foreach ($all['more'] as $old) $this->assertStringContainsString($old, $html, $old);
    }

    public function test_a_sale_with_the_switch_on_saves_exactly_as_before(): void
    {
        $sold = [];
        foreach ([[$this->owner, $this->branch], [$this->other, $this->otherBranch]] as $n => [$u, $b]) {
            $this->stock($u, $b, 1 + 10 * $n, 3);
            $this->actingAs($u)->post('/pos/accounts/new', ['name' => 'Corner Phones', 'kind' => 'customer'])->assertSessionHasNoErrors();
            $customer = (int) DB::table('ra_customers')->where('ra_shop_id', $u->ra_shop_id)->value('id');
            // The values the page posts: the sale type, the way to pay and the discount kind are ours, whatever words the page shows.
            $d = ['token' => (string) Str::uuid(), 'branch_id' => $b->id, 'customer_id' => $customer, 'sale_type' => 'Back Market', 'note' => 'Two phones', 'lines' => [['s' => $this->imei(1 + 10 * $n), 'p' => '150'], ['s' => $this->imei(2 + 10 * $n), 'p' => '140.50']],
                'discount' => '10', 'discount_type' => 'pounds', 'charge' => '5', 'charge_name' => 'Delivery', 'pay' => 'split', 'cash' => '100', 'card' => '50', 'bank' => '', 'expect' => 28550];
            // The checks before a save are the same: the total the person saw has to be the total.
            $this->postJson('/pos/phones/sale', ['expect' => 28500] + $d)->assertUnprocessable();
            $this->postJson('/pos/phones/sale', ['sale_type' => 'BACK MARKET'] + $d)->assertUnprocessable()->assertJsonValidationErrors('sale_type');
            $this->postJson('/pos/phones/sale', ['pay' => 'credit'] + $d)->assertUnprocessable()->assertJsonValidationErrors('pay');
            $id = (int) preg_replace('/\D+/', '', parse_url($this->postJson('/pos/phones/sale', $d)->assertOk()->json('url'), PHP_URL_PATH));
            $sale = (array) DB::table('ra_sales')->where('ra_shop_id', $u->ra_shop_id)->where('id', $id)->first();
            $this->assertNotEmpty($sale);
            $sold[] = [array_intersect_key($sale, array_flip(['subtotal_pence', 'vat_pence', 'discount_pence', 'total_pence', 'paid_pence', 'payment_method', 'status', 'note'])),
                array_map(fn ($x) => array_diff_key((array) $x, array_flip(['id', 'ra_shop_id', 'ra_sale_id', 'ra_customer_id', 'bank_account_id', 'created_at', 'updated_at'])), DB::table('ra_sale_extras')->where('ra_sale_id', $id)->get()->all()),
                DB::table('ra_serial_units')->where('ra_shop_id', $u->ra_shop_id)->orderBy('id')->pluck('status')->all()];
            // A finished sale can't be sent again with the same token, and its phones can't be sold twice.
            $this->postJson('/pos/phones/sale', ['token' => (string) Str::uuid(), 'expect' => 15000, 'lines' => [['s' => $this->imei(1 + 10 * $n), 'p' => '150']], 'pay' => 'cash', 'cash' => '', 'card' => '', 'discount' => '', 'charge' => ''] + $d)->assertUnprocessable();
        }
        $this->assertTrue(OldSale::on($this->owner)); $this->assertFalse(OldSale::on($this->other));
        $this->assertSame($sold[1], $sold[0], 'the matched shop saves what a shop with our words saves');
        $this->assertSame(28550, (int) $sold[0][0]['total_pence']);
        $this->assertSame(['sold', 'sold', 'in_stock'], $sold[0][2]);
    }

    public function test_the_new_account_pop_up_posts_what_the_account_page_takes(): void
    {
        // The pop-up of the matched shop has the old "Currency" box. It posts the same names and values as the page for a new account.
        $html = $this->page($this->owner);
        $this->inOrder(['<form id="a-f">', 'name="name" required', 'name="contact"', '<select id="a-cur" name="currency"><option value="">£ GBP</option><option value="USD">$ USD</option><option value="EUR">€ EUR</option><option value="INR">₹ INR</option><option value="PKR">Rs PKR</option><option value="AED">AED AED</option></select>', 'name="phone"', 'name="vat_number"'], $html);
        $j = $this->postJson('/pos/accounts/new', ['kind' => 'customer', 'name' => 'Corner Phones', 'contact' => 'Sam Sample', 'currency' => 'EUR', 'phone' => '', 'email' => '', 'vat_number' => ''])->assertOk()->json();
        $this->assertSame('Corner Phones', $j['name']);
        $this->assertSame('EUR', DB::table('ra_trade_accounts')->where('ra_shop_id', $this->shop)->where('ra_customer_id', $j['customer'])->value('currency'));
        $this->postJson('/pos/accounts/new', ['kind' => 'customer', 'name' => 'Other Phones', 'currency' => '£ GBP'])->assertUnprocessable()->assertJsonValidationErrors('currency');
        // The sale page then knows the account's currency, as for any account that has one.
        $this->assertStringContainsString('"uses":{"'.$j['customer'].'":"EUR"}', $this->page($this->owner));
        $this->assertStringNotContainsString('id="a-cur"', $this->page($this->other));
    }

    public function test_another_trader_keeps_our_words_and_a_cashier_still_cannot_open_the_page(): void
    {
        $html = $this->page($this->other);
        $this->actingAs($this->other)->get('/pos/phones/sale')->assertSeeInOrder(['Bulk sale', 'Customer', 'Note on the receipt', 'Sale type', 'Items', 'Grand total', 'Every item', 'Take payment', 'Payment', 'Finish sale']);
        foreach (['Create New Bulk Sales', 'Confirm Amount', 'Confirm Entry Type', 'Create Sales', 'SNO', '"old":{'] as $old) $this->assertStringNotContainsString($old, $html, $old);
        // A manager of the matched shop gets the old words; a cashier or a technician gets no page, as before, and neither does a shop without the phone screens.
        $manager = $this->person('mia', 'manager', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($manager)->get('/pos/phones/sale')->assertOk()->assertSee('Create New Bulk Sales')->assertSee('Confirm Amount')->assertDontSee('Take payment');
        foreach (['cashier', 'technician'] as $role) {
            $p = $this->person($role, $role, $this->shop);
            DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $p->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->actingAs($p)->get('/pos/phones/sale')->assertForbidden();
            $this->postJson('/pos/phones/sale', ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'pay' => 'cash', 'lines' => [['s' => $this->imei(1), 'p' => '150']], 'expect' => 15000])->assertForbidden();
        }
        // The switch alone opens nothing: a shop that is named in it but has no phone trader screens gets no page.
        config(['ra_phone_trade.shops' => (string) $this->other->ra_shop_id]);
        $this->assertFalse(OldSale::on($this->owner));
        $this->actingAs($this->owner)->get('/pos/phones/sale')->assertNotFound();
    }
}
