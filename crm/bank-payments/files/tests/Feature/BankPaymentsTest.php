<?php

namespace Tests\Feature;

use App\Models\{AuditLog, PosInstallation, RoleAssignment, User};
use Illuminate\Foundation\Testing\{RefreshDatabase, TestCase};
use Illuminate\Support\Facades\{Http, Schema};

/** Bank payments page: finance people only, signed calls to the POS. Made-up people, a pretend POS, no money. */
class BankPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $fin; private User $amy;
    private const ROW = ['id' => 7, 'shop' => '<b>Sample</b> Phones', 'shop_id' => 1, 'name' => 'Eva top-up: 60 minutes', 'amount' => '£12.34', 'reference' => 'EVA00010001', 'status' => 'waiting', 'late' => false,
        'made' => '2026-12-31T10:00:00Z', 'pictures' => [3], 'log' => [['what' => 'Screenshot sent', 'who' => 'Olive', 'at' => '2026-12-31T10:05:00Z']]];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['crm.mfa.enforce' => false, 'crm.roles.finance' => ['Finance', 'Finance', ['finance.view', 'finance.manage']], 'crm.roles.looker' => ['Looker', 'Finance', ['finance.view']]]);
        $make = fn (string $n, string $role) => tap(User::create(['name' => $n, 'email' => strtolower($n).'@example.test', 'status' => 'active', 'password' => 'fixture-password-1'] + (Schema::hasColumn('users', 'timezone') ? ['timezone' => 'UTC'] : [])), fn ($u) => RoleAssignment::create(['user_id' => $u->id, 'role' => $role]));
        [$this->fin, $this->amy] = [$make('Fin', 'finance'), $make('Amy', 'looker')];
        PosInstallation::create(['key' => 'sample-pos', 'name' => 'Sample', 'base_url' => 'https://pos.example.test', 'shared_secret' => 'sample-secret', 'active' => true]);
    }

    public function test_only_finance_people_see_it(): void
    {
        Http::fake(['pos.example.test/*' => Http::response(['waiting' => [self::ROW], 'answered' => [], 'said' => ''])]);
        $this->get('/bank-payments')->assertRedirect();
        $this->actingAs($this->amy)->get('/bank-payments')->assertForbidden();
        $this->post('/bank-payments/7', ['answer' => 'received'])->assertForbidden();
        $this->get('/bank-payments/7/picture/3')->assertForbidden();
        $this->get('/')->assertOk()->assertDontSee('Bank payments');
        Http::assertNothingSent();
        $this->actingAs($this->fin)->get('/bank-payments')->assertOk()->assertSee('£12.34')->assertSee('EVA00010001')->assertSee('Screenshot sent: Olive')->assertSee('/bank-payments/7/picture/3')
            ->assertDontSee('<b>Sample</b>', false)->assertDontSee('sample-secret');
        $this->get('/bank-payments?show=done')->assertOk()->assertDontSee('EVA00010001')->assertSee('Nothing answered yet.');
        $this->get('/')->assertSee('Bank payments');
    }

    public function test_an_answer_is_signed_carries_the_name_and_is_recorded(): void
    {
        Http::fake(['pos.example.test/*' => Http::response(['waiting' => [], 'answered' => [], 'said' => 'EVA00010001 marked Received.'])]);
        $this->actingAs($this->fin)->post('/bank-payments/7', ['answer' => 'received', 'by' => 'Someone else'])->assertRedirect()->assertSessionHas('ok', 'EVA00010001 marked Received.');
        Http::assertSent(function ($r) {
            $path = '/api/v1/bank-payments/7'; $ts = $r->header('X-RA-Timestamp')[0];
            return $r->url() === "https://pos.example.test$path" && $r['by'] === 'Fin' && $r['answer'] === 'received' && $r->header('X-RA-Signature')[0] === hash_hmac('sha256', "$ts\nPOST\n$path\n".hash('sha256', $r->body()), 'sample-secret');
        });
        $this->assertSame(1, AuditLog::where('action', 'bank_payment.received')->count());
        $this->post('/bank-payments/7', ['answer' => 'paid'])->assertSessionHasErrors('answer');
    }

    public function test_the_screenshot_passes_through_and_only_as_a_picture(): void
    {
        Http::fake(['*/7/picture/3' => Http::response('jpeg-bytes', 200, ['Content-Type' => 'image/jpeg']), '*/7/picture/4' => Http::response('<script>', 200, ['Content-Type' => 'text/html'])]);
        $r = $this->actingAs($this->fin)->get('/bank-payments/7/picture/3')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame('jpeg-bytes', $r->getContent());
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertSame(1, AuditLog::where('action', 'bank_payment.picture_opened')->count());
        $this->get('/bank-payments/7/picture/4')->assertNotFound();
    }

    public function test_when_the_pos_does_not_answer_nothing_is_claimed(): void
    {
        Http::fake(['pos.example.test/*' => Http::response(['message' => 'secret fault'], 500)]);
        $this->actingAs($this->fin)->get('/bank-payments')->assertOk()->assertSee('Try again')->assertDontSee('secret fault');
        $this->post('/bank-payments/7', ['answer' => 'received'])->assertSessionHas('error');
        $this->assertSame(0, AuditLog::where('action', 'bank_payment.received')->count());
        PosInstallation::query()->update(['active' => false]);
        $this->get('/bank-payments')->assertOk()->assertSee('Try again');
    }
}
