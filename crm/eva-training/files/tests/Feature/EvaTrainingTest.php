<?php

namespace Tests\Feature;

use App\Models\{AuditLog, PosInstallation, RoleAssignment, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Http;

/** Train Eva: administrators only, signed calls to the POS. Synthetic people, a pretend POS. */
class EvaTrainingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin; private User $amy;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['crm.mfa.enforce' => false]);
        $make = fn (string $n) => User::create(['name' => $n, 'email' => strtolower($n).'@example.test', 'status' => 'active', 'password' => 'fixture-password-1', 'timezone' => 'UTC']);
        [$this->admin, $this->amy] = [$make('Admin'), $make('Amy')];
        RoleAssignment::create(['user_id' => $this->admin->id, 'role' => 'owner']);
        RoleAssignment::create(['user_id' => $this->amy->id, 'role' => 'team_leader']);
        PosInstallation::create(['key' => 'sample-pos', 'name' => 'Sample', 'base_url' => 'https://pos.example.test', 'shared_secret' => 'sample-secret', 'active' => true]);
    }

    private function pos(array $body, int $status = 200): void
    {
        Http::fake(['pos.example.test/*' => Http::response($body, $status)]);
    }

    private const STATE = ['lessons' => [['id' => 4, 'text' => '</script><b>Say hello</b>', 'source' => 'said', 'status' => 'trying', 'by_name' => 'Admin', 'changed_by' => null, 'created_at' => '2026-12-25 20:00:00', 'updated_at' => '2026-12-25 20:00:00']], 'left' => 1800, 'connected' => true];

    public function test_administrators_only(): void
    {
        $this->pos(self::STATE);
        $this->get('/eva-training')->assertRedirect();
        $this->actingAs($this->amy)->get('/eva-training')->assertForbidden();
        $this->actingAs($this->amy)->postJson('/eva-training/start')->assertForbidden();
        $this->actingAs($this->amy)->postJson('/eva-training/lessons', ['text' => 'x', 'source' => 'said'])->assertForbidden();
        $this->actingAs($this->amy)->get('/')->assertOk()->assertDontSee('Train Eva');
        Http::assertNothingSent();
        $this->actingAs($this->admin)->get('/eva-training')->assertOk()->assertSee('Paste a lesson')->assertSee('Train Eva')->assertDontSee('</script><b>', false)->assertDontSee('sample-secret');
    }

    public function test_calls_are_signed_carry_the_persons_name_and_are_audited_without_the_words(): void
    {
        $this->pos(self::STATE);
        $this->actingAs($this->admin)->postJson('/eva-training/lessons', ['text' => 'Say hello first.', 'source' => 'pasted'])->assertOk()->assertJsonPath('lessons.0.id', 4);
        Http::assertSent(function ($r) {
            $path = '/api/v1/eva-training/lessons'; $ts = $r->header('X-RA-Timestamp')[0];
            return $r->url() === "https://pos.example.test$path" && $r['by'] === 'Admin' && $r['text'] === 'Say hello first.'
                && $r->header('X-RA-Signature')[0] === hash_hmac('sha256', "$ts\nPOST\n$path\n".hash('sha256', $r->body()), 'sample-secret');
        });
        $this->postJson('/eva-training/lessons/4', ['status' => 'live'])->assertOk();
        $this->postJson('/eva-training/lessons/4/delete')->assertOk();
        $this->postJson('/eva-training/lessons/4', ['status' => 'everything'])->assertStatus(422);
        $log = AuditLog::where('action', 'like', 'eva_training.%')->get();
        $this->assertSame(['eva_training.added', 'eva_training.changed', 'eva_training.deleted'], $log->pluck('action')->all());
        $this->assertStringNotContainsString('Say hello', $log->toJson());
    }

    public function test_the_pos_own_messages_pass_but_other_faults_are_plain(): void
    {
        $this->pos(['message' => 'Google\'s free limit is used up for now. Try again later.'], 502);
        $this->actingAs($this->admin)->postJson('/eva-training/start', ['mode' => 'live'])->assertStatus(502)->assertJsonPath('message', 'Google\'s free limit is used up for now. Try again later.');
        $this->get('/eva-training')->assertOk()->assertSee('Try again');
        PosInstallation::query()->update(['active' => false]);
        $this->postJson('/eva-training/start')->assertStatus(503)->assertSee('reached right now');
    }
}
