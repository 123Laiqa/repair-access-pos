<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentPro\EvaVoice;
use App\Services\MyEmail\{MailSort, MyEmail};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Mail};
use Tests\TestCase;

/** The email helper with made-up emails: sorting, Eva's reading and drafting, and a Send that only the person can press. */
class RaMyEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $a; private User $mate;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); Mail::fake();
        $this->a = $this->person('owner', 'owner'); $this->mate = $this->person('mate', 'manager', (int) $this->a->ra_shop_id); $all = (string) $this->a->ra_shop_id;
        config(['ra_agent_pro.enabled' => true, 'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => $all, 'ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => $all, 'ra_eva_hands.shops' => $all, 'ra_my_email.shops' => $all]);
    }

    private function person(string $n, string $role, ?int $shop = null): User
    {
        $shop ??= RaShop::create(['name' => "Sample $n", 'slug' => "me-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::forceCreate(['name' => "Sample $n", 'email' => "$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function eva(array $d) { return $this->actingAs($this->a)->postJson('/pos/my-emails/eva', $d); }

    public function test_off_by_default_and_not_for_other_staff(): void
    {
        $this->assertSame('0', (string) (require base_path('config/ra_my_email.php'))['shops']);
        $this->actingAs($this->person('till', 'cashier', (int) $this->a->ra_shop_id))->get('/pos/my-emails')->assertNotFound();
        config(['ra_my_email.shops' => '0']);
        $this->actingAs($this->a)->get('/pos/my-emails')->assertNotFound(); $this->eva(['do' => 'list'])->assertNotFound();
        $this->assertStringNotContainsString('"emails"', json_encode(EvaVoice::setup($this->a, 'x', 'live')));
    }

    public function test_the_sort_says_why_an_email_matters(): void
    {
        foreach ([['Screen', 'It stopped working again, I want a refund', 'Unhappy customer'], ['Invoice', 'Payment due tomorrow', 'Money to pay'], ['Hi', 'Can I bring it in on Saturday?', 'Booking to answer'], ['Hi', 'How much is a new battery?', 'Asks you something'],
            ['Order', 'Your screens are delayed', 'Delivery problem'], ['Alert', 'Confirm your bank card today', 'Could be a trick'], ['Thanks', 'Five stars', null], ['Cases', 'Can you resist? Unsubscribe here', null]] as [$s, $b, $why]) $this->assertSame($why, MailSort::why($s, $b), $b);
    }

    public function test_made_up_emails_are_each_persons_own_and_sending_goes_nowhere(): void
    {
        $this->actingAs($this->a)->get('/pos/my-emails')->assertOk()->assertSee('Not open yet');
        $this->post('/pos/my-emails/samples')->assertRedirect(); $this->post('/pos/my-emails/samples'); $this->assertDatabaseCount('ra_my_emails', 7); // not doubled
        $this->get('/pos/my-emails')->assertOk()->assertSeeInOrder(['made-up emails for trying it out', 'Needs you (5)', 'Unhappy customer', 'Can wait (2)', 'New cases for spring']);
        $id = (int) DB::table('ra_my_emails')->where('from_name', 'Sam Sample')->value('id');
        $this->get("/pos/my-emails/$id")->assertOk()->assertSee('goes nowhere'); $this->assertNotNull(DB::table('ra_my_emails')->where('id', $id)->value('read_at'));
        $this->actingAs($this->mate)->get("/pos/my-emails/$id")->assertNotFound(); $this->post("/pos/my-emails/$id/send", ['reply' => 'x'])->assertNotFound(); $this->get('/pos/my-emails')->assertDontSee('Sam Sample');
        $this->actingAs($this->a)->post("/pos/my-emails/$id/send", ['reply' => ''])->assertSessionHasErrors('reply');
        $this->post("/pos/my-emails/$id/send", ['reply' => 'Come in tomorrow, Sam.'])->assertRedirect(); $this->post("/pos/my-emails/$id/send", ['reply' => 'Twice'])->assertNotFound();
        $this->assertDatabaseHas('ra_my_emails', ['id' => $id, 'reply' => 'Come in tomorrow, Sam.']); $this->get('/pos/my-emails')->assertSee('Needs you (4)')->assertSee('Answered');
        Mail::assertNothingOutgoing(); Http::assertNothingSent();
        $this->post('/pos/my-emails/samples', ['off' => 1]); $this->assertDatabaseCount('ra_my_emails', 0);
    }

    public function test_eva_reads_and_drafts_made_up_emails_and_has_no_way_to_send(): void
    {
        MyEmail::samples($this->a);
        $setup = json_encode(EvaVoice::setup($this->a, 'x', 'live')); $this->assertStringContainsString('"emails"', $setup); $this->assertStringContainsString('Helping with their emails', $setup); $this->assertStringNotContainsString('Sam Sample', $setup);
        $list = $this->eva(['do' => 'list'])->assertOk()->json('emails'); $this->assertCount(7, $list); $this->assertSame('Unhappy customer', $list[0]['needs_them']); $id = $list[0]['id'];
        $this->eva(['do' => 'read', 'id' => $id])->assertOk()->assertJsonPath('from', 'Sam Sample')->assertJsonPath('draft', null);
        $this->eva(['do' => 'draft', 'id' => $id, 'reply' => 'Hi Sam, sorry about that.'])->assertOk()->assertJsonPath('url', "/pos/my-emails/$id");
        $this->get("/pos/my-emails/$id")->assertSee('Hi Sam, sorry about that.'); $this->assertNull(DB::table('ra_my_emails')->where('id', $id)->value('sent_at'));
        $this->eva(['do' => 'send', 'id' => $id])->assertUnprocessable();
        $hit = (bool) array_filter(config('ra_eva_hands.person_only'), fn ($x) => preg_match('#^'.$x.'$#', "/pos/my-emails/$id/send")); $this->assertTrue($hit);
        // A real email is never given to her while she is on the free plan, and the POS can't answer one.
        DB::table('ra_my_emails')->where('id', $id)->update(['sample' => false]);
        $this->eva(['do' => 'read', 'id' => $id])->assertNotFound(); $this->assertCount(6, $this->eva(['do' => 'list'])->json('emails')); $this->post("/pos/my-emails/$id/send", ['reply' => 'x'])->assertNotFound();
    }
}
