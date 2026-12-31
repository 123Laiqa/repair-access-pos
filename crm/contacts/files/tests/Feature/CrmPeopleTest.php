<?php

namespace Tests\Feature;

use App\Models\{AuditLog, Client, Contact, OtherEmail, PosInstallation, PosLogin, PosLoginShop, PosMapping, Ticket, User};
use App\Services\SupportWho;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

/** Several emails, POS logins and who is contacting support. Sample data only. Run inside a copy of the CRM, or the stand-in (crm/contacts/standin). */
class CrmPeopleTest extends TestCase
{
    use RefreshDatabase;

    private PosInstallation $inst;
    private User $boss;
    private Client $a;
    private Client $b;
    private int $clock = 1000;

    protected function setUp(): void
    {
        parent::setUp();
        config(['crm.mfa.paused' => true, 'crm_people.emails' => true, 'crm_people.pos_logins' => true, 'crm_people.who' => true, 'crm_people.managers' => 'limited']);
        $this->inst = PosInstallation::create(['key' => 'sample-pos', 'name' => 'Sample', 'shared_secret' => 'sample-secret', 'active' => true]);
        $this->boss = $this->staff('owner');
        $this->a = Client::create(['legal_name' => 'Sample Shop A', 'status' => 'active', 'timezone' => 'Europe/London']);
        $this->b = Client::create(['legal_name' => 'Sample Shop B', 'status' => 'active', 'timezone' => 'Europe/London']);
    }

    private function staff(string $role): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => $role.'@office.test', 'password' => 'sample-password-1', 'status' => 'active']); $u->roleRows()->create(['role' => $role]);
        return $u->fresh();
    }

    private function link(Client $c, int $shop): void { PosMapping::create(['client_id' => $c->id, 'pos_installation_id' => $this->inst->id, 'pos_shop_id' => $shop, 'portal_enabled' => false]); }

    private function login(int $id, string $name, string $email, string $level = 'staff', array $more = []): array
    {
        return $more + ['id' => $id, 'name' => $name, 'email' => $email, 'other_emails' => [], 'level' => $level, 'active' => true, 'all_branches' => $level === 'owner', 'branches' => $level === 'owner' ? [] : ['High Street']];
    }

    private function pos(int $shop, array $logins, array $o = [])
    {
        $body = json_encode(($o['body'] ?? []) + ['sent_at' => $o['sent_at'] ?? ++$this->clock, 'shop' => ['id' => $shop, 'name' => 'POS shop '.$shop, 'status' => 'approved'], 'logins' => $logins]); $ts = (string) ($o['ts'] ?? time());
        return $this->call('POST', '/api/v1/pos-logins', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_RA_INSTALLATION' => $o['key'] ?? 'sample-pos', 'HTTP_X_RA_TIMESTAMP' => $ts,
            'HTTP_X_RA_SIGNATURE' => hash_hmac('sha256', "$ts\nPOST\n/api/v1/pos-logins\n".hash('sha256', $body), $o['secret'] ?? 'sample-secret')], $body);
    }

    private function who(string $typed, ?User $u = null, ?Client $about = null): array { return SupportWho::find($u ?? $this->boss, $typed, $about); }

    private function levels(string $typed): array { return collect($this->who($typed)['people'])->flatMap(fn ($p) => $p['rows'])->pluck('level', 'shop')->all(); }

    // ---- several emails ----

    public function test_a_person_and_a_business_hold_several_emails_with_one_main(): void
    {
        $this->actingAs($this->boss);
        $c = $this->a->contacts()->create(['name' => 'Olive', 'email' => 'olive@example.test', 'role' => 'owner']);
        $this->post("/clients/{$this->b->id}/people", ['same_as' => $c->id, 'role' => 'director']);
        $this->post("/clients/{$this->a->id}/emails", ['contact' => $c->id, 'email' => ' Olive.Home@Example.test '])->assertRedirect()->assertSessionHas('ok');
        $this->post("/clients/{$this->a->id}/emails", ['contact' => $c->id, 'email' => 'olive.home@example.test']);
        $this->post("/clients/{$this->a->id}/emails", ['contact' => $c->id, 'email' => 'olive@example.test']);
        $this->assertSame(['olive.home@example.test'], OtherEmail::pluck('email')->all(), 'no address twice');
        $this->get("/clients/{$this->b->id}")->assertOk()->assertSee('olive.home@example.test'); // the same person at the other shop

        $this->put("/clients/{$this->b->id}/emails/".OtherEmail::value('id'), ['contact' => $this->b->contacts()->value('id')])->assertSessionHas('ok');
        $this->assertSame(['olive.home@example.test'], Contact::distinct()->pluck('email')->all(), 'main at both shops');
        $this->assertSame(['olive@example.test'], OtherEmail::pluck('email')->all(), 'the old main one is kept');

        $this->post("/clients/{$this->a->id}/emails", ['email' => 'shop@example.test']); $this->assertSame('shop@example.test', $this->a->fresh()->email, 'the first is the main one');
        $this->post("/clients/{$this->a->id}/emails", ['email' => 'accounts@example.test']);
        $this->get("/clients/{$this->a->id}")->assertSee('accounts@example.test')->assertSee('The business');
        $this->delete("/clients/{$this->a->id}/emails/".OtherEmail::where('owner_type', 'client')->value('id'))->assertSessionHas('ok');
        $this->assertSame(0, OtherEmail::where('owner_type', 'client')->count());

        foreach ([$this->a, $this->b] as $x) $this->delete("/clients/{$x->id}/people/".$x->contacts()->value('id'));
        $this->assertSame(0, OtherEmail::count(), 'gone with the person');
    }

    public function test_emails_can_only_be_changed_by_people_who_may_and_only_on_their_own_record(): void
    {
        $c = $this->a->contacts()->create(['name' => 'Olive', 'email' => 'olive@example.test']); $d = $this->b->contacts()->create(['name' => 'Ben', 'email' => 'ben@example.test']);
        $this->actingAs($this->boss)->post("/clients/{$this->a->id}/emails", ['contact' => $c->id, 'email' => 'two@example.test']); $id = OtherEmail::value('id');
        $this->post("/clients/{$this->a->id}/emails", ['contact' => $d->id, 'email' => 'x@example.test'])->assertNotFound();
        $this->put("/clients/{$this->b->id}/emails/$id", ['contact' => $d->id])->assertNotFound();
        $this->delete("/clients/{$this->a->id}/emails/$id")->assertNotFound();
        $this->post("/clients/{$this->a->id}/emails", ['contact' => $c->id, 'email' => 'not an email'])->assertSessionHasErrors('email');
        $look = $this->staff('clients_only');
        $this->actingAs($look)->post("/clients/{$this->a->id}/emails", ['email' => 'x@example.test'])->assertForbidden();
        $this->get("/clients/{$this->a->id}")->assertOk()->assertSee('two@example.test')->assertDontSee('Make main');
        $this->assertSame(1, OtherEmail::count());
    }

    // ---- POS logins ----

    public function test_only_the_signed_pos_can_send_and_only_when_switched_on(): void
    {
        $l = [$this->login(1, 'Olive', 'olive@example.test', 'owner')];
        $this->postJson('/api/v1/pos-logins', [])->assertUnauthorized();
        $this->pos(5, $l, ['secret' => 'wrong'])->assertUnauthorized(); $this->pos(5, $l, ['key' => 'other'])->assertUnauthorized(); $this->pos(5, $l, ['ts' => time() - 400])->assertUnauthorized();
        config(['crm_people.pos_logins' => false]); $this->pos(5, $l)->assertNotFound(); $this->actingAs($this->boss)->get('/pos-logins')->assertNotFound();
        config(['crm_people.pos_logins' => true]); $this->pos(5, [$this->login(1, 'X', 'x@example.test', 'super_admin')])->assertStatus(422);
        $this->assertSame(0, PosLogin::count());
        $this->pos(5, $l)->assertOk()->assertJson(['result' => 'saved']);
        $this->inst->update(['active' => false]); $this->pos(5, $l)->assertUnauthorized();
    }

    public function test_passwords_and_codes_are_never_kept_even_if_sent(): void
    {
        $this->link($this->a, 5);
        $this->pos(5, [$this->login(1, 'Olive', 'olive@example.test', 'owner', ['password' => 'SECRET-1', 'mfa_secret' => 'SECRET-2'])])->assertOk();
        $all = json_encode([PosLogin::all(), PosLoginShop::all(), Contact::all(), AuditLog::all()]);
        $this->assertStringNotContainsString('SECRET', $all); $this->assertStringNotContainsString('password', $all);
    }

    public function test_logins_become_contacts_without_duplicates_and_match_by_any_email(): void
    {
        $this->link($this->a, 5);
        $o = $this->a->contacts()->create(['name' => 'Olive O.', 'email' => 'Olive@Example.test', 'phone' => '07000 000001']);
        $m = $this->a->contacts()->create(['name' => 'Max', 'email' => 'max@example.test', 'role' => 'employee']); OtherEmail::create(['owner_type' => 'person', 'owner_key' => $m->person_key, 'email' => 'max.pos@example.test']);
        $n = $this->a->contacts()->create(['name' => 'Nia', 'role' => 'manager']); // no email yet
        $send = [$this->login(1, 'Olive Owner', 'olive@example.test', 'owner'), $this->login(2, 'Maximilian', 'max.pos@example.test', 'manager'), $this->login(3, 'nia', 'nia@example.test', 'manager'), $this->login(4, 'Sam', 'sam@example.test')];
        $this->pos(5, $send)->assertOk(); $this->pos(5, $send)->assertOk();
        $this->assertSame(4, $this->a->contacts()->count());
        $o->refresh(); $this->assertSame(['Olive O.', 'Olive@Example.test', '07000 000001', 'owner'], [$o->name, $o->email, $o->phone, $o->role], 'only the empty role is filled');
        $m->refresh(); $this->assertSame(['Max', 'max@example.test', 'employee'], [$m->name, $m->email, $m->role]);
        $this->assertSame('nia@example.test', $n->fresh()->email);
        $s = $this->a->contacts()->where('name', 'Sam')->first(); $this->assertSame(['sam@example.test', 'employee', false], [$s->email, $s->role, $s->marketing_consent]);
        $this->actingAs($this->boss)->get("/clients/{$this->a->id}")->assertOk()->assertSee('POS login: staff, High Street')->assertSee('Support may discuss');
    }

    public function test_changes_follow_but_never_over_what_a_person_typed(): void
    {
        $this->link($this->a, 5); $this->actingAs($this->boss);
        $this->pos(5, [$this->login(1, 'Sam', 'sam@example.test', 'manager'), $this->login(2, 'Tia', 'tia@example.test')]);
        [$s, $t] = [$this->a->contacts()->where('name', 'Sam')->first(), $this->a->contacts()->where('name', 'Tia')->first()];
        $s->update(['payment_order' => 1]); $t->update(['name' => 'Tia Typed']);
        $this->pos(5, [$this->login(1, 'Samuel', 'samuel@example.test', 'staff'), $this->login(2, 'Tiana', 'tiana@example.test', 'manager')]);
        $s->refresh(); $t->refresh();
        $this->assertSame(['Samuel', 'samuel@example.test', 'employee', null], [$s->name, $s->email, $s->role, $s->payment_order], 'all from the POS; staff never stay a payment contact');
        $this->assertSame(['Tia Typed', 'tiana@example.test', 'manager'], [$t->name, $t->email, $t->role]);
        $t->update(['role' => 'director']);
        $this->pos(5, [$this->login(1, 'Samuel', 'samuel@example.test'), $this->login(2, 'Tiana', 'tiana@example.test', 'staff')]);
        $this->pos(5, [$this->login(1, 'Samuel', 'samuel@example.test'), $this->login(2, 'Tiana', 'tiana@example.test', 'owner')]);
        $this->assertSame('director', $t->fresh()->role);
        $this->assertSame(2, $this->a->contacts()->count());
    }

    public function test_removed_logins_follow_and_a_removed_contact_is_not_brought_back(): void
    {
        $this->link($this->a, 5);
        $two = [$this->login(1, 'Olive', 'olive@example.test', 'owner'), $this->login(2, 'Sam', 'sam@example.test', 'manager')];
        $this->pos(5, $two); $this->assertSame(['Sample Shop A' => 'manager'], $this->levels('sam@example.test'));
        $this->pos(5, [$two[0]]); $this->assertNotNull(PosLogin::where('pos_user_id', 2)->value('removed_at')); $this->assertSame(['Sample Shop A' => 'none'], $this->levels('sam@example.test'));
        $this->pos(5, $two, ['sent_at' => 1])->assertJson(['result' => 'older']); $this->assertSame(['Sample Shop A' => 'none'], $this->levels('sam@example.test'), 'an old message changes nothing');
        $this->pos(5, $two); $this->assertSame(['Sample Shop A' => 'manager'], $this->levels('sam@example.test')); $this->assertSame(2, $this->a->contacts()->count());
        $this->pos(5, [$two[0], ['active' => false] + $two[1]]); $this->assertSame(['Sample Shop A' => 'none'], $this->levels('sam@example.test'));

        $this->a->contacts()->where('name', 'Sam')->first()->delete(); $this->pos(5, $two);
        $this->assertSame(1, $this->a->contacts()->count(), 'someone removed this contact here');
    }

    public function test_old_removed_logins_are_forgotten_unless_someone_worked_on_the_contact(): void
    {
        $this->link($this->a, 5); $o = $this->login(1, 'Olive', 'olive@example.test', 'owner');
        $this->pos(5, [$o, $this->login(2, 'Sam', 'sam@example.test'), $this->login(3, 'Tia', 'tia@example.test', 'owner')]);
        $this->a->contacts()->where('name', 'Tia')->update(['phone' => '07000 000003']);
        $this->pos(5, [$o]); $this->travel(91)->days(); $this->pos(5, [$o]);
        $this->assertSame(['Olive', 'Tia'], $this->a->contacts()->orderBy('name')->pluck('name')->all());
        $this->assertSame('unknown', $this->who('sam@example.test')['state']); $this->assertSame(['Sample Shop A' => 'none'], $this->levels('tia@example.test'), 'never back to owner');
    }

    public function test_when_it_is_not_clear_who_a_login_is_a_person_decides(): void
    {
        $this->link($this->a, 5); $this->actingAs($this->boss);
        $c = $this->a->contacts()->create(['name' => 'Sam', 'email' => 'sam.old@example.test', 'role' => 'manager']);
        $this->pos(5, [$this->login(1, 'Sam', 'sam.new@example.test', 'manager')]);
        $this->assertSame(1, $this->a->contacts()->count()); $id = PosLogin::value('id');
        $this->get('/pos-logins')->assertOk()->assertSee('Is this the same person?')->assertSee('Same as Sam');
        $this->post("/pos-logins/$id", ['contact' => $c->id + 50])->assertSessionHasErrors('contact');
        $this->post("/pos-logins/$id", ['contact' => $c->id])->assertSessionHas('ok');
        $this->assertSame('sam.old@example.test', $c->fresh()->email); $this->assertSame(['Sample Shop A' => 'manager'], $this->levels('sam.new@example.test'));
        $this->actingAs($this->staff('clients_only'))->get('/pos-logins')->assertForbidden();
    }

    public function test_a_new_sign_up_waits_to_be_linked_and_then_its_people_arrive(): void
    {
        $this->pos(9, [$this->login(1, 'Nora', 'nora@example.test', 'owner')]);
        $this->assertSame(0, Contact::count()); $this->assertSame(['POS shop 9' => 'owner'], $this->levels('nora@example.test'), 'known at once');
        $shop = PosLoginShop::first(); $this->actingAs($this->boss)->get('/pos-logins')->assertOk()->assertSee('Shops not linked to a customer')->assertSee('nora@example.test');
        $this->post("/pos-logins/shops/{$shop->id}", ['client_id' => 'new'])->assertSessionHas('ok');
        $c = Client::where('legal_name', 'POS shop 9')->sole(); $this->assertSame(['Nora', 'owner'], [$c->contacts()->sole()->name, $c->contacts()->sole()->role]); $this->assertFalse((bool) PosMapping::sole()->portal_enabled);
        $this->post("/pos-logins/shops/{$shop->id}", ['client_id' => $this->a->id])->assertSessionHas('error'); $this->assertSame(1, PosMapping::count());
        $this->pos(10, []); $s2 = PosLoginShop::where('pos_shop_id', 10)->first(); $s2->update(['name' => 'sample shop a']);
        $this->post("/pos-logins/shops/{$s2->id}", ['client_id' => 'new'])->assertSessionHas('error'); $this->assertSame(3, Client::count(), 'no second customer with the same name');
    }

    public function test_a_shop_moved_to_another_customer_takes_its_access_with_it(): void
    {
        $this->link($this->a, 5); $l = [$this->login(1, 'Olive', 'olive@example.test', 'owner')]; $this->pos(5, $l);
        $this->a->contacts()->first()->update(['phone' => '07000 000001']);
        PosMapping::query()->update(['client_id' => $this->b->id]); $this->pos(5, $l);
        $this->assertNull($this->a->contacts()->sole()->role); $this->assertSame(['Sample Shop A' => 'staff', 'Sample Shop B' => 'owner'], $this->levels('olive@example.test'));
    }

    /** A shop types the emails on its own logins, so it must not be able to make someone look like the owner of another shop. */
    public function test_a_shop_cannot_reach_another_shop_through_its_own_logins(): void
    {
        $this->link($this->a, 5); $this->link($this->b, 6);
        $this->pos(6, [$this->login(20, 'Olive', 'olive@example.test', 'owner')]);
        $this->pos(5, [$this->login(1, 'Olive', 'olive@example.test')]);
        $this->assertSame(1, Contact::distinct()->count('person_key'), 'one person at two shops');
        $this->assertSame(['Sample Shop A' => 'staff', 'Sample Shop B' => 'owner'], collect($this->levels('olive@example.test'))->sortKeys()->all());
        $this->pos(5, [$this->login(1, 'Olive', 'stranger@example.test', 'owner', ['other_emails' => ['stranger2@example.test']])]);
        foreach (['stranger@example.test', 'stranger2@example.test'] as $e) $this->assertSame(['Sample Shop A' => 'owner'], $this->levels($e));
        $this->assertSame(['olive@example.test'], Contact::distinct()->pluck('email')->all());
    }

    // ---- who is contacting support ----

    public function test_what_may_be_discussed_depends_on_the_access_level(): void
    {
        $this->link($this->a, 5);
        $this->pos(5, [$this->login(1, 'Olive', 'olive@example.test', 'owner'), $this->login(2, 'Max', 'max@example.test', 'manager'), $this->login(3, 'Sam', 'sam@example.test')]);
        $this->actingAs($this->boss); $ask = fn (string $w, array $more = []) => $this->post('/who', ['who' => $w] + $more)->assertOk();
        $ask('OLIVE@example.test')->assertSee('You may discuss everything about Sample Shop A')->assertSee('can be faked', false);
        foreach (['max@example.test', 'sam@example.test'] as $e) $ask($e)->assertSee('Limited help only')->assertDontSee('You may discuss everything');
        $ask('stranger@example.test')->assertSee('Not recognised')->assertSee('Tell them nothing about any account')->assertDontSee('Sample Shop A');
        $this->travel(3)->days(); $ask('olive@example.test')->assertSee('check before relying on it'); $this->travelBack(); $ask('olive@example.test')->assertDontSee('check before relying on it');
        config(['crm_people.managers' => 'full']); $ask('max@example.test')->assertSee('You may discuss everything'); $ask('sam@example.test')->assertSee('Limited help only');
        $ask('olive@example.test', ['client' => $this->b->id])->assertSee('Not someone we know at Sample Shop B');
        $ask('olive@example.test', ['client' => $this->a->id])->assertDontSee('Not someone we know at');
        $this->pos(5, [$this->login(1, 'Olive', 'olive@example.test', 'owner')]); $ask('sam@example.test', ['client' => $this->a->id])->assertSee('Say nothing about the account of Sample Shop A')->assertDontSee('Not someone we know at');
        $this->assertStringNotContainsString('example.test', json_encode(AuditLog::where('action', 'support.who_looked_up')->get()));
        config(['crm_people.who' => false]); $this->get('/who')->assertNotFound(); $this->post('/who', ['who' => 'x@example.test'])->assertNotFound();
    }

    public function test_the_lower_access_counts_when_two_records_disagree(): void
    {
        $this->link($this->a, 5);
        $this->a->contacts()->create(['name' => 'Olive', 'email' => 'olive@example.test', 'role' => 'owner']); $this->a->contacts()->create(['name' => 'Sam', 'email' => 'sam@example.test', 'role' => 'employee']);
        $this->a->contacts()->create(['name' => 'Una', 'email' => 'una@example.test']); $this->a->contacts()->create(['name' => 'Dev', 'email' => 'dev@example.test', 'role' => 'director']);
        $this->pos(5, [$this->login(1, 'Olive', 'olive@example.test'), $this->login(2, 'Sam', 'sam@example.test', 'owner')]);
        foreach (['olive' => 'staff', 'sam' => 'staff', 'una' => 'staff', 'dev' => 'owner'] as $w => $level) $this->assertSame(['Sample Shop A' => $level], $this->levels("$w@example.test"), $w);
    }

    public function test_shared_addresses_phones_and_customers_this_person_cannot_open(): void
    {
        $this->a->update(['email' => 'shop@example.test', 'phone' => '01234 000111']);
        $this->a->contacts()->create(['name' => 'Olive', 'email' => 'both@example.test', 'phone' => '07000 000001', 'role' => 'owner']); $this->a->contacts()->create(['name' => 'Sam', 'email' => 'both@example.test', 'role' => 'employee']);
        $this->assertSame('shared', $this->who('both@example.test')['state']); $this->assertSame('shop', $this->who('shop@example.test')['state']); $this->assertSame('shop', $this->who('+44 1234 000111')['state']);
        $this->assertSame('known', $this->who('+447000000001')['state']); foreach (['0000', '07999 999999', 'nobody'] as $x) $this->assertSame('unknown', $this->who($x)['state']);
        $none = $this->staff('designer'); $r = $this->who('+447000000001', $none); $this->assertSame(['hidden', []], [$r['state'], $r['people']]);
        $this->actingAs($none)->post('/who', ['who' => 'both@example.test'])->assertOk()->assertDontSee('Olive')->assertDontSee('Sample Shop A')->assertSee("customer you can't open", false);
    }

    public function test_the_ticket_page_shows_who_may_hear_what(): void
    {
        $this->a->contacts()->create(['name' => 'Olive', 'email' => 'olive@example.test', 'role' => 'owner']); $this->a->contacts()->create(['name' => 'Sam', 'email' => 'sam@example.test', 'role' => 'employee']);
        $t = Ticket::forceCreate(['client_id' => $this->a->id, 'subject' => 'Till slow', 'status' => 'open'] + $this->ticketNeeds());
        $this->actingAs($this->boss)->get("/tickets/{$t->id}")->assertOk()->assertSee('Who is contacting us?')->assertSee('owner: everything about this shop')->assertSee('staff: limited help only');
        config(['crm_people.who' => false]); $this->get("/tickets/{$t->id}")->assertOk()->assertDontSee('Who is contacting us?');
    }

    /** The real CRM's tickets need more columns than the stand-in's. */
    private function ticketNeeds(): array
    {
        $has = fn ($c) => \Illuminate\Support\Facades\Schema::hasColumn('tickets', $c);
        return array_filter(['category' => 'pos_support', 'priority' => 'normal', 'source' => 'office', 'description' => 'x'], $has, ARRAY_FILTER_USE_KEY);
    }

    public function test_everything_is_off_by_default_and_the_client_page_is_as_before(): void
    {
        $set = require base_path('config/crm_people.php'); $this->assertSame([false, false, false, 'limited'], [$set['emails'], $set['pos_logins'], $set['who'], $set['managers']]);
        config(['crm_people' => $set]); $this->a->contacts()->create(['name' => 'Olive', 'email' => 'olive@example.test', 'role' => 'owner']);
        $this->actingAs($this->boss)->get("/clients/{$this->a->id}")->assertOk()->assertSee('Olive')->assertDontSee('Add an email')->assertDontSee('Support may discuss')->assertDontSee('POS login');
        $this->get('/')->assertOk()->assertDontSee('Who is contacting us?')->assertDontSee('POS logins');
        $this->post("/clients/{$this->a->id}/emails", ['email' => 'x@example.test'])->assertNotFound();
    }
}
