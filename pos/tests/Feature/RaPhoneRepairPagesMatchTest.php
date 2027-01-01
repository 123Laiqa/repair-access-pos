<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{OldRepairPages, PhoneRules, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The pages under "Shop Repairs", "Item Movement" and "Users", and "AI Reporting" and "Settings", in the words and the order of a phone
 * trader's old POS (switch RA_PHONE_MATCH_SHOPS). Only words and order: what is posted and what is saved stay the same.
 * Made-up people, phones and numbers.
 */
class RaPhoneRepairPagesMatchTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $other; private RaBranch $branch; private RaBranch $otherBranch; private int $shop;

    /** Words of the old POS that none of these pages has while the switch is off. */
    private const OLD = ['Create New Shop Repair', 'Mobile Number', 'Shop Repairs Pending', 'All Shop Repairs', 'Shop Repairs Customers', 'Shop Handover Report', 'Repairs Summary Report', 'Shop Repairs by Client', 'Date Range', 'Run Report', 'Print / PDF',
        'Leave empty for today only.', 'Booked date', 'Scan to Add Repair', 'Scan a repair label to record its repair', 'Scan barcode…', 'Scan to Hand Over', 'Scan items to hand over', 'Scan or type barcode…', 'Hand Over (', 'Take Payment', 'Payment Method', 'Cash Amount',
        'Bank Account', 'Confirm Hand Over', 'Settles the balance', 'Move Items', 'QualityControl', 'UnProcessed', 'Device changes', 'Extra Info Line', 'IMEI/Barcode', 'Look up and add', 'QC / repair result', 'Optional, saved on each row', 'Item Movement Logs',
        'Item Movement Summary Table', 'Repair Items Summary', 'Users Activity', 'WhatsApp Log', 'AI Reporting', 'Ask a question about your data', 'Try asking:', 'Save Settings', 'DEFAULT COUNTRY FOR NEW ACCOUNTS', 'Sale return default location',
        'New parcel default location', 'Require parts to be recorded on a repair', 'INVOICE PDF TITLE', 'Notes & Terms', 'Bank Account Details', 'BANK ACCOUNT DETAILS GBP', 'Purchase terms conditions', 'Trade-in seller declaration'];

    /** Every page of this part of the menu. */
    private const PAGES = ['/pos/phones/repairs/new', '/pos/phones/repairs', '/pos/phones/repairs?show=all', '/pos/phones/repairs/customers', '/pos/phones/repairs/report/handed', '/pos/phones/repairs/report/days', '/pos/phones/repairs/report/customers',
        '/pos/phones/repairs/report/people', '/pos/phones/repairs/scan', '/pos/phones/repairs/handover', '/pos/phones/move', '/pos/phones/moves', '/pos/phones/moves?view=model', '/pos/phones/moves?view=tech', '/pos/phones/moves?view=day', '/pos/phones/moves?view=place',
        '/pos/phones/user-activity', '/pos/accounts/sent', '/pos/phones/ask', '/pos/phones/settings', '/pos/accounts/wording'];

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
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "repairpages-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "repairpages-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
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

    /** Two made-up devices booked in for one made-up customer. */
    private function book(User $u, RaBranch $at, int $from): void
    {
        $this->actingAs($u)->postJson('/pos/phones/repairs/new', ['request_key' => (string) Str::uuid(), 'branch_id' => $at->id, 'name' => 'Harbour Mobiles', 'phone' => '07700900123', 'note' => 'Blue bag',
            'items' => array_map(fn ($n) => ['make' => 'Apple', 'model' => 'iPhone 1'.($n - $from), 'imei' => $this->imei($n), 'fault' => 'Cracked screen', 'note' => 'Case left with it', 'cost' => '40', 'warranty' => 30], [$from, $from + 1])])->assertOk();
    }

    private function html(User $u, string $url): string
    {
        return $this->actingAs($u)->get($url)->assertOk()->getContent();
    }

    /** The words of the page itself, from its title down, tags taken out: the menu and the top bar are not in it. */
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

    /** The headings of the first table on a page, in order. */
    private function heads(string $html): array
    {
        preg_match('/<thead>(.*?)<\/thead>/s', $html, $m);
        preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $m[1] ?? '', $all);
        return array_values(array_filter(array_map(fn ($h) => trim(html_entity_decode(strip_tags($h))), $all[1]), 'strlen'));
    }

    /** What the forms of a page can post: every name, and every value a list or a round choice offers, whatever the order and the words. */
    private function posts(string $html): array
    {
        $html = substr($html, (int) strpos($html, 'class="pagehead"'));
        preg_match_all('/<(?:input|select|textarea)\b[^>]*\bname="([^"]+)"/', $html, $names);
        preg_match_all('/<option\b[^>]*\bvalue="([^"]*)"/', $html, $options);
        preg_match_all('/<input\b[^>]*type="radio"[^>]*\bvalue="([^"]*)"/', $html, $radios);
        $all = [array_values(array_unique($names[1])), $options[1], $radios[1]];
        array_walk($all, fn (&$x) => sort($x));
        return $all;
    }

    /** What a list offers, in the order it is in. */
    private function offered(string $html, string $id): array
    {
        $this->assertSame(1, preg_match('/<select id="'.$id.'"[^>]*>(.*?)<\/select>/s', $html, $m), $id);
        preg_match_all('/<option(?:\s+value="([^"]*)")?[^>]*>([^<]*)/', $m[1], $o, PREG_SET_ORDER);
        return array_map(fn ($x) => trim(html_entity_decode($x[2], ENT_QUOTES)), $o);
    }

    public function test_with_the_switch_off_every_page_has_our_words_and_none_of_the_old_ones(): void
    {
        config(['ra_phone_layout.match' => '0']);
        $this->assertFalse(OldRepairPages::on($this->owner));
        $this->assertSame('Book in', OldRepairPages::say($this->owner, 'Book in', 'new'));
        $this->assertSame('', OldRepairPages::more($this->owner, 'handover', 'go'));
        $this->assertSame(['no' => 'Up to the person selling', 'yes' => 'Always needed'], OldRepairPages::setting($this->owner, 'note', ['no' => 'Up to the person selling', 'yes' => 'Always needed']));
        $this->assertSame(['a', 'b', 'c'], OldRepairPages::order($this->owner, ['a', 'b', 'c'], ['c']));
        $this->assertSame(['cash' => 'Cash', 'account' => 'On account', 'split' => 'Split'], OldRepairPages::choices($this->owner, 'ways', ['cash' => 'Cash', 'account' => 'On account', 'split' => 'Split']));
        $this->post('/pos/accounts/new', ['name' => 'Test Bank', 'kind' => 'bank']);
        $this->actingAs($this->owner)->post('/pos/accounts/new', ['name' => 'Test Bank', 'kind' => 'bank'])->assertSessionHasNoErrors();
        $this->book($this->owner, $this->branch, 1);

        $page = [];
        foreach (self::PAGES as $url) {
            $page[$url] = $this->html($this->owner, $url);
            $text = $this->words($page[$url]);
            foreach (self::OLD as $no) $this->assertStringNotContainsString($no, $text, "$url has \"$no\"");
        }
        $say = fn (string $url) => $this->words($page[$url]);
        $this->inOrder(['Book in', 'Customer', 'Mobile', 'Note', 'Book in', 'Add another device', 'Make', 'Model', 'IMEI', 'Fault', 'Note', 'Charge', 'Ready by', 'Warranty (days)'], $say('/pos/phones/repairs/new'));
        $this->inOrder(['Repairs pending', 'Everything still in the shop.', 'Hand over', 'Book in'], $say('/pos/phones/repairs'));
        $this->assertSame(['Repair', 'Booked in', 'Customer', 'Contact', 'Device', 'Fault', 'Ready by', 'Charge', 'Status', 'Repairer', 'Actions'], $this->heads($page['/pos/phones/repairs']));
        $this->inOrder(['All repairs'], $say('/pos/phones/repairs?show=all'));
        $this->inOrder(['Repairs by customer'], $say('/pos/phones/repairs/customers'));
        $this->inOrder(['Handed over', 'From', 'To', 'Show'], $say('/pos/phones/repairs/report/handed'));
        $this->inOrder(['Day by day', 'From', 'To', 'Show'], $say('/pos/phones/repairs/report/days'));
        $this->inOrder(['Customers', 'From', 'To', 'Show', 'Count by', 'Day booked in', 'Day repaired', 'Day handed over'], $say('/pos/phones/repairs/report/customers'));
        $this->inOrder(['Technicians', 'From', 'To', 'Show'], $say('/pos/phones/repairs/report/people'));
        $this->inOrder(['Open a repair', 'Scan its label to record the work, parts or status.', 'Repair label, number or IMEI', 'Open'], $say('/pos/phones/repairs/scan'));
        $this->assertStringContainsString('placeholder="RA-R16"', $page['/pos/phones/repairs/scan']);
        $hand = $page['/pos/phones/repairs/handover'];
        $this->inOrder(['Hand over', 'Scan each label. One customer, one payment.', 'Repair label, number or IMEI', 'Add', 'Hand over', 'Hand over', 'Who is collecting', 'They are', 'I checked who is collecting', 'To pay', 'Cash', 'Card', 'Bank', 'On account', 'Split', 'Bank account', 'Note', 'Hand over', 'Back'], $this->words($hand));
        preg_match_all('/name="pay" value="(\w+)"/', $hand, $pay);
        $this->assertSame(['cash', 'card', 'bank', 'account', 'split'], $pay[1]);
        $this->inOrder(['id="h-go">Hand over<', 'id="h-yes">Hand over<', 'id="h-no">Back<'], $hand);
        $this->assertStringNotContainsString('"go"', $hand);
        $move = $page['/pos/phones/move'];
        $this->inOrder(['Move phones', 'Where to', 'Move to', 'Technician', 'Grade and colour', 'New grade', 'New colour', 'Extra cost', 'What for', 'Extra cost each', 'Extra info', 'Extra info', 'Scan phones', 'IMEI, up to 200 phones', 'Test result', 'Note for all of them', 'Move phones'], $this->words($move));
        $this->assertSame(['Leave them where they are', 'Stock', 'QC', 'Technician', 'Unprocessed', 'On hold'], $this->offered($move, 'm-t'));
        $this->assertSame(['None', 'Passed', 'Failed', 'Repaired', 'Not repaired'], $this->offered($move, 'm-r'));
        foreach (['/pos/phones/moves', '/pos/phones/moves?view=model', '/pos/phones/moves?view=tech'] as $url) $this->inOrder(['Move log', 'Every time a phone changed place'], $say($url));
        $this->inOrder(['User activity', 'What each person did in the POS.'], $say('/pos/phones/user-activity'));
        $this->inOrder(['Invoices sent', 'Who was sent an invoice'], $say('/pos/accounts/sent'));
        $this->inOrder(['Sales by model', 'Excel', 'PDF', 'Print', 'Ask about your sales', 'Ask', 'Top 10 models this month', 'Show', 'By', 'It uses no AI.'], $say('/pos/phones/ask'));
        $this->assertStringContainsString('placeholder="Profit by customer last month"', $page['/pos/phones/ask']);
        $set = $page['/pos/phones/settings'];
        $this->inOrder(['Phone settings', 'How the shop works', 'Note on a bulk sale', 'New stock goes to', 'Customer returns go to', 'Payment shown first', 'Menu for owners and managers', 'Selling below cost', 'Trade-ins go to', 'Handing over a repaired device', 'Opening an IMEI from a list',
            'A repair without a price prints', 'Customer shown first on a bulk sale', 'Country on a new account', 'Sale type shown first', 'A customer should buy again within (days)', 'What each manager can do', 'Save', 'Logo, bank details and terms'], $this->words($set));
        $this->assertSame(['Up to the person selling', 'Always needed'], $this->offered($set, 'p-note'));
        $this->assertSame(['The same as new stock', 'Stock', 'QC', 'Unprocessed'], $this->offered($set, 'p-trade_place'));
        $this->inOrder(['Invoice wording', 'Logo and title', 'Logo for invoices, receipts, orders and repair papers', 'Title on an invoice', 'Invoices and receipts', 'Bank details', 'Payment note', 'Invoice terms', 'Till receipt terms', 'Show the previous and new balance on bulk sale invoices', 'Other papers',
            'Bank details for sales in dollars', 'Bank details for sales in euros', 'Delivery address on orders to suppliers', 'Terms on orders to suppliers', 'Terms on repair booking papers', 'What a trade-in seller agrees to', 'Save'], $say('/pos/accounts/wording'));
    }

    public function test_with_the_switch_on_the_repair_pages_have_the_old_words_in_the_old_order(): void
    {
        $this->assertTrue(OldRepairPages::on($this->owner));
        $this->actingAs($this->owner)->post('/pos/accounts/new', ['name' => 'Test Bank', 'kind' => 'bank'])->assertSessionHasNoErrors();
        $this->book($this->owner, $this->branch, 1);

        // C3 and C53: the mobile number and the note first, as there. The customer's name and the devices are ours and follow.
        $new = $this->html($this->owner, '/pos/phones/repairs/new');
        $this->actingAs($this->owner)->get('/pos/phones/repairs/new')->assertSeeInOrder(['<h1>Create New Shop Repair</h1>', 'for="c-p">Mobile Number<', 'for="c-n">Note<', 'for="c-q">Customer<', 'id="d-save">Book in<'], false);
        $this->inOrder(['Create New Shop Repair', 'Mobile Number', 'Note', 'Customer', 'Book in', 'Add another device', 'Make', 'Model', 'IMEI', 'Fault'], $this->words($new));
        $this->inOrder(['id="c-p"', 'id="c-n"', 'id="c-q"', 'id="d-save"'], $new);

        // C54, C55, C56: the old title over each list, and the old headings in the old order (those are in OldWords).
        $list = $this->html($this->owner, '/pos/phones/repairs');
        $this->inOrder(['Shop Repairs Pending', 'Hand over', 'Book in'], $this->words($list));
        $this->assertSame(['id', 'Created At', 'Customer Name', 'Contact', 'Item Details', 'Fault', 'ETA', 'Status', 'Charge', 'Repairer', 'Actions'], $this->heads($list));
        $list = $this->html($this->owner, '/pos/phones/repairs?show=all');
        $this->inOrder(['All Shop Repairs'], $this->words($list));
        $this->assertSame(['id', 'Created At', 'Customer Name', 'Contact', 'Item Details', 'Fault', 'Cost', 'Repaired', 'Status', 'Repairer', 'Handed Over', 'Actions'], $this->heads($list));
        $list = $this->html($this->owner, '/pos/phones/repairs/customers');
        $this->inOrder(['Shop Repairs Customers'], $this->words($list));
        $this->assertSame(['id', 'Created At', 'Customer Name', 'Customer Contact', 'Total Items', 'Status', 'Repair Cost', 'Balance', 'Outcome', 'Paid', 'Actions'], $this->heads($list));
        $this->actingAs($this->owner)->get('/pos/phones/repairs')->assertSee('<title>Shop Repairs Pending', false);

        // C57, C58, C59: the dates as one "Date Range", the old button, and "Print / PDF" where the old page has it.
        $this->actingAs($this->owner)->get('/pos/phones/repairs/report/handed')->assertSeeInOrder(['<h1>Shop Handover Report</h1>', 'Date Range', 'name="from"', 'name="to"', 'Leave empty for today only.', 'Run Report', 'Print / PDF'], false);
        $this->actingAs($this->owner)->get('/pos/phones/repairs/report/days')->assertSeeInOrder(['<h1>Repairs Summary Report</h1>', 'Date Range', 'Leave empty for today only.', 'Run Report', 'Print / PDF'], false);
        $by = $this->html($this->owner, '/pos/phones/repairs/report/customers?of=fixed');
        $this->inOrder(['Shop Repairs by Client', 'Date Range', 'Leave empty for today only.', 'Count by', 'Booked date', 'Repaired date', 'Handed over date', 'Booked, repaired or handed over.', 'Run Report'], $this->words($by));
        $this->assertStringNotContainsString('Print / PDF', $by);
        $this->assertSame(['Booked date', 'Repaired date', 'Handed over date'], $this->offered($by, 'r-o'));
        $this->assertStringContainsString('<option value="fixed" selected>Repaired date</option>', $by);
        // It is asked once, in the form. The list under it keeps it while searching, and no longer asks.
        $this->assertStringContainsString('<input type="hidden" name="of" value="fixed">', $by);
        $this->assertStringNotContainsString('id="pl-of"', $by);
        // Counting by the day it was booked in stays what the page opens with.
        $this->assertStringContainsString('<option value="in" selected>Booked date</option>', $this->html($this->owner, '/pos/phones/repairs/report/customers'));
        // "Technicians" is a report of ours only: it keeps our words.
        $ours = $this->words($this->html($this->owner, '/pos/phones/repairs/report/people'));
        $this->inOrder(['Technicians', 'From', 'To', 'Show'], $ours);
        $this->assertStringNotContainsString('Run Report', $ours);

        // C60
        $scan = $this->html($this->owner, '/pos/phones/repairs/scan');
        $this->inOrder(['Scan to Add Repair', 'Scan a repair label to record its repair', 'Open'], $this->words($scan));
        $this->assertStringContainsString('placeholder="Scan barcode…"', $scan);
        $this->assertStringNotContainsString('Repair label, number or IMEI', $scan);
        $id = (int) DB::table('ra_repairs')->where('ra_shop_id', $this->shop)->min('id');
        $this->actingAs($this->owner)->get('/pos/phones/repairs/scan?q=RA-R'.$id)->assertRedirect('/pos/repairs/'.$id);

        // C61: the button at the right with the number of repairs in it, and the pop-up "Take Payment".
        $hand = $this->html($this->owner, '/pos/phones/repairs/handover');
        $this->inOrder(['Scan to Hand Over', 'Scan items to hand over', 'Add', 'Hand Over (0)', 'Take Payment', 'Who is collecting', 'I checked who is collecting', 'To pay', 'Payment Method', 'Cash', 'Card', 'Bank', 'Split', 'On account', 'Cash Amount', 'Card Amount', 'Bank Amount',
            'The cash, card and bank amounts must add up to the payment.', 'Bank Account', 'Settles the balance for the scanned repairs.', 'Note', 'Cancel', 'Confirm Hand Over'], $this->words($hand));
        $this->assertStringContainsString('placeholder="Scan or type barcode…"', $hand);
        preg_match_all('/name="pay" value="(\w+)"/', $hand, $pay);
        $this->assertSame(['cash', 'card', 'bank', 'split', 'account'], $pay[1]);
        $this->inOrder(['id="h-total"', 'id="h-go" disabled>Hand Over (0)<', 'id="h-no">Cancel<', 'id="h-yes">Confirm Hand Over<'], $hand);
        $this->assertStringContainsString('"go":"Hand Over (%d)"', $hand);
        $this->assertStringContainsString("set.go.replace('%d', rows.length)", (string) file_get_contents(public_path('js/ra-phone-handover.js')));
        // The check of who is collecting is still asked before the money.
        $this->inOrder(['id="h-c"', 'name="pay"', 'id="h-yes"'], $hand);
    }

    public function test_with_the_switch_on_the_move_user_ask_and_settings_pages_have_the_old_words_in_the_old_order(): void
    {
        $this->stock($this->owner, $this->branch, 1, 2);
        $this->actingAs($this->owner)->post('/pos/phones/move', ['imeis' => $this->imei(1), 'to' => 'qc'])->assertSessionHasNoErrors();

        // C65
        $move = $this->html($this->owner, '/pos/phones/move');
        $this->inOrder(['Move Items / Extra Cost & Info', 'Move to', 'where every scanned device goes', 'Location', 'QualityControl', 'Stock', 'Technician', 'UnProcessed', 'On hold', 'Leave them where they are', 'Device changes', 'optional regrade / recolour', 'New Grade', 'New Colour',
            'Extra cost', "optional — added to the device's cost", 'Description', 'Amount', 'Leave both empty to add no cost. When used, needs both a description and an amount (repairs, parts).', 'Extra info', 'Extra Info Line', "Leave empty to keep the device's current line. When set, replaces it.",
            'Scan devices', 'IMEI/Barcode', 'up to 200 phones', 'QC / repair result', 'Passed', 'Failed', 'Repaired', 'Not repaired', 'None', 'Note', 'Move Items'], $this->words($move));
        $this->assertSame(['QualityControl', 'Stock', 'Technician', 'UnProcessed', 'On hold', 'Leave them where they are'], $this->offered($move, 'm-t'));
        // Nothing is moved unless a place is chosen: "Leave them where they are" is still the one the page opens with.
        $this->assertStringContainsString('<option value="" selected>Leave them where they are</option>', $move);
        $this->assertStringContainsString('<option value="" selected>None</option>', $move);
        $this->assertSame(['Passed', 'Failed', 'Repaired', 'Not repaired', 'None'], $this->offered($move, 'm-r'));
        foreach (['placeholder="0.00"', 'placeholder="Optional, saved on each row"', 'add.textContent="Look up and add"', "clear.textContent='Clear list'", '>Move Items</button>'] as $w) $this->assertStringContainsString($w, $move);
        $this->inOrder(['id="m-t"', 'id="m-g"', 'id="m-o"', 'id="m-h"', 'id="m-p"', 'id="m-x"', 'id="m-i"', 'id="m-r"', 'id="m-n"', 'class="btn mv-go"'], $move);
        $this->assertStringContainsString('<option value="qc" selected>QualityControl</option>', $this->html($this->owner, '/pos/phones/move?to=qc'));

        // C66, C68, C64: the old title over the three views the old POS has too. The other two are ours.
        foreach (['' => 'Item Movement Logs', '?view=model' => 'Item Movement Summary Table', '?view=tech' => 'Repair Items Summary', '?view=day' => 'Move log', '?view=place' => 'Move log'] as $view => $title)
            $this->actingAs($this->owner)->get('/pos/phones/moves'.$view)->assertOk()->assertSee('<h1>'.$title.'</h1>', false)->assertSee('<title>'.$title, false);
        $this->assertSame(['Date', 'Moved In Location', 'Item Name', 'Capacity', 'Colour', 'Grade', 'Total', 'From'], $this->heads($this->html($this->owner, '/pos/phones/moves?view=model')));
        $this->assertSame('User/Repairer', $this->heads($this->html($this->owner, '/pos/phones/moves?view=tech'))[0]);

        // C71 and C72
        $who = $this->html($this->owner, '/pos/phones/user-activity');
        $this->inOrder(['Users Activity', 'What each person did in the POS.'], $this->words($who));
        $this->assertSame(['Created At', 'user', 'Description', 'Staff account ID', 'Action', 'IP address', 'Area'], $this->heads($who));
        $this->inOrder(['WhatsApp Log', 'Who was sent an invoice'], $this->words($this->html($this->owner, '/pos/accounts/sent')));

        // C73: the old name and the old words over the box. It still says, truly, that it uses no AI.
        $ask = $this->html($this->owner, '/pos/phones/ask');
        $this->inOrder(['AI Reporting', 'Sales by model', 'Excel', 'PDF', 'Print', 'Ask a question about your data', 'Ask', 'Try asking:', 'Top 10 models this month', 'Show', 'By', 'It uses no AI.'], $this->words($ask));
        $this->assertStringContainsString('placeholder="e.g. Top 10 products sold this month, Total sales by customer this week..."', $ask);
        $this->assertStringNotContainsString('Powered by AI', $ask);
        $this->actingAs($this->owner)->get('/pos/phones/ask?q='.urlencode('Profit by customer last month'))->assertOk()->assertSee('<h1>AI Reporting</h1>', false)->assertSee('Profit by customer');

        // C75: the settings both have, first and in the old order, with "Yes" and "No" and the old names of the places. Ours follow.
        $set = $this->html($this->owner, '/pos/phones/settings');
        $this->inOrder(['Settings', 'How the shop works', 'DEFAULT COUNTRY FOR NEW ACCOUNTS', 'Require a note on sales with a device', 'Yes', 'No', 'Sale return default location', 'QualityControl', 'Stock', 'UnProcessed', 'New parcel default location', 'Items detail on new page',
            'Do an exact match on Non-IMEI search', "Show 'TBC' for unpriced repairs", 'Require parts to be recorded on a repair', 'Trade-in default location', 'QualityControl', 'Stock', 'UnProcessed', 'The same as new stock', 'Payment shown first', 'Menu for owners and managers', 'Selling below cost',
            'Purchase prices while adding stock', 'Customer shown first on a bulk sale', 'Sale type shown first', 'A customer should buy again within (days)', 'What each manager can do', 'Save Settings', 'Logo, bank details and terms'], $this->words($set));
        $this->inOrder(['id="p-ct"', 'id="p-note"', 'id="p-return_place"', 'id="p-place"', 'id="p-detail"', 'id="p-exact"', 'id="p-no_price"', 'id="p-parts"', 'id="p-trade_place"', 'id="p-pay"', 'id="p-vd"'], $set);
        foreach (['p-note' => ['Yes', 'No'], 'p-detail' => ['Yes', 'No'], 'p-no_price' => ['Yes', 'No'], 'p-place' => ['QualityControl', 'Stock', 'UnProcessed'], 'p-trade_place' => ['QualityControl', 'Stock', 'UnProcessed', 'The same as new stock'], 'p-pay' => ['Cash', 'Card', 'Bank', 'On account']] as $id => $words) $this->assertSame($words, $this->offered($set, $id));
        // What is chosen stays chosen under its new word: no note needed, IMEIs open on the same page, a repair without a price prints "To quote".
        foreach (['<option value="no" selected>No</option>', '<option value="same" selected>No</option>', '<option value="quote" selected>No</option>', '<option value="" selected>The same as new stock</option>', '<option value="in_stock" selected>Stock</option>'] as $w) $this->assertStringContainsString($w, $set);

        // C75, the parts "About", "Notes & Terms", "Bank Account Details" and "Trade-ins": our page of invoice wording.
        $words = $this->html($this->owner, '/pos/accounts/wording');
        $this->inOrder(['Invoice wording', 'About', 'Logo', 'INVOICE PDF TITLE', 'Notes & Terms', 'Delivery address', 'Purchase terms conditions', 'PDF sales terms', 'Receipt printer sales terms', 'Receipt printer repair terms', 'Payment note', 'Bank Account Details', 'BANK ACCOUNT DETAILS GBP',
            'Bank account details USD', 'Bank account details EUR', 'Trade-ins', 'Trade-in seller declaration', 'Show the previous and new balance on bulk sale invoices', 'Save Settings'], $this->words($words));
        $this->inOrder(['name="logo"', 'name="invoice_title"', 'name="order_to"', 'name="order_terms"', 'name="invoice_terms"', 'name="receipt_terms"', 'name="repair_terms"', 'name="payment_note"', 'name="bank_details"', 'name="bank_usd"', 'name="bank_eur"', 'name="seller_words"', 'name="show_balance"'], $words);
    }

    public function test_the_forms_post_the_same_names_and_values_with_the_switch_on_and_off(): void
    {
        $this->actingAs($this->owner)->post('/pos/accounts/new', ['name' => 'Test Bank', 'kind' => 'bank'])->assertSessionHasNoErrors();
        $urls = ['/pos/phones/repairs/new', '/pos/phones/repairs/scan', '/pos/phones/repairs/handover', '/pos/phones/repairs/report/handed', '/pos/phones/repairs/report/days', '/pos/phones/repairs/report/customers', '/pos/phones/move', '/pos/phones/moves', '/pos/phones/ask', '/pos/phones/settings', '/pos/accounts/wording'];
        $on = array_map(fn ($url) => $this->posts($this->html($this->owner, $url)), array_combine($urls, $urls));
        config(['ra_phone_layout.match' => '0']);
        foreach ($urls as $url) {
            $expected = $this->posts($this->html($this->owner, $url));
            if ($url === '/pos/phones/moves') {
                $expected[0][] = 'f[units]';
                $expected[0][] = 'f[id]'; // additional GET filter only
                sort($expected[0]);
            }
            $this->assertSame($expected, $on[$url], $url);
        }
    }

    public function test_a_save_with_the_switch_on_stores_what_it_stores_with_the_switch_off(): void
    {
        // The same made-up work in the matched shop and in the other one.
        $n = 0;
        foreach ([[$this->owner, $this->branch], [$this->other, $this->otherBranch]] as [$u, $at]) {
            $shop = (int) $u->ra_shop_id; $from = 10 + 10 * $n++;
            $this->assertSame($shop === $this->shop, OldRepairPages::on($u));
            $this->actingAs($u)->post('/pos/accounts/new', ['name' => 'Test Bank', 'kind' => 'bank'])->assertSessionHasNoErrors();
            // Book in, as the page posts it
            $this->book($u, $at, $from);
            $ids = DB::table('ra_repairs')->where('ra_shop_id', $shop)->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
            // Hand over with a split payment, an extra charge and a note, as the pop-up posts it
            $this->actingAs($u)->postJson('/pos/phones/repairs/handover', ['request_key' => (string) Str::uuid(), 'items' => [['id' => $ids[0], 'charge' => '40.00', 'outcome' => 'repaired'], ['id' => $ids[1], 'charge' => '0.00', 'outcome' => 'not_repaired']], 'receiver' => 'Sam Lee', 'method' => 'customer_collection',
                'checked' => true, 'note' => 'Paid at the counter', 'extra' => '5', 'extra_name' => 'Postage', 'pay' => 'split', 'cash' => '20', 'card' => '25', 'bank' => '', 'bank_account_id' => null, 'back_by' => null, 'expect' => 4500, 'expect_back' => 0])->assertOk();
            // Without the tick that says who is collecting was checked, nothing is handed over.
            $this->actingAs($u)->postJson('/pos/phones/repairs/handover', ['request_key' => (string) Str::uuid(), 'items' => [['id' => $ids[0], 'charge' => '40.00', 'outcome' => 'repaired']], 'receiver' => 'Sam Lee', 'method' => 'customer_collection', 'checked' => false, 'pay' => 'cash', 'expect' => 4000, 'expect_back' => 0])->assertStatus(422);
            // Move, with a grade, a cost, a line of info, a result and a note
            $this->stock($u, $at, $from + 5, 2);
            $this->actingAs($u)->post('/pos/phones/move', ['imeis' => $this->imei($from + 5)."\n".$this->imei($from + 6), 'to' => 'qc', 'technician_id' => '', 'grade' => 'B', 'colour' => '', 'what' => 'Screen', 'cost' => '5', 'info' => 'Boxed', 'result' => 'Passed', 'note' => 'Checked'])->assertSessionHasNoErrors();
            // Leaving the place as the page opens with it moves nothing
            $this->actingAs($u)->post('/pos/phones/move', ['imeis' => $this->imei($from + 5), 'to' => '', 'info' => 'Boxed twice'])->assertSessionHasNoErrors();
            // Settings and the wording of the papers
            $this->actingAs($u)->post('/pos/phones/settings', ['note' => 'yes', 'place' => 'qc', 'return_place' => 'unprocessed', 'pay' => 'bank', 'menu' => 'trade', 'below_cost' => 'no', 'trade_place' => 'qc', 'detail' => 'new', 'exact' => 'yes', 'no_price' => 'tbc', 'parts' => 'yes', 'country' => 'United Kingdom', 'sale_type' => 'Wholesale', 'visit_days' => 21])->assertSessionHasNoErrors();
            $this->actingAs($u)->post('/pos/accounts/wording', ['bank_details' => "Test Bank\n00-00-00", 'payment_note' => 'Use the invoice number', 'invoice_terms' => 'Pay in 7 days', 'receipt_terms' => 'Keep this receipt', 'show_balance' => 1, 'invoice_title' => 'Tax invoice', 'bank_usd' => 'Dollar bank', 'bank_eur' => 'Euro bank',
                'order_to' => '2 Test Road', 'order_terms' => 'Send within 3 days', 'repair_terms' => 'Collect within 30 days', 'seller_words' => 'I own this device'])->assertSessionHasNoErrors();
        }
        $one = $this->saved($this->shop); $two = $this->saved((int) $this->other->ra_shop_id);
        $this->assertSame($two, $one);
        // And it is what was asked for.
        $this->assertSame([['Apple', 'iPhone 10', 'Cracked screen', 4000, 30, 'collected'], ['Apple', 'iPhone 11', 'Cracked screen', 0, 30, 'collected']], $one['repairs']);
        $this->assertSame(['repaired', 'not_repaired'], $one['outcomes']);
        $this->assertSame([[4500, 4500]], $one['sales']);
        $this->assertSame(['qc', 'qc'], $one['units']);
        $this->assertSame(['yes', 'qc', 'unprocessed', 'bank', 'no', 'qc', 'new', 'yes', 'tbc', 'yes', 'United Kingdom', 'Wholesale', 21, 'Tax invoice', 'Collect within 30 days'], $one['rules']);
        $this->assertSame(["Test Bank\n00-00-00", 'Use the invoice number', 'Pay in 7 days', 'Keep this receipt', 1], $one['wording']);
    }

    /** What the saves of the test above left behind, without numbers that differ between two shops. */
    private function saved(int $shop): array
    {
        $rules = PhoneRules::shop($shop);
        $units = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->orderBy('id')->pluck('id');
        return [
            'repairs' => DB::table('ra_repairs')->where('ra_shop_id', $shop)->orderBy('id')->get()->map(fn ($t) => [$t->device_brand, $t->device_model, $t->fault, (int) $t->quote_pence, (int) $t->warranty_days, $t->status])->all(),
            'bookings' => DB::table('ra_phone_repair_bookings')->where('ra_shop_id', $shop)->pluck('note')->all(),
            'outcomes' => DB::table('ra_phone_repairs')->where('ra_shop_id', $shop)->orderBy('ra_repair_id')->pluck('outcome')->all(),
            'handovers' => DB::table('ra_repair_handovers')->where('ra_shop_id', $shop)->orderBy('ra_repair_id')->get()->map(fn ($h) => [(int) $h->amount_due_pence, $h->receiver_name])->all(),
            'sales' => DB::table('ra_sales')->where('ra_shop_id', $shop)->orderBy('id')->get()->map(fn ($s) => [(int) $s->total_pence, (int) $s->paid_pence])->all(),
            'payments' => DB::table('ra_payments')->join('ra_sales', 'ra_sales.id', '=', 'ra_payments.ra_sale_id')->where('ra_sales.ra_shop_id', $shop)->orderBy('ra_payments.id')->get(['ra_payments.method', 'ra_payments.amount_pence'])->map(fn ($p) => [$p->method, (int) $p->amount_pence])->all(),
            'units' => DB::table('ra_serial_units')->where('ra_shop_id', $shop)->orderBy('id')->pluck('status')->all(),
            'events' => DB::table('ra_unit_events')->where('ra_shop_id', $shop)->whereIn('ra_serial_unit_id', $units)->where('kind', '!=', 'stock-in')->orderBy('id')->get()->map(fn ($e) => [$units->search($e->ra_serial_unit_id), $e->kind, $e->was, $e->now, $e->note])->all(),
            'info' => DB::table('ra_unit_details')->whereIn('ra_serial_unit_id', $units)->orderBy('ra_serial_unit_id')->pluck('extra_info')->all(),
            'rules' => [$rules['note'], $rules['place'], $rules['return_place'], $rules['pay'], $rules['below_cost'], $rules['trade_place'], $rules['detail'], $rules['exact'], $rules['no_price'], $rules['parts'], $rules['country'], $rules['sale_type'], (int) $rules['visit_days'], $rules['invoice_title'], $rules['repair_terms']],
            'papers' => array_intersect_key($rules, PhoneRules::WORDS),
            'wording' => array_values((array) DB::table('ra_trade_settings')->where('ra_shop_id', $shop)->first(['bank_details', 'payment_note', 'invoice_terms', 'receipt_terms', 'show_balance'])),
        ];
    }

    public function test_another_trader_shop_keeps_our_words_and_the_pages_stay_closed_to_a_cashier(): void
    {
        $this->book($this->other, $this->otherBranch, 1);
        // The other shop has the phone trader screens, but is not matched to an old POS.
        $this->assertFalse(OldRepairPages::on($this->other));
        foreach (self::PAGES as $url) {
            $text = $this->words($this->html($this->other, $url));
            foreach (self::OLD as $no) $this->assertStringNotContainsString($no, $text, "$url has \"$no\"");
        }
        $this->actingAs($this->other)->get('/pos/phones/repairs/new')->assertSeeInOrder(['<h1>Book in</h1>', 'for="c-q">Customer<', 'for="c-p">Mobile<', 'for="c-n">Note<'], false);
        $this->actingAs($this->other)->get('/pos/phones/move')->assertSeeInOrder(['<h1>Move phones</h1>', 'Where to', 'Leave them where they are', 'Grade and colour', 'Move phones'], false);
        $this->actingAs($this->other)->get('/pos/phones/settings')->assertSeeInOrder(['<h1>Phone settings</h1>', 'Note on a bulk sale', 'New stock goes to']);

        // In the matched shop: a cashier opens none of them, and a manager still can't open the owner's settings or change the wording.
        $cashier = $this->person('cat', 'cashier', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse(OldRepairPages::on($cashier));
        foreach (self::PAGES as $url) $this->actingAs($cashier)->get($url)->assertForbidden();
        $manager = $this->person('mia', 'manager', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue(OldRepairPages::on($manager));
        $this->actingAs($manager)->get('/pos/phones/settings')->assertForbidden();
        $this->actingAs($manager)->post('/pos/accounts/wording', ['bank_details' => 'Mine'])->assertForbidden();
        $page = $this->html($manager, '/pos/accounts/wording');
        $this->inOrder(['Notes & Terms', 'PDF sales terms', 'Bank Account Details', 'BANK ACCOUNT DETAILS GBP', 'Only the owner can change this.'], $this->words($page));
        $this->assertStringNotContainsString('Save Settings', $page);
        $this->assertStringNotContainsString('name="logo"', $page);
        $this->actingAs($manager)->get('/pos/phones/repairs/new')->assertOk()->assertSee('<h1>Create New Shop Repair</h1>', false);
    }
}
