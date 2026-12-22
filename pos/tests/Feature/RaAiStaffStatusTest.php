<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Read-only job status for the staff helper. */
class RaAiStaffStatusTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'rajs_test-token-for-the-suite-only';
    private const FIELDS = ['job_ref', 'shop_id', 'status', 'status_label', 'status_updated_at', 'estimated_ready_at', 'device_label', 'repair_summary'];

    private int $shop; private int $job; private int $foreign; private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00:00');
        [$this->shop, $this->job] = $this->shopWithJob('one');
        [, $this->foreign] = $this->shopWithJob('two');
        config(['ra_ai_staff.shop_id' => $this->shop]);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@status.example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
    }

    private function shopWithJob(string $n): array
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'Shop '.$n, 'slug' => 'status-'.$n, 'contact_email' => $n.'@status.example.test', 'status' => 'approved'] + $now);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Main', 'is_active' => 1] + $now);
        $customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Secret Customer', 'email' => 'secret@status.example.test', 'phone' => '07000000000'] + $now);
        $job = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_customer_id' => $customer, 'device_brand' => 'Apple', 'device_model' => 'iPhone 13',
            'imei_serial' => '490154203237518', 'fault' => 'Passcode 4321 cracked', 'notes' => 'Private note', 'quote_pence' => 9900, 'status' => 'pending', 'due_date' => '2026-12-24'] + $now);
        DB::table('ra_repair_booking_lines')->insert(['ra_repair_id' => $job, 'ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'line_position' => 1, 'device_brand' => 'Apple', 'device_model' => 'iPhone 13',
            'device_identity' => 'x', 'repair_name' => 'Screen replacement', 'price_pence' => 9900] + $now);
        return [$shop, $job];
    }

    private function on(): void
    {
        DB::table('ra_ai_staff_settings')->insert(['job_status_on' => 1, 'token_sha256' => hash('sha256', self::TOKEN), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function ask(mixed $ref, string $token = self::TOKEN)
    {
        return $this->getJson('/api/v1/ai-staff/job-status?'.http_build_query(['ref' => $ref]), ['Authorization' => 'Bearer '.$token]);
    }

    private function moveTo(string $to, string $at): void
    {
        $old = DB::table('ra_repairs')->where('id', $this->job)->value('status');
        DB::table('ra_repairs')->where('id', $this->job)->update(['status' => $to]);
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $this->job, 'old_status' => $old, 'new_status' => $to, 'created_at' => $at, 'updated_at' => $at]);
    }

    public function test_it_is_off_until_switched_on_and_needs_its_own_token(): void
    {
        $this->ask('RA-R'.$this->job)->assertStatus(503)->assertExactJson(['error' => 'switched_off']);
        $this->on();
        $this->getJson('/api/v1/ai-staff/job-status?ref=RA-R'.$this->job)->assertStatus(401);
        $this->ask('RA-R'.$this->job, 'wrong')->assertStatus(401);
        $this->ask('RA-R'.$this->job, hash('sha256', self::TOKEN))->assertStatus(401);
        $this->ask('RA-R'.$this->job)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson('/api/v1/ai-staff/job-status')->assertStatus(405);
        DB::table('ra_ai_staff_settings')->update(['job_status_on' => 0]);
        $this->ask('RA-R'.$this->job)->assertStatus(503);
    }

    public function test_it_returns_only_the_agreed_fields(): void
    {
        $this->on();
        $r = $this->ask('RA-R'.$this->job)->assertExactJson(['job_ref' => 'RA-R'.$this->job, 'shop_id' => $this->shop, 'status' => 'booked', 'status_label' => 'Booked in', 'status_updated_at' => '2026-12-22T10:00:00Z',
            'estimated_ready_at' => '2026-12-24', 'device_label' => 'Apple iPhone 13', 'repair_summary' => 'Screen replacement']);
        $this->assertSame(self::FIELDS, array_keys($r->json()));
        foreach (['Secret', 'secret@', '07000000000', '4901542', '4321', 'Private', '9900'] as $hidden) $this->assertStringNotContainsString($hidden, $r->getContent());
        // Someone typed a phone number or IMEI into a name: the whole field is dropped.
        DB::table('ra_repairs')->where('id', $this->job)->update(['device_model' => 'iPhone 07000 000 000']);
        DB::table('ra_repair_booking_lines')->where('ra_repair_id', $this->job)->update(['repair_name' => 'Screen, email a@b.example.test']);
        $this->ask($this->job)->assertJsonPath('device_label', null)->assertJsonPath('repair_summary', null);
    }

    public function test_every_pos_status_is_covered_with_its_real_change_time(): void
    {
        $this->on();
        foreach (['diagnosing' => 'awaiting_diagnosis', 'waiting_approval' => 'awaiting_customer_approval', 'waiting_parts' => 'awaiting_parts', 'in_progress' => 'in_repair',
            'ready' => 'ready_for_collection', 'completed' => 'ready_for_collection', 'collected' => 'collected', 'cancelled' => 'cancelled'] as $pos => $api) {
            $this->moveTo($pos, '2026-12-21 09:00:00');
            // A technician change later is not a status change.
            DB::table('ra_repair_events')->insert(['ra_repair_id' => $this->job, 'old_status' => $pos, 'new_status' => $pos, 'created_at' => now(), 'updated_at' => now()]);
            $r = $this->ask('ra-r'.$this->job)->assertOk()->assertJsonPath('status', $api)->assertJsonPath('status_updated_at', '2026-12-21T09:00:00Z');
            $this->assertSame(in_array($api, ['ready_for_collection', 'collected', 'cancelled'], true) ? null : '2026-12-24', $r->json('estimated_ready_at'));
        }
        $all = (new \ReflectionClass(\App\Http\Controllers\RaOperationsController::class))->getConstant('REPAIR_STATUSES');
        $known = (new \ReflectionClass(\App\Services\RaAiStaffStatus::class))->getConstant('STATUS');
        $this->assertSame([], array_diff($all, array_keys($known)));
        DB::table('ra_repairs')->where('id', $this->job)->update(['status' => 'something_new']);
        $this->ask($this->job)->assertStatus(409)->assertExactJson(['error' => 'status_not_supported']);
    }

    public function test_other_shops_and_bad_references_are_not_found(): void
    {
        $this->on();
        foreach (['RA-R'.$this->foreign, 'RA-R999999', '', 'RA-R0', "RA-R{$this->job} OR 1=1", $this->job.','.$this->foreign, [$this->job]] as $ref) {
            $this->ask($ref)->assertStatus(404)->assertExactJson(['error' => 'job_not_found']);
        }
        $this->getJson("/api/v1/ai-staff/job-status?ref=RA-R{$this->foreign}&shop_id=".($this->shop + 1), ['Authorization' => 'Bearer '.self::TOKEN])->assertStatus(404);
        $this->assertSame(3, (require config_path('ra_ai_staff.php'))['shop_id']);
    }

    public function test_it_is_rate_limited(): void
    {
        $this->on();
        for ($i = 0; $i < 30; $i++) $this->ask($this->job)->assertOk();
        $this->ask($this->job)->assertStatus(429);
    }

    public function test_only_super_admin_sets_the_fingerprint_and_switch(): void
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'owner@status.example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop, 'ra_role' => 'owner', 'ra_status' => 'active']);
        foreach (['get' => '', 'post' => '/switch'] as $m => $p) $this->actingAs($owner)->$m('/admin/ai-staff'.$p, ['on' => 1])->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/ai-staff')->assertOk()->assertSee('Shop one')->assertSee('Save the token fingerprint below first');
        $this->post('/admin/ai-staff/switch', ['on' => 1])->assertSessionHasErrors('on');
        $this->post('/admin/ai-staff/token', ['token_sha256' => self::TOKEN])->assertSessionHasErrors('token_sha256');
        $this->post('/admin/ai-staff/token', ['token_sha256' => hash('sha256', self::TOKEN)])->assertSessionHasNoErrors();
        $this->ask($this->job)->assertStatus(503);
        $this->post('/admin/ai-staff/switch', ['on' => 1])->assertSessionHasNoErrors();
        $this->ask($this->job)->assertOk();
        $this->get('/admin/ai-staff')->assertOk()->assertSee('Switch off')->assertDontSee(hash('sha256', self::TOKEN));
        $this->post('/admin/ai-staff/token', ['token_sha256' => hash('sha256', 'rajs_new')]);
        $this->ask($this->job)->assertStatus(401);
        $this->post('/admin/ai-staff/switch', ['on' => 0]);
        $this->ask($this->job)->assertStatus(503);
        $this->assertSame(4, DB::table('ra_audit_logs')->where('action', 'like', 'ai_staff.%')->count());
    }
}
