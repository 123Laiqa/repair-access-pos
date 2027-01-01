<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{OldAccountPages, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The pages under "Accounts" in the words and the order of a phone trader's old POS (switch RA_PHONE_MATCH_SHOPS).
 * Only words and order: what is posted and what is saved stay the same. Made-up people, phones and numbers.
 */
class RaPhoneAccountPagesMatchTest extends TestCase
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
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "accmatch-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "accmatch-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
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

    /** A made-up account of this person's shop, and its number. */
    private function account(User $u, string $name, string $kind = 'customer', array $more = []): int
    {
        $this->actingAs($u)->post('/pos/accounts/new', $more + ['name' => $name, 'kind' => $kind])->assertSessionHasNoErrors()->assertRedirect();
        return (int) DB::table('ra_trade_accounts')->where('ra_shop_id', $u->ra_shop_id)->max('id');
    }

    /** A page as this person gets it. */
    public function test_should_visit_again_is_the_old_list_and_no_saved_number_changes_by_itself(): void
    {
        // A new account: the five old choices in order, the first chosen. Another trader keeps the number box.
        $new = $this->html($this->owner, '/pos/accounts/new');
        preg_match('/<select id="f-vd" name="visit_days">(.*?)<\/select>/s', $new, $m);
        preg_match_all('/<option value="(\d*)"\s*(selected)?\s*>([^<]+)</', $m[1] ?? '', $o);
        $this->assertSame([['7', '14', '21', '28', '30'], ['1 Week', '2 Weeks', '3 Weeks', '4 Weeks', '1 Month'], ['selected', '', '', '', '']], [$o[1], $o[3], $o[2]]);
        $this->assertMatchesRegularExpression('/<input id="f-vd" name="visit_days" type="number"/', $this->html($this->other, '/pos/accounts/new'));
        // What the list sends is saved as days.
        $month = $this->account($this->owner, 'Month Buyer', 'customer', ['visit_days' => 30]);
        $this->assertSame(30, (int) DB::table('ra_trade_accounts')->where('id', $month)->value('visit_days'));
        $this->assertMatchesRegularExpression('/<option value="30"\s+selected\s*>1 Month</', $this->html($this->owner, '/pos/accounts/'.$month));
        // An account saved with a number that is not on the list, and one with none: each keeps its own as the chosen line,
        // so saving the page for another reason sends it back unchanged.
        $odd = $this->account($this->owner, 'Odd Buyer', 'customer', ['visit_days' => 45]);
        $none = $this->account($this->owner, 'Plain Buyer');
        $this->assertNull(DB::table('ra_trade_accounts')->where('id', $none)->value('visit_days'), 'nothing is saved by itself');
        $this->assertMatchesRegularExpression('/<option value="45"\s+selected\s*>45 days<\/option>\s*<option value="7"\s*>1 Week</', $this->html($this->owner, '/pos/accounts/'.$odd));
        $this->assertMatchesRegularExpression('/<option value=""\s+selected\s*>Not set<\/option>\s*<option value="7"\s*>1 Week</', $this->html($this->owner, '/pos/accounts/'.$none));
        $this->actingAs($this->owner)->post('/pos/accounts/'.$odd, ['name' => 'Odd Buyer', 'contact' => 'Kim', 'visit_days' => '45'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post('/pos/accounts/'.$none, ['name' => 'Plain Buyer', 'contact' => 'Lee', 'visit_days' => ''])->assertSessionHasNoErrors();
        $this->assertSame([45, null, 'Kim', 'Lee'], [(int) DB::table('ra_trade_accounts')->where('id', $odd)->value('visit_days'), DB::table('ra_trade_accounts')->where('id', $none)->value('visit_days'),
            DB::table('ra_trade_accounts')->where('id', $odd)->value('contact'), DB::table('ra_trade_accounts')->where('id', $none)->value('contact')]);
    }

    private function html(User $u, string $url): string
    {
        return $this->actingAs($u)->get($url)->assertOk()->getContent();
    }

    /** The words of the page itself, from its heading on: no menu, no tabs, no scripts, no tags. */
    private function words(string $html): string
    {
        $a = strpos($html, '<div class="pagehead"'); if ($a === false) $a = strpos($html, '<div class="dy-page"');
        $this->assertNotFalse($a, 'the page has a heading');
        $b = strpos($html, '</main>', $a);
        return html_entity_decode(trim(preg_replace('/\s+/', ' ', preg_replace('/<[^>]+>/', ' ', preg_replace('/<(script|style|datalist|nav)\b.*?<\/\1>/s', '', substr($html, $a, $b === false ? null : $b - $a))))), ENT_QUOTES);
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

    /** Every name a page's forms post, and every value a choice can post. */
    private function posted(string $html): array
    {
        $html = substr($html, (int) strpos($html, '</nav>'));
        preg_match_all('/<(?:input|select|textarea)\b[^>]*\bname="([^"]+)"/', $html, $n);
        preg_match_all('/<input\b[^>]*type="radio"[^>]*name="([^"]+)"[^>]*value="([^"]*)"/', $html, $r, PREG_SET_ORDER);
        preg_match_all('/<select\b[^>]*name="([^"]+)".*?<\/select>/s', $html, $s, PREG_SET_ORDER);
        $values = [];
        foreach ($r as $x) $values[$x[1]][] = $x[2];
        foreach ($s as $x) { preg_match_all('/<option value="([^"]*)"/', $x[0], $o); $values[$x[1]] = $o[1]; }
        // A choice of a bank or a branch posts that shop's own number: there the test is that the choice is there.
        foreach ($values as $k => &$v) { if (str_ends_with($k, '_id')) $v = count($v); else sort($v); }
        unset($v);
        $names = array_values(array_unique($n[1])); sort($names); ksort($values);
        return [$names, $values];
    }

    /** The newest row of a table for each of the two shops, without what must differ: numbers of rows, people, shops, times, and the mark made from them. */
    private function rows(string $table): array
    {
        return array_map(function ($u) use ($table) {
            $x = (array) DB::table($table)->where('ra_shop_id', $u->ra_shop_id)->orderByDesc('id')->first();
            return array_filter($x, fn ($k) => !preg_match('/(^id$|_id$|_at$|_by$|_key$|_hash$)/', $k), ARRAY_FILTER_USE_KEY);
        }, [$this->owner, $this->other]);
    }

    private const PAGES = ['/pos/accounts/new', '/pos/accounts', '/pos/accounts/import', '/pos/accounts/pay?way=in', '/pos/accounts/pay?way=out', '/pos/accounts/pay?way=journal', '/pos/accounts/dashboard', '/pos/accounts/monthly',
        '/pos/accounts/visits', '/pos/accounts/ledger', '/pos/accounts/profit', '/pos/accounts/trial-balance', '/pos/phones/end-of-day'];

    /** Our words on each page, and old words that must not be there with them. */
    private const OURS = [
        '/pos/accounts/new' => [['New account', 'All accounts', 'Type', 'Usual currency', 'Pounds', 'Name', 'Contact', 'Company number', 'VAT number', 'Phone', 'Mobile', 'Email', 'Address line 1', 'Address line 2', 'City', 'Postcode', 'Country', 'Note', 'Days to pay', 'Should buy again within (days)', 'Add account'],
            ['Create New Account', 'View existing', 'Contact Name', 'Vat Number', 'Address1', 'Account Type*', 'Should Visit Again', 'Currency*', 'Capital / Equity', '£ GBP', 'Create!']],
        '/pos/accounts' => [['Accounts', 'New account', 'They owe you', 'You owe'], ['Accounts List', 'New Account']],
        '/pos/accounts/import' => [['Import accounts', 'Download the example', 'Excel or CSV file', 'Balances are from', 'Check the file'], ['Import Accounts', 'View existing', 'Import existing accounts', 'Download sample', 'Balances dated', 'Preview']],
        '/pos/accounts/pay?way=in' => [['Receive a payment', 'All accounts', 'Make a payment', 'Journal', 'Date', 'Account', 'New account', 'Note (printed on the receipt)', 'Currency', 'Pounds', 'Amount', 'Paid by', 'Cash', 'Card', 'Bank transfer', 'Bank account', 'Save payment'],
            ['Receive Payment', 'View existing', 'Make Payment', 'Journal Voucher', 'Ledger', "Leave empty for today's date.", 'Bank Account', 'Create!', '£ GBP', 'XR']],
        '/pos/accounts/pay?way=out' => [['Make a payment', 'All accounts', 'Receive a payment', 'Journal', 'Save payment'], ['Make a Payment', 'View existing', 'Receive Payment', 'Journal Voucher', 'Ledger', 'Create!']],
        '/pos/accounts/pay?way=journal' => [['Journal', 'All accounts', 'Receive a payment', 'Make a payment', 'Common entries', 'Date', 'Goes up: they owe you more, or the bank gets more', 'Note', 'Goes down: they owe you less, or the bank has less', 'Amount', 'Save journal'],
            ['Journal Voucher', 'View existing', 'Receive Payment', 'Make Payment', 'Ledger', 'How to record common entries', "Leave empty for today's date.", 'Create!']],
        '/pos/accounts/dashboard' => [['Money in and out', 'Export', 'Print', 'From', 'To', 'Show', 'They owe you', 'You owe', 'By type of account', 'Type', 'Money in', 'Money out', 'Difference', 'Total', 'Month by month', 'Month'],
            ['Accounts Dashboard', 'Monthly expenses', 'Period', 'Everything below is what happened this period', 'This month', 'Last 3 months', 'This year', 'Account type', 'Full Profit & Loss']],
        '/pos/accounts/monthly' => [['Monthly costs', 'Month before', 'Month after', 'Add a monthly cost'], ['Monthly Expenses']],
        '/pos/accounts/visits' => [['Customers to visit', 'Export', 'Print', 'Show everyone', 'Name', 'Last bought', 'Days ago', 'Buys within', 'Sales', 'Spent', 'They owe'], ['Customers past their visit again activity date', 'Company', 'Contact Name', 'Visit Again Days', 'Last Activity', 'Account-Balance', 'Actions']],
        '/pos/accounts/ledger' => [['Ledger', 'All accounts', 'Account', 'From', 'To', 'Show'], ['Account Ledger', 'Date Range', 'Leave empty to get all.', 'View Ledger']],
        '/pos/accounts/profit' => [['Profit and loss', 'Export', 'Print', 'Show', 'Week by week', 'Month by month', 'Year by year', 'Up to', 'Show'], ['Profit & Loss Report', 'Monthly', 'Weekly', 'Yearly', 'One row per', 'Show Profit & Loss']],
        '/pos/accounts/trial-balance' => [['Trial balance', 'Export', 'Print', 'From', 'To', 'Show', 'Name', 'Debit', 'Credit', 'Total'], ['Trial Balance', 'Date Range', 'Generate Trial Balance']],
        '/pos/phones/end-of-day' => [['End of day', 'Day', 'Print the day', 'Print on till roll', 'Send by WhatsApp', 'What the shop took', 'Count the drawer', 'Total in the drawer', 'Cash up', 'Envelope', 'Float left', 'Note', 'Save the count'],
            ['Print on the till roll', '1 - What the shop took today', '2 - Count the drawer', 'Coins', 'Coin or note', 'How many', 'Counted in the drawer', '3 - Cash up', 'Into the envelope', 'Float left in the drawer', 'Save the cash-up']],
    ];

    /** The old words of each page, in the old order, with ours after the old ones where we have more. */
    private const OLD = [
        '/pos/accounts/new' => [['Create New Account', 'View existing', 'Company', 'Contact Name', 'Company Number', 'Vat Number', 'Phone', 'Mobile', 'Address1', 'Address2', 'City', 'Postcode', 'Country', 'Email',
            'Account Type*', 'Other', 'Income', 'Expense', 'Bank', 'Capital / Equity', 'Customer', 'Supplier', 'Liability', 'Staff', 'Customer and supplier', 'Should Visit Again', 'Currency*', '£ GBP', '$ USD', '€ EUR', '₹ INR', 'Rs PKR', 'AED AED', 'Note', 'Days to pay', 'Create!'],
            ['New account', 'All accounts', 'Usual currency', 'Pounds', 'Company number', 'VAT number', 'Address line 1', 'Should buy again within', 'Add account']],
        '/pos/accounts' => [['Accounts List', 'New Account', 'They owe you', 'You owe'], ['New account']],
        '/pos/accounts/import' => [['Import Accounts', 'View existing', 'Import existing accounts', 'Download sample', 'Balances dated', 'Preview'], ['Import accounts', 'Download the example', 'Balances are from', 'Check the file']],
        '/pos/accounts/pay?way=in' => [['Receive Payment', 'View existing', 'Make Payment', 'Journal Voucher', 'Ledger', 'Date', "Leave empty for today's date.", 'Account', 'Note', 'Currency', '£ GBP', '$ USD', '€ EUR', '₹ INR', 'Rs PKR', 'AED AED', 'XR', 'Amount', 'Cash', 'Bank', 'Card', 'Bank Account', 'Create!'],
            ['Receive a payment', 'All accounts', 'Make a payment', 'Note (printed on the receipt)', 'Pounds', 'Bank transfer', 'Bank account', 'Save payment', 'Paid by']],
        '/pos/accounts/pay?way=out' => [['Make a Payment', 'View existing', 'Receive Payment', 'Journal Voucher', 'Ledger', 'Date', "Leave empty for today's date.", 'Account', 'Note', 'Currency', 'Amount', 'Cash', 'Bank', 'Bank Account', 'Create!'], ['Make a payment', 'Receive a payment', 'Save payment']],
        '/pos/accounts/pay?way=journal' => [['Journal Voucher', 'View existing', 'Receive Payment', 'Make Payment', 'Ledger', 'How to record common entries', 'Date', "Leave empty for today's date.", 'Goes up: they owe you more, or the bank gets more', 'Note', 'Goes down: they owe you less, or the bank has less', 'Amount', 'Create!'],
            ['All accounts', 'Receive a payment', 'Make a payment', 'Save journal']],
        '/pos/accounts/dashboard' => [['Accounts Dashboard', 'Monthly expenses', 'Export', 'Print', 'They owe you', 'You owe', 'Period', 'From', 'To', 'Show', 'Everything below is what happened this period, not a balance as of its last day.', 'This month', 'Last month', 'Last 3 months', 'Last 6 months', 'This year',
            'Account type', 'Money in', 'Money out', 'Difference', 'Total', 'Full Profit & Loss', 'Month', 'Money in', 'Total'], ['Money in and out']],
        '/pos/accounts/monthly' => [['Monthly Expenses', 'Month before', 'Month after', 'Add a monthly cost'], ['Monthly costs']],
        '/pos/accounts/visits' => [['Customers past their visit again activity date', 'Export', 'Print', 'Show everyone', 'Company', 'Contact Name', 'Company Number', 'Visit Again Days', 'Last Activity', 'Mobile', 'Phone', 'City', 'Account-Balance', 'Days ago', 'Sales', 'Spent', 'Actions'],
            ['Customers to visit', 'Last bought', 'Buys within', 'They owe']],
        '/pos/accounts/ledger' => [['Account Ledger', 'All accounts', 'Account', 'Date Range', 'From', 'To', 'Leave empty to get all.', 'View Ledger'], ['Show']],
        '/pos/accounts/profit' => [['Profit & Loss Report', 'Export', 'Print', 'Up to', 'Monthly', 'One row per calendar month in the selected range.', 'Weekly', 'One row per ISO week (Monday to Sunday).', 'Yearly', 'One row per calendar year.', 'Show Profit & Loss', 'When', 'Income'],
            ['Profit and loss', 'Week by week', 'Month by month', 'Year by year']],
        '/pos/accounts/trial-balance' => [['Trial Balance', 'Export', 'Date Range', 'From', 'To', 'Sort by', 'Output', 'Online view', 'PDF', 'Generate Trial Balance', 'Name', 'Debit', 'Credit', 'Total'], ['Trial balance', 'Show']],
        '/pos/phones/end-of-day' => [['End of day', 'Count the drawer, say what goes in the envelope, and save the day.', 'Day', 'Show', 'Print the day', 'Print on the till roll', 'Send by WhatsApp', '1 - What the shop took today', '2 - Count the drawer', 'Coins', 'Coin or note', 'How many', 'Amount',
            'Notes', 'Coin or note', 'How many', 'Amount', 'Counted in the drawer', '3 - Cash up', 'Into the envelope', 'Float left in the drawer', 'Note', 'Save the cash-up'], ['Print on till roll ', 'Total in the drawer', 'Save the count', 'Save and close the till']],
    ];

    public function test_with_the_switch_off_every_page_has_todays_words_and_none_of_the_old_ones(): void
    {
        config(['ra_phone_layout.match' => '']);
        $this->assertSame('Name', OldAccountPages::say($this->owner, 'Name', 'fields'));
        $this->assertSame(['customer' => 'Customer', 'both' => 'Both'], OldAccountPages::choices($this->owner, 'kinds', ['customer' => 'Customer', 'both' => 'Both']));
        $this->assertSame(self::PAGES, array_keys(self::OURS));
        foreach (self::OURS as $url => [$ours, $old]) {
            $text = $this->page($this->owner, $url);
            $this->inOrder($ours, $text);
            $this->none($old, $text);
        }
        // An account's own page: the boxes under Details are the same ones.
        $id = $this->account($this->owner, 'Buyer One');
        $text = $this->page($this->owner, "/pos/accounts/$id");
        $this->inOrder(['Details', 'Usual currency', 'Name', 'Contact', 'Company number', 'VAT number', 'Save details', 'Merge with another account'], $text);
        $this->none(['Contact Name', 'Vat Number', 'Should Visit Again'], $text);
    }

    public function test_the_matched_shop_gets_the_old_words_in_the_old_order_on_every_page(): void
    {
        $this->assertSame('Company', OldAccountPages::say($this->owner, 'Name', 'fields'));
        $this->assertSame('Name', OldAccountPages::say($this->other, 'Name', 'fields'));
        $this->assertSame(['customer', 'both'], array_keys(OldAccountPages::choices($this->owner, 'kinds', ['both' => 'Both', 'customer' => 'Customer'])));
        $this->assertSame(self::PAGES, array_keys(self::OLD));
        foreach (self::OLD as $url => [$old, $ours]) {
            $text = $this->page($this->owner, $url);
            $this->inOrder($old, $text);
            $this->none($ours, $text);
        }
        // The titles in the bar at the top and of the browser tab follow.
        $this->actingAs($this->owner)->get('/pos/accounts/pay?way=out')->assertSee('<title>Make a Payment', false);
        $this->get('/pos/accounts/trial-balance')->assertSee('<title>Trial Balance', false);
        // Receive Payment and Make a Payment open on Cash, as in the old POS (owner, 31 Dec: "Yes, open on Cash", then "Yes, Cash there too"). Another shop keeps Bank.
        $html = $this->html($this->owner, '/pos/accounts/pay?way=in');
        $this->assertMatchesRegularExpression('/<input type="radio" name="method" value="cash"\s+checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="method" value="bank"\s+checked/', $html);
        $out = $this->html($this->owner, '/pos/accounts/pay?way=out');
        $this->assertMatchesRegularExpression('/<input type="radio" name="method" value="cash"\s+checked/', $out);
        $this->assertDoesNotMatchRegularExpression('/name="method" value="bank"\s+checked/', $out);
        $this->assertStringNotContainsString('name="method"', $this->html($this->owner, '/pos/accounts/pay?way=journal')); // a journal has no way to pay
        $this->assertMatchesRegularExpression('/<option value="bank"\s+selected/', $this->html($this->other, '/pos/accounts/pay?way=out'));
        $this->assertMatchesRegularExpression('/<option value="bank"\s+selected/', $this->html($this->other, '/pos/accounts/pay?way=in'));
        $this->assertStringContainsString('title="Create a new account"', $html);
        $this->assertMatchesRegularExpression('/type="radio" name="by" value="year"\s+checked/', $this->html($this->owner, '/pos/accounts/profit?by=year'));
        // The list of everyone keeps our title: the old one says who is on the list.
        $this->inOrder(['Customers to visit', 'Only those due', 'Company'], $this->page($this->owner, '/pos/accounts/visits?show=all'));
        // An account's own page: the boxes under Details are the same ones, and the rest of the page is ours.
        $id = $this->account($this->owner, 'Buyer One');
        $text = $this->page($this->owner, "/pos/accounts/$id");
        $this->inOrder(['Buyer One', 'Statement', 'Details', 'Company', 'Contact Name', 'Company Number', 'Vat Number', 'Phone', 'Mobile', 'Address1', 'Address2', 'City', 'Postcode', 'Country', 'Email', 'Should Visit Again', 'Currency*', 'Note', 'Days to pay', 'Save details', 'Merge with another account'], $text);
        $this->none(['Account Type*', 'Usual currency'], $text);
    }

    public function test_lists_and_tables_with_rows_use_the_old_columns_in_the_old_order(): void
    {
        foreach ([$this->owner, $this->other] as $u) {
            $branch = $u->is($this->owner) ? $this->branch : $this->otherBranch;
            $id = $this->account($u, 'Buyer One', 'customer', ['contact' => 'Sam', 'company_number' => '01234567', 'phone' => '0161 000 0000', 'mobile' => '07700 900000', 'city' => 'Testtown', 'visit_days' => 1]);
            $customer = (int) DB::table('ra_trade_accounts')->where('id', $id)->value('ra_customer_id');
            $this->stock($u, $branch, $u->is($this->owner) ? 1 : 11, 1);
            $this->actingAs($u)->postJson('/pos/phones/sale', ['pay' => 'account', 'token' => (string) Str::uuid(), 'branch_id' => $branch->id, 'sale_type' => 'Wholesale', 'customer_id' => $customer, 'lines' => [['s' => $this->imei($u->is($this->owner) ? 1 : 11), 'p' => '150']], 'expect' => 15000])->assertOk();
            DB::table('ra_sales')->where('ra_shop_id', $u->ra_shop_id)->update(['created_at' => now()->subDays(5)]);
        }
        // Customers to chase: the old columns first, then ours, and the same figures in them.
        $old = $this->page($this->owner, '/pos/accounts/visits');
        $this->inOrder(['Company', 'Contact Name', 'Company Number', 'Visit Again Days', 'Last Activity', 'Mobile', 'Phone', 'City', 'Account-Balance', 'Days ago', 'Sales', 'Spent', 'Actions', 'Buyer One', 'Sam', '01234567', '1 days', '07700 900000', '0161 000 0000', 'Testtown', '£150.00', '5', '1', '£150.00', 'Edit', 'Ledger', 'Call', 'New sale'], $old);
        $ours = $this->page($this->other, '/pos/accounts/visits');
        $this->inOrder(['Name', 'Last bought', 'Days ago', 'Buys within', 'Sales', 'Spent', 'They owe', 'Buyer One', '0161 000 0000', '5', '1 days', '1', '£150.00', '£150.00', 'Call', 'New sale'], $ours);
        $this->none(['Company', 'Actions', 'Ledger'], $ours);

        // A file of accounts: the rows under the file, with what is owed in two columns. The other shop sees them as before.
        $csv = "Name,Type,Contact,Balance\nNew Buyer,Customer,Alex,120.50\nNew Supply,Supplier,,-300\nMoney Put In,Capital,,\nOdd,Alien,,(5)\n";
        $file = fn () => ['entry_on' => now()->toDateString(), 'file' => UploadedFile::fake()->createWithContent('a.csv', $csv)];
        $old = $this->words($this->actingAs($this->owner)->post('/pos/accounts/import/check', $file())->assertOk()->getContent());
        $this->inOrder(['Import Accounts', 'Import existing accounts', 'Download sample', 'Balances dated', 'Preview', '3 ready, 1 to fix', 'Row', 'Company', 'Contact Name', 'Type', 'Owes us', 'We owe', 'Status', 'Phone', 'Email', 'VAT number',
            'New Buyer', 'Alex', 'Customer', '£120.50', 'Ready', 'New Supply', 'Supplier', '£300.00', 'Ready', 'Money Put In', 'Capital / Equity', 'Odd', 'Alien', '(5)', 'Type must be', 'Leave out the red rows and add 3'], $old);
        $ours = $this->words($this->actingAs($this->other)->post('/pos/accounts/import/check', $file())->assertOk()->getContent());
        $this->inOrder(['Import accounts', '3 ready, 1 to fix', 'Row', 'Name', 'Type', 'Phone', 'Email', 'VAT number', 'Balance', 'Check', 'New Buyer', 'Customer', '£120.50', 'Ready', 'New Supply', '-£300.00', 'Capital', 'Leave out the red rows and add 3', 'Download the example', 'Check the file'], $ours);
        $this->none(['Owes us', 'We owe', 'Status', 'Capital / Equity', 'Preview'], $ours);
        // With every row right, the button has the old words.
        $good = $this->words($this->actingAs($this->owner)->post('/pos/accounts/import/check', ['entry_on' => now()->toDateString(), 'file' => UploadedFile::fake()->createWithContent('b.csv', "Name,Type\nFine Ltd,Customer\n")])->assertOk()->getContent());
        $this->inOrder(['Preview', '1 ready', 'Status', 'Fine Ltd', 'Import accounts'], $good);
        $this->none(['Add 1'], $good);
    }

    public function test_end_of_day_counts_from_the_smallest_coin_and_shows_who_worked_in_the_old_columns(): void
    {
        $H = app(\App\Services\RaStaffHours::class);
        foreach ([$this->owner, $this->other] as $u) {
            DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $u->ra_shop_id, 'feature' => 'staff-hours', 'enabled' => true]);
            $this->travelTo('2026-12-15 09:00:00'); $H->clock($u, 'in', null, (int) $u->id);
            $this->travelTo('2026-12-15 12:00:00'); $H->clock($u, 'break', null, (int) $u->id);
            $this->travelTo('2026-12-15 12:30:00'); $H->clock($u, 'back', null, (int) $u->id);
            $this->travelTo('2026-12-15 17:00:00'); $H->clock($u, 'out', null, (int) $u->id);
        }
        $this->assertTrue($H::enabled($this->shop));
        $boxes = function (string $html) { preg_match_all('/name="counts\[(\d+)\]"/', $html, $m); return array_map('intval', $m[1]); };
        // The old POS counts from the smallest coin up, coins then notes. Ours stays from the largest down.
        $old = $this->html($this->owner, '/pos/phones/end-of-day?day=2026-12-15');
        $this->assertSame([1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, 2000, 5000], $boxes($old));
        $ours = $this->html($this->other, '/pos/phones/end-of-day?day=2026-12-15');
        $this->assertSame([200, 100, 50, 20, 10, 5, 2, 1, 5000, 2000, 1000, 500], $boxes($ours));
        // Who worked: when the break began and ended has its own two columns there, and is written under the break here.
        $this->inOrder(['4 - Who worked today', 'Who', 'Started', 'Finished', 'Break from', 'Break to', 'On the clock', 'Break', 'Hours worked', 'Person one', '09:00', '17:00', '12:00', '12:30', '8h 00m', '0h 30m', '7h 30m', 'Add somebody', 'New staff member', 'Save the cash-up'], $this->words($old));
        $this->none(['12:00 to 12:30', 'Who worked Name'], $this->words($old));
        $this->assertStringContainsString('title="Add somebody who is not on the list yet"', $old);
        $this->inOrder(['Who worked', 'Name', 'Started', 'Finished', 'On the clock', 'Break', 'Hours', 'Person two', '09:00', '17:00', '8h 00m', '0h 30m', '12:00 to 12:30', '7h 30m', 'Add somebody', 'New staff member', 'Save the count'], $this->words($ours));
        $this->none(['Break from', 'Hours worked', 'Who worked today'], $this->words($ours));
        $this->assertStringNotContainsString('who is not on the list yet', $ours);
    }

    public function test_every_form_posts_the_same_names_and_values_and_saves_the_same(): void
    {
        $ids = [];
        foreach ([$this->owner, $this->other] as $u) $ids[] = [$this->account($u, 'Buyer One'), $this->account($u, 'Till Bank', 'bank')];
        // What the forms can post: the same names and the same choices, whatever the words and the order.
        foreach (['/pos/accounts/new', '/pos/accounts/import', '/pos/accounts/pay?way=in', '/pos/accounts/pay?way=out', '/pos/accounts/pay?way=journal', '/pos/accounts/dashboard', '/pos/accounts/ledger', '/pos/accounts/profit', '/pos/accounts/trial-balance', '/pos/phones/end-of-day'] as $url) {
            // One difference on purpose: "Should Visit Again" is the old list of days for the matched shop, a number box for the other (its own test is above).
            $but = function (array $p) { foreach ($p as $k => $x) if (is_array($x)) unset($p[$k]['visit_days']); return $p; };
            $expected = $but($this->posted($this->html($this->other, $url)));
            if ($url === '/pos/accounts/profit') $expected[0][] = 'from';
            if ($url === '/pos/accounts/trial-balance') {
                $expected[0][] = 'output';
                $expected[1]['output'] = ['online', 'pdf'];
                $expected[0][] = 'sort';
                $expected[1]['sort'] = ['high', 'low', 'type'];
                ksort($expected[1]);
            }
            sort($expected[0]);
            $this->assertSame($expected, $but($this->posted($this->html($this->owner, $url))), $url);
        }
        // The month box is the one box added: it asks for the month the page already takes in its address.
        [$n, $v] = $this->posted($this->html($this->other, '/pos/accounts/monthly')); [$n2, $v2] = $this->posted($this->html($this->owner, '/pos/accounts/monthly'));
        $this->assertSame([$n, $v], [$n2, $v2]);
        $this->assertStringContainsString('type="month" name="month"', $this->html($this->owner, '/pos/accounts/monthly'));
        $this->assertStringNotContainsString('type="month"', $this->html($this->other, '/pos/accounts/monthly'));
        $one = fn (User $u, int $id) => $this->posted($this->html($u, "/pos/accounts/$id"));
        $this->assertSame($one($this->other, $ids[1][0])[0], $one($this->owner, $ids[0][0])[0]);

        // A new account.
        $new = ['name' => 'Fresh Trade', 'kind' => 'capital', 'contact' => 'Jo', 'company_number' => '07654321', 'vat_number' => 'GB123456789', 'phone' => '0161 000 0001', 'mobile' => '07700 900001', 'address_1' => 'Unit 2', 'address_2' => '2 Test Road', 'city' => 'Testtown',
            'postcode' => 'TE1 1ST', 'country' => 'United Kingdom', 'email' => 'jo@example.test', 'visit_days' => 14, 'currency' => 'EUR', 'note' => 'Made up', 'terms_days' => 30];
        foreach ([$this->owner, $this->other] as $u) $this->actingAs($u)->post('/pos/accounts/new', $new)->assertSessionHasNoErrors()->assertRedirect();
        [$a, $b] = $this->rows('ra_trade_accounts');
        $this->assertSame($b, $a);
        $this->assertSame(['Fresh Trade', 'capital', 'EUR', 14], [$a['name'], $a['kind'], $a['currency'], (int) $a['visit_days']]);
        // Its details changed.
        foreach ([$this->owner, $this->other] as $i => $u) $this->actingAs($u)->post('/pos/accounts/'.$ids[$i][0], ['name' => 'Buyer One', 'contact' => 'Sam', 'mobile' => '07700 900002', 'city' => 'Testtown', 'visit_days' => 21, 'currency' => ''])->assertSessionHasNoErrors();
        $row = fn (int $id) => array_diff_key((array) DB::table('ra_trade_accounts')->where('id', $id)->first(), array_flip(['id', 'ra_shop_id', 'ra_customer_id', 'ra_po_supplier_id', 'created_by', 'updated_by', 'created_at', 'updated_at']));
        $this->assertSame($row($ids[1][0]), $row($ids[0][0]));
        // A payment received, by bank, and one paid out in cash.
        foreach ([['in', 'bank', '120.50'], ['out', 'cash', '20']] as [$way, $how, $sum]) {
            foreach ([[$this->owner, $this->branch], [$this->other, $this->otherBranch]] as $i => [$u, $br]) {
                $this->actingAs($u)->post('/pos/accounts/'.$ids[$i][0].'/money', ['direction' => $way, 'amount' => $sum, 'method' => $how, 'bank_account_id' => $how === 'bank' ? $ids[$i][1] : '', 'paid_on' => now('Europe/London')->toDateString(), 'note' => 'Made up', 'again' => 1,
                    'request_key' => (string) Str::uuid(), 'branch_id' => $br->id])->assertSessionHasNoErrors()->assertRedirect();
            }
            [$a, $b] = $this->rows('ra_account_money');
            $this->assertSame($b, $a);
            $this->assertSame([$way, $how, (int) round($sum * 100)], [$a['direction'], $a['method'], (int) $a['pence']]);
        }
        // A journal between two accounts.
        foreach ([$this->owner, $this->other] as $i => $u) $this->actingAs($u)->post('/pos/accounts/'.$ids[$i][0].'/entry', ['kind' => 'journal', 'way' => 'owe_us', 'other_id' => $ids[$i][1], 'amount' => '15', 'entry_on' => now('Europe/London')->toDateString(), 'note' => 'Made up', 'again' => 1,
            'request_key' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertRedirect();
        [$a, $b] = $this->rows('ra_account_entries');
        $this->assertSame($b, $a);
        $this->assertSame('journal', $a['kind']);
        // Accounts from a file.
        foreach ([$this->owner, $this->other] as $u) {
            $page = $this->actingAs($u)->post('/pos/accounts/import/check', ['entry_on' => now()->toDateString(), 'file' => UploadedFile::fake()->createWithContent('a.csv', "Name,Type,Balance\nFile Buyer,Customer,75\n")])->assertOk()->getContent();
            preg_match('/name="key" value="([^"]+)"/', $page, $m);
            $this->post('/pos/accounts/import', ['key' => $m[1]])->assertRedirect('/pos/accounts');
        }
        [$a, $b] = $this->rows('ra_trade_accounts');
        $this->assertSame($b, $a);
        $this->assertSame('File Buyer', $a['name']);
        [$a, $b] = $this->rows('ra_account_entries');
        $this->assertSame($b, $a);
        // The drawer counted at the end of the day.
        foreach ([[$this->owner, $this->branch], [$this->other, $this->otherBranch]] as [$u, $br]) $this->actingAs($u)->post('/pos/phones/end-of-day/count', ['branch_id' => $br->id, 'day' => now('Europe/London')->toDateString(), 'counted' => '140', 'envelope' => '100', 'counts' => [2000 => 7], 'note' => 'Made up',
            'request_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        [$a, $b] = $this->rows('ra_day_counts');
        $this->assertSame($b, $a);
        $this->assertSame([14000, 10000], [(int) $a['counted_pence'], (int) $a['envelope_pence']]);
    }

    public function test_another_trader_keeps_our_words_and_the_pages_stay_closed_to_a_cashier(): void
    {
        // A trader shop that is not matched: every page as before, though the switch is on for the first shop.
        foreach (self::OURS as $url => [$ours, $old]) {
            $text = $this->page($this->other, $url);
            $this->inOrder($ours, $text);
            $this->none($old, $text);
        }
        // Who may open a page is the same with the old words.
        $id = $this->account($this->owner, 'Buyer One');
        $cashier = $this->person('till', 'cashier', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $cashier->id]);
        foreach ([...array_diff(self::PAGES, ['/pos/phones/end-of-day']), "/pos/accounts/$id"] as $url) $this->actingAs($cashier)->get($url)->assertForbidden();
        $this->actingAs($cashier)->post('/pos/accounts/new', ['name' => 'No', 'kind' => 'customer'])->assertForbidden();
        // A manager still has no journal, trial balance, profit page or import, and no link to them from the old words.
        $boss = $this->person('boss', 'manager', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $boss->id]);
        foreach (['/pos/accounts/pay?way=journal', '/pos/accounts/trial-balance', '/pos/accounts/profit', '/pos/accounts/import'] as $url) $this->actingAs($boss)->get($url)->assertForbidden();
        $text = $this->page($boss, '/pos/accounts/pay?way=in');
        $this->inOrder(['Receive Payment', 'View existing', 'Make Payment', 'Ledger', 'Date'], $text);
        $this->none(['Journal Voucher'], $text);
        $this->none(['Full Profit & Loss'], $this->page($boss, '/pos/accounts/dashboard'));
        $this->inOrder(['Buyer One', 'Details', 'Company'], $this->page($boss, "/pos/accounts/$id"));
        $this->none(['Merge with another account', 'Opening balance'], $this->page($boss, "/pos/accounts/$id"));
        // Another shop's account is still not there for the matched shop's owner, and the other way round.
        $this->actingAs($this->other)->get("/pos/accounts/$id")->assertNotFound();
    }
}
