<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentPro\{EvaChats, EvaHands, EvaShopNotes, EvaVoice};
use App\Services\Hosting\RaHostingDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\Support\FakeCpanel;
use Tests\TestCase;

/** What Eva learns in one shop: only that shop hears it, and a private copy goes to that shop's own hosting. */
class RaEvaShopNotesTest extends TestCase
{
    use RefreshDatabase;

    private User $a; private User $b; private FakeCpanel $cp;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->a = $this->person('alpha'); $this->b = $this->person('beta');
        $all = $this->a->ra_shop_id.','.$this->b->ra_shop_id;
        config(['ra_agent_pro.enabled' => true, 'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => $all, 'ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => $all, 'ra_eva_hands.shops' => $all, 'ra_eva_shop_notes.shops' => $all]);
        $this->cp = new FakeCpanel;
    }

    private function person(string $n, string $role = 'owner', ?int $shop = null): User
    {
        $shop ??= RaShop::create(['name' => "Sample $n", 'slug' => "notes-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::forceCreate(['name' => "Sample $n", 'email' => "$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function site(User $u, string $host): void
    {
        DB::table('ra_frontend_sites')->insert(['host' => $host, 'slug' => str_replace('.', '-', $host), 'ra_shop_id' => $u->ra_shop_id, 'secret' => 'x', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function say(User $u, array $d) { return $this->actingAs($u)->postJson('/pos/eva/remembers', $d); }

    public function test_off_by_default_and_absent_everywhere(): void
    {
        $this->assertSame('0', (string) (require base_path('config/ra_eva_shop_notes.php'))['shops']);
        config(['ra_eva_shop_notes.shops' => '0']);
        $this->actingAs($this->a)->get('/pos/eva/remembers')->assertNotFound();
        $this->say($this->a, ['do' => 'list'])->assertNotFound();
        $this->actingAs($this->a)->get('/pos')->assertDontSee('What Eva remembers');
        $this->assertStringNotContainsString('shop_notes', json_encode(EvaVoice::setup($this->a, 'x', 'live')));
        $this->site($this->a, 'pos.alpha.example.test'); $this->cp->account('alpha', '', ['alpha.example.test' => 'main']);
        $this->assertSame(0, EvaShopNotes::copy($this->cp)); $this->assertSame([], $this->cp->writes);
    }

    public function test_a_note_is_heard_only_in_its_own_shop_and_only_owner_and_manager_teach(): void
    {
        $id = $this->say($this->a, ['do' => 'add', 'text' => 'Say display, not screen.'])->assertOk()->json('notes.0.id');
        $this->say($this->a, ['do' => 'add', 'text' => 'say display,  not screen.'])->assertOk()->assertJsonCount(1, 'notes'); // said twice, kept once
        $one = json_encode(EvaVoice::setup($this->a, 'x', 'live')); $two = json_encode(EvaVoice::setup($this->b, 'x', 'live'));
        $this->assertStringContainsString('- Say display, not screen.', $one); $this->assertStringContainsString('"shop_notes"', $one);
        $this->assertStringNotContainsString('Say display, not screen.', $two); $this->assertStringContainsString('Nothing yet.', $two);
        $this->say($this->b, ['do' => 'forget', 'id' => $id])->assertNotFound(); $this->assertDatabaseHas('ra_eva_shop_notes', ['id' => $id]);
        $this->actingAs($this->b)->get('/pos/eva/remembers')->assertOk()->assertDontSee('Say display');
        $this->actingAs($this->a)->get('/pos/eva/remembers')->assertOk()->assertSee('Say display, not screen.')->assertSee('go to Google');
        foreach (['cashier', 'technician'] as $role) {
            $p = $this->person($role, $role, (int) $this->a->ra_shop_id);
            $this->say($p, ['do' => 'list'])->assertNotFound(); $this->assertStringNotContainsString('shop_notes', json_encode(EvaVoice::setup($p, 'x', 'live')));
        }
        $this->say($this->a, ['do' => 'forget', 'id' => $id])->assertOk(); $this->assertDatabaseCount('ra_eva_shop_notes', 0);
    }

    public function test_private_details_long_notes_and_too_many_are_refused(): void
    {
        foreach (['Call the customer on 07123 456789', 'Write to someone@example.test', 'The password is sunshine9', str_repeat('long words ', 60), ''] as $bad) $this->say($this->a, ['do' => 'add', 'text' => $bad])->assertUnprocessable();
        config(['ra_eva_shop_notes.max' => 1]);
        $this->say($this->a, ['do' => 'add', 'text' => 'We close at two on Fridays.'])->assertOk();
        $this->say($this->a, ['do' => 'add', 'text' => 'Ask for the passcode at booking.'])->assertUnprocessable();
        $this->assertDatabaseCount('ra_eva_shop_notes', 1);
    }

    public function test_the_copy_goes_to_the_shops_own_hosting_outside_its_websites_and_only_when_something_changed(): void
    {
        $this->site($this->a, 'pos.alpha.example.test'); $this->site($this->a, 'testweb.alpha.example.test');
        $this->cp->account('alpha', '', ['alpha.example.test' => 'main']); $this->cp->account('beta', '', ['beta.example.test' => 'main']);
        $this->say($this->a, ['do' => 'add', 'text' => 'We close at two on Fridays.']);
        $this->assertSame(1, EvaShopNotes::copy($this->cp));
        $dir = '/home/alpha/repair-agent-eva/notes-alpha';
        $this->assertStringContainsString('We close at two on Fridays.', $this->cp->files[$dir]['what-this-shop-taught-eva.md']);
        foreach ($this->cp->writes as $w) $this->assertStringStartsWith($dir.'/', $w); // nothing in public_html, nothing for the shop without a site
        $n = count($this->cp->writes); $this->assertSame(0, EvaShopNotes::copy($this->cp)); $this->assertCount($n, $this->cp->writes);
        $this->say($this->a, ['do' => 'add', 'text' => 'Offer a case with every screen.']); $this->assertSame(1, EvaShopNotes::copy($this->cp));
        $this->assertStringContainsString('Offer a case', $this->cp->files[$dir]['what-this-shop-taught-eva.md']);
        $this->actingAs($this->a)->get('/pos/eva/remembers')->assertSee('A copy is in your own website hosting');
        $this->actingAs($this->b)->get('/pos/eva/remembers')->assertSee('once it is connected');
    }

    public function test_eva_may_open_and_use_her_own_page(): void
    {
        $hit = fn (string $list) => (bool) array_filter(config("ra_eva_hands.$list"), fn ($x) => preg_match('#^'.$x.'$#', '/pos/eva/remembers'));
        $this->assertSame([false, true], [$hit('person_only'), $hit('routine')]);
    }

    public function test_our_own_hosting_and_a_shop_spread_over_two_accounts_are_left_alone(): void
    {
        config(['ra_hosting_setup.own_cpanel_users' => ['ours']]);
        $this->cp->account('ours', '', ['alpha.example.test' => 'main']); $this->site($this->a, 'pos.alpha.example.test');
        $this->cp->account('one', '', ['one.example.test' => 'main']); $this->cp->account('two', '', ['two.example.test' => 'main']);
        $this->site($this->b, 'one.example.test'); $this->site($this->b, 'two.example.test');
        $this->assertSame(0, EvaShopNotes::copy($this->cp)); $this->assertSame([], $this->cp->writes);
        $this->assertSame(2, DB::table('ra_eva_shop_folders')->where('problem', 'not_connected')->count());
    }

    private function lines(User $u, string $call, array $lines)
    {
        return $this->actingAs($u)->postJson('/pos/eva/words', ['call' => $call, 'lines' => array_map(fn ($l) => ['n' => $l[0], 'who' => $l[1], 'text' => $l[2]], $lines)]);
    }

    public function test_calls_go_to_the_shops_own_folder_and_leave_the_pos(): void
    {
        $this->assertSame('0', (string) (require base_path('config/ra_eva_shop_notes.php'))['chats']);
        $call = '11111111-2222-4333-8444-555555555555';
        $this->assertNull(EvaChats::open($this->a, $call, 60)); $this->lines($this->a, $call, [[0, 'me', 'Hello']])->assertNotFound();
        config(['ra_eva_shop_notes.chats' => (string) $this->a->ra_shop_id]);
        $this->assertNull(EvaChats::open($this->b, $call, 60)); $this->assertSame('/pos/eva/words', EvaChats::open($this->a, $call, 60));
        $this->travelTo('2027-07-01 09:30:00');
        $this->assertSame('/pos/eva/words', EvaChats::open($this->a, $call, 60));
        $mate = $this->person('mate', 'manager', (int) $this->a->ra_shop_id);
        foreach ([$mate, $this->b] as $no) $this->lines($no, $call, [[0, 'me', 'Not mine']])->assertNotFound();
        $this->lines($this->a, $call, [[1, 'eva', 'It is £45.'], [0, 'me', 'How much is a battery? سلام']])->assertOk();
        $this->lines($this->a, $call, [[1, 'eva', 'It is £45.'], [2, 'me', 'Card 4242 4242 4242 4242, the passcode is 9931, IMEI 490154203237518']])->assertOk(); // sent again: kept once
        $this->assertDatabaseCount('ra_eva_words', 3);
        $this->site($this->a, 'pos.alpha.example.test'); $this->cp->account('alpha', '', ['alpha.example.test' => 'main']);
        $this->assertSame(0, EvaChats::copy($this->cp)); // still talking
        $this->travel(6)->minutes(); $this->assertSame(1, EvaChats::copy($this->cp));
        $dir = '/home/alpha/repair-agent-eva/notes-alpha/chats/2027-07'; $file = $this->cp->files[$dir]['2027-07-01-1030-call-11111111.txt'];
        $this->assertStringContainsString("Thursday 1 July 2027, 10:30 AM\n\nSample alpha: How much is a battery? سلام\n\nEva: It is £45.", $file);
        $this->assertStringContainsString('Card [card number left out], the passcode is [left out] IMEI 490154203237518', $file);
        $this->assertTrue($this->cp->private['/home/alpha/repair-agent-eva']);
        $this->assertDatabaseCount('ra_eva_words', 0); $this->assertSame(0, EvaChats::copy($this->cp));
        $this->lines($this->a, $call, [[3, 'me', 'Bye']])->assertOk(); $this->travel(6)->minutes(); $this->assertSame(1, EvaChats::copy($this->cp));
        $this->assertSame($file, $this->cp->files[$dir]['2027-07-01-1030-call-11111111.txt']); $this->assertCount(2, $this->cp->files[$dir]); // late words never replace the call
        foreach ($this->cp->writes as $w) $this->assertStringStartsWith('/home/alpha/repair-agent-eva/', $w);
        $this->actingAs($this->a)->get('/pos/eva/remembers')->assertSee('folder called chats');
        $this->actingAs($this->b)->get('/pos/eva/remembers')->assertDontSee('folder called chats');
    }

    public function test_typed_chats_are_copied_whole_for_that_shop_only_and_words_wait_when_the_hosting_fails(): void
    {
        config(['ra_eva_shop_notes.chats' => (string) $this->a->ra_shop_id]);
        $this->travelTo('2027-07-01 23:30:00'); // 12:30 AM on the 2nd in the UK
        $say = function (User $u, string $sender, string $body) {
            $t = DB::table('ra_support_chat_threads')->where('ra_shop_id', $u->ra_shop_id)->value('id') ?? DB::table('ra_support_chat_threads')->insertGetId(['ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_support_chat_messages')->insert(['thread_id' => $t, 'sender' => $sender, 'user_id' => $sender === 'shop' ? $u->id : null, 'body' => $body, 'created_at' => now()]);
            return $t;
        };
        $t = $say($this->a, 'shop', 'Show me iPhone prices'); $say($this->a, 'system', 'Here they are.'); $say($this->b, 'shop', 'Other shop');
        $this->assertSame(0, EvaChats::copy($this->cp)); $this->assertSame('not_connected', EvaChats::state((int) $this->a->ra_shop_id)->problem);
        $this->site($this->a, 'pos.alpha.example.test'); $this->cp->account('alpha', '', ['alpha.example.test' => 'main']); $this->travel(1)->minutes(); DB::table('ra_eva_chat_copies')->update(['tried_at' => now()->subDays(2)]);
        $this->assertSame(1, EvaChats::copy($this->cp)); $f = fn () => $this->cp->files['/home/alpha/repair-agent-eva/notes-alpha/chats/2027-07']["2027-07-02-typed-chat-$t.txt"];
        $this->assertStringContainsString("12:30 AM Sample alpha: Show me iPhone prices\n\n12:30 AM Repair Agent: Here they are.", $f()); $this->assertStringNotContainsString('Other shop', $f());
        $this->assertSame(0, EvaChats::copy($this->cp)); $say($this->a, 'shop', 'Thanks'); $this->assertSame(1, EvaChats::copy($this->cp));
        $this->assertStringContainsString('Show me', $f()); $this->assertStringContainsString('Thanks', $f()); $this->assertDatabaseCount('ra_support_chat_messages', 4);
        $call = '11111111-2222-4333-8444-666666666666'; EvaChats::open($this->a, $call, 60); $this->lines($this->a, $call, [[0, 'me', 'Keep me']])->assertOk(); $this->travel(6)->minutes();
        $bad = $this->createMock(\App\Services\Hosting\RaCpanelProvisioner::class); $bad->method('findDomain')->willThrowException(new \RuntimeException('down'));
        $this->assertSame(0, EvaChats::copy($bad)); $this->assertDatabaseCount('ra_eva_words', 1); $this->assertSame(1, EvaChats::copy($this->cp));
    }

    public function test_the_screen_says_what_is_kept(): void
    {
        $old = 'The words are not saved.';
        config(['ra_eva_shop_notes.chats' => (string) $this->a->ra_shop_id]);
        $this->actingAs($this->b)->get('/pos/agent')->assertOk()->assertSee($old);
        $this->actingAs($this->a)->get('/pos/agent')->assertOk()->assertDontSee($old)->assertSee("own hosting. ");
        $this->actingAs($this->a)->get('/pos/eva?window=1')->assertRedirect(route('ra.agent'));
    }
}
