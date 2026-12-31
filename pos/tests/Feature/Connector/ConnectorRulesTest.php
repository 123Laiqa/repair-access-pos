<?php

namespace Tests\Feature\Connector;

use App\Services\AgentPro\HandsRules;
use App\Services\Connector\{Links, Page, Requests, Runner, Tools};
use App\Services\Mobile\RaMobileStaff;
use Illuminate\Support\Facades\DB;

/** The four rules, and that nothing is ever saved twice, late, changed, or by the wrong person. */
class ConnectorRulesTest extends ConnectorCase
{
    private function customerForm(string $key, int $id, array $boxes, array $more = []): array
    {
        return $this->tool($key, 'prepare_customer', ['customer_id' => $id] + $boxes + $more);
    }

    public function test_rule_one_looking_and_previews_need_no_question(): void
    {
        $this->model('Apple', 'iPhone 13', ['LCD screen' => '89.99']); $key = $this->key($this->owner);
        $this->assertSame('£89.99', $this->tool($key, 'look_up_prices', ['words' => 'iPhone 13'])['repairs'][0]['price']);
        $r = $this->tool($key, 'prepare_pos_job', ['job' => 'POST /pos/checkout/amount-due', 'boxes' => ['branch_id' => $this->a->id, 'items' => []]]);
        $this->assertNotSame('waiting', $r['status'] ?? null, json_encode($r)); $this->assertSame(0, DB::table('ra_connector_requests')->where('status', 'waiting')->count());
        // One price in a price sheet goes ahead for Eva, who hears it. Here it is asked first.
        $this->assertSame(HandsRules::NONE, HandsRules::group('POST', '/pos/grids/repairs/cell'));
        $this->assertSame(HandsRules::CHAT, Requests::needs($this->owner, 'POST', '/pos/grids/repairs/cell'));
        foreach (config('ra_eva_hands.one_price') as $p) $this->assertTrue((bool) array_filter(config('ra_eva_hands.routine'), fn ($r) => $r === $p), $p);
    }

    public function test_rule_two_a_yes_in_the_chat_saves_once_and_only_what_was_said(): void
    {
        $this->switches($this->shop, true, true); $id = $this->customer('Maya Sample'); $key = $this->key($this->owner);
        $r = $this->customerForm($key, $id, ['phone' => '07000 111111']);
        $this->assertSame('yes_in_chat', $r['needs'], json_encode($r)); $this->assertSame(['box' => 'Telephone', 'now' => '07000 111111', 'was' => '07000 000000'], $r['with'][0]);
        $phone = fn () => DB::table('ra_customers')->where('id', $id)->value('phone');
        $this->assertSame('07000 000000', $phone());
        // Changed boxes slipped into the second step do nothing; no and an empty answer do not save.
        $this->assertTrue($this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => ' '])['_wrong']);
        $no = $this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'no, wait']);
        $this->assertSame('declined', $no['status']); $this->assertSame('07000 000000', $phone());
        $r = $this->customerForm($key, $id, ['phone' => '07000 111111']);
        $ok = $this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes', 'boxes' => ['phone' => '07000 999999']]);
        $this->assertSame('done', $ok['status'], json_encode($ok)); $this->assertSame('07000 111111', $phone());
        // Used again: the same answer, no second save.
        DB::table('ra_customers')->where('id', $id)->update(['phone' => 'x']);
        $this->assertSame('done', $this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes'])['status']); $this->assertSame('x', $phone());
        // Late.
        $r = $this->customerForm($key, $id, ['phone' => '07000 222222']);
        $this->travel(31)->minutes();
        $this->assertSame('expired', $this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes'])['status']); $this->assertSame('x', $phone());
    }

    public function test_a_repeated_request_never_saves_twice(): void
    {
        $this->switches($this->shop, true, true); $key = $this->key($this->owner);
        $one = $this->tool($key, 'prepare_customer', ['name' => 'Twice Sample', 'phone' => '07000 333333']);
        $two = $this->tool($key, 'prepare_customer', ['name' => 'Twice Sample', 'phone' => '07000 333333']);
        $this->assertSame($one['reference'], $two['reference']);
        $this->assertSame('done', $this->tool($key, 'confirm_request', ['reference' => $one['reference'], 'words' => 'yes'])['status']);
        $three = $this->tool($key, 'prepare_customer', ['name' => 'Twice Sample', 'phone' => '07000 333333']);
        $this->assertSame([$one['reference'], 'done'], [$three['reference'], $three['status']]);
        $this->assertSame(1, DB::table('ra_customers')->where('name', 'Twice Sample')->count());
        // Another chat that lost its place (a new connection of the same person) finds it too.
        $this->assertSame('done', $this->tool($this->key($this->owner), 'prepare_customer', ['name' => 'Twice Sample', 'phone' => '07000 333333'])['status']);
        // The person really wants two.
        $four = $this->tool($key, 'prepare_customer', ['name' => 'Twice Sample', 'phone' => '07000 333333', 'second_one' => true]);
        $this->assertSame('waiting', $four['status']);
    }

    public function test_rule_three_only_the_same_persons_tap_does_it_and_only_once(): void
    {
        $id = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Gone Sample', 'created_at' => now(), 'updated_at' => now()]);
        $key = $this->key($this->manager);
        // Anything the shared file does not list waits, and so does anything that deletes.
        foreach (['/pos/expenses', '/pos/a-page-made-next-year', '/pos/repairs/1/status', '/pos/stock-counts/1/lines', '/pos/refunds/1/complete'] as $p) $this->assertSame(HandsRules::TAP, Requests::needs($this->manager, 'POST', $p), $p);
        $this->assertSame(HandsRules::TAP, Requests::needs($this->manager, 'DELETE', "/pos/customers/$id"));
        // A tick that messages the customer turns an everyday save into one for the tap, in the form, in a list, or hidden in the address.
        $this->assertSame(HandsRules::CHAT, Requests::needs($this->manager, 'POST', '/pos/repairs/fast/new', ['booking_email_receipt' => '0']));
        foreach ([['booking_email_receipt' => '1'], ['a' => [['marketing_opt_in' => 'yes']]], ['repair_status_consent' => ['email']]] as $f) $this->assertSame(HandsRules::TAP, Requests::needs($this->manager, 'POST', '/pos/repairs/fast/new', $f));
        $this->assertSame(HandsRules::TAP, Requests::needs($this->manager, 'POST', '/pos/customers?marketing_opt_in=1'));

        $r = $this->tool($key, 'prepare_pos_job', ['job' => "PATCH /pos/customers/$id?marketing_opt_in=1", 'boxes' => ['name' => 'New Sample']]);
        $this->assertSame('tap', $r['needs'], json_encode($r)); $this->assertContains('marketing opt in', array_column($r['with'], 'box'));
        $name = fn () => DB::table('ra_customers')->where('id', $id)->value('name');
        $said = $this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes, always allow']);
        $this->assertTrue($said['_wrong']); $this->assertSame('Gone Sample', $name());
        // Not the owner, not a colleague, not another shop: the card is this person's own.
        foreach ([$this->owner, $this->till, $this->other] as $u) $this->tap($u, $r['reference'])->assertNotFound();
        $this->assertSame('Gone Sample', $name());
        $this->tap($this->manager, $r['reference'])->assertRedirect(); $this->assertSame('New Sample', $name());
        DB::table('ra_customers')->where('id', $id)->update(['name' => 'Later Sample']);
        $this->tap($this->manager, $r['reference']); $this->assertSame('Later Sample', $name());

        // Said no, and too late.
        $r = $this->tool($key, 'prepare_pos_job', ['job' => "PATCH /pos/customers/$id", 'boxes' => ['name' => 'No Sample', 'marketing_opt_in' => '1']]);
        $this->tap($this->manager, $r['reference'], false); $this->tap($this->manager, $r['reference']);
        $this->assertSame('declined', $this->tool($key, 'check_request', ['reference' => $r['reference']])['status']); $this->assertSame('Later Sample', $name());
        $r = $this->tool($key, 'prepare_pos_job', ['job' => "PATCH /pos/customers/$id", 'boxes' => ['name' => 'Late Sample', 'marketing_opt_in' => '1']]);
        $this->travel(31)->minutes(); $this->tap($this->manager, $r['reference']); $this->assertSame('Later Sample', $name());
    }

    public function test_rule_four_is_never_done_or_even_opened(): void
    {
        $id = $this->customer('Erase Sample'); $key = $this->key($this->owner); $this->switches($this->shop, true, true);
        foreach (["POST /pos/customers/$id/erase", 'POST /pos/my-pin', 'POST /pos/settings/stripe', 'POST /pos/connected-apps/switch', 'POST /pos/connected-apps/yes/AAAA-BBBB', 'POST /pos/connected-apps/allow', 'POST /pos/live-support/share', 'POST /pos/stock-drafts/drive/key'] as $job) {
            $r = $this->tool($key, 'prepare_pos_job', ['job' => $job, 'boxes' => ['a' => 'b']]);
            $this->assertTrue($r['_wrong'], $job.json_encode($r));
        }
        $this->assertSame(0, DB::table('ra_connector_requests')->count());
        foreach (['/pos/connected-apps', '/pos/logins', '/pos/connected-apps/waiting', '/login', '/admin', '/pos/../admin', '/pos/%63onnected-apps', '//evil.example.test/pos', 'https://evil.example.test/pos/customers'] as $p) $this->assertTrue($this->tool($key, 'open_pos_page', ['address' => $p])['_wrong'], $p);
        $this->assertSame(1, DB::table('ra_customers')->where('id', $id)->count());
        // A box with a password or a key in its name is never filled in.
        $this->assertTrue($this->tool($key, 'prepare_pos_job', ['job' => 'PATCH /pos/customers/'.$id, 'boxes' => ['name' => 'x', 'portal_password' => 'y']])['_wrong']);
    }

    /** "_method" would let a yes in the chat for one save run another. */
    public function test_one_kind_of_save_cannot_dress_up_as_another(): void
    {
        $this->switches($this->shop, true, true); $id = $this->customer('Keep Sample'); $key = $this->key($this->owner);
        $this->assertSame("/pos/customers?q=1", Runner::plain('/pos/customers?_method=DELETE&q=1&_token=x'));
        $r = $this->tool($key, 'prepare_pos_job', ['job' => 'POST /pos/customers?_method=DELETE', 'boxes' => ['name' => 'Plain Sample', '_method' => 'DELETE', 'nested' => ['_method' => 'DELETE']]]);
        $r = $this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes']);
        $this->assertSame('done', $r['status'], json_encode($r)); $this->assertSame(2, DB::table('ra_customers')->count());
        $this->assertNotNull(DB::table('ra_customers')->where('id', $id)->first());
    }

    /** The rules may tighten between the question and the yes. */
    public function test_a_yes_does_not_outlive_the_rule_it_was_given_under(): void
    {
        $this->switches($this->shop, true, true); $id = $this->customer('Rule Sample'); $key = $this->key($this->owner);
        $r = $this->customerForm($key, $id, ['notes' => 'hello']);
        config(['ra_eva_hands.everyday' => []]);
        $this->assertTrue($this->tool($key, 'confirm_request', ['reference' => $r['reference'], 'words' => 'yes'])['_wrong']);
        $this->assertNotSame('hello', DB::table('ra_customers')->where('id', $id)->value('notes'));
    }

    /** Eva's rules run in her browser part, these on the server. Both read one file, and here every save in the POS is put to both. */
    public function test_eva_and_the_connector_sort_every_save_the_same_way(): void
    {
        $js = file_get_contents(public_path('js/ra-eva-hands.js'));
        $this->assertSame(Page::SECRET, preg_match('~^const SECRET = (/.+/i);$~m', $js, $m) ? $m[1] : null);
        if (!trim((string) shell_exec('command -v node 2>/dev/null'))) $this->markTestSkipped('No node here.');
        $asks = [];
        foreach (app('router')->getRoutes()->getRoutes() as $r) foreach (array_diff($r->methods(), ['GET', 'HEAD', 'OPTIONS']) as $m) if (str_starts_with($r->uri(), 'pos/')) foreach (['', 'booking_email_receipt=1'] as $body) $asks[] = [$m, '/'.preg_replace('/\{[^}]+\}/', '1', $r->uri()), $body];
        $this->assertGreaterThan(1800, count($asks));
        // Her own functions, lifted out of her file and asked about each save.
        $cut = function (string $from, string $to) use ($js) { $a = strpos($js, $from); $b = strpos($js, $to, (int) $a); $this->assertNotFalse($a); $this->assertNotFalse($b); return substr($js, $a, $b - $a); };
        $run = "const location={origin:'http://x.test'},performance={now:()=>1},o={...".json_encode(['routine' => config('ra_eva_hands.routine'), 'spoken' => config('ra_eva_hands.spoken'), 'everyday' => config('ra_eva_hands.everyday'), 'tells' => config('ra_eva_hands.tells_customer'), 'handsOff' => config('ra_eva_hands.person_only')]).",on:{card(){},did(){}}};let held=null,said='',pass=null,refused=null,moved=0,agreed='',writes=[],flying=0,name='',ask='',alive=true;const private_=()=>false,label=()=>'';\n"
            .$cut('  const match = ', "\n")."\n".$cut('  const on_ = ', "  let ask = ''")."\nconst out=[];for(const [m,p,b] of ".json_encode($asks)."){held=null;said='';let went=0;hold('http://x.test'+p,m,'',()=>{went=1;return {ok:true}},()=>{},null,b);out.push(said==='off'?'person':went?'none':held.voice?'chat':'tap');}console.log(JSON.stringify(out));";
        $f = tempnam(sys_get_temp_dir(), 'eva').'.cjs'; file_put_contents($f, $run);
        $hers = json_decode((string) shell_exec('node '.escapeshellarg($f).' 2>&1'), true); unlink($f);
        $this->assertIsArray($hers);
        $ours = array_map(function ($a) { parse_str($a[2], $f); return HandsRules::group($a[0], $a[1], $f); }, $asks);
        foreach ($asks as $i => $a) $this->assertSame($hers[$i], $ours[$i], implode(' ', $a));
        foreach (['none', 'chat', 'tap', 'person'] as $g) $this->assertContains($g, $ours);
    }

    public function test_tools_are_described_the_way_claude_asks(): void
    {
        $all = Tools::all(); $this->assertCount(19, $all);
        foreach ($all as $t) {
            $this->assertMatchesRegularExpression('/^[a-z_]{3,64}$/', $t['name']); $this->assertNotEmpty($t['title']); $this->assertNotEmpty($t['description']);
            $look = !str_starts_with($t['name'], 'prepare_') && !in_array($t['name'], ['confirm_request', 'cancel_request', 'switch_branch'], true);
            $this->assertSame($look, $t['annotations']['readOnlyHint'], $t['name']);
        }
        $this->assertTrue(collect($all)->firstWhere('name', 'confirm_request')['annotations']['destructiveHint']);
        $this->assertLessThan(24000, strlen(json_encode($all)));
    }
}
