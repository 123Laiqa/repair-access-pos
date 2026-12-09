<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaDispatchCutoff;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Dispatch day from branch-local cut-off, working calendar, closures and UK clock changes. Synthetic data only. */
class RaDispatchCutoffTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-03-01 09:00:00', 'UTC'));
        $this->shop = RaShop::create(['name' => 'DC Shop', 'slug' => 'dc-shop', 'contact_email' => 'dc@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'DC Owner', 'email' => 'dc-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'DC Branch', 'is_active' => true]);
        $this->actingAs($this->owner)->postJson('/pos/dispatch-cutoffs', ['branch_id' => $this->branch->id, 'service' => 'royal_mail',
            'cutoff_time' => '15:00', 'dispatch_weekdays' => [1, 2, 3, 4, 5]])->assertOk();
    }

    private function day(string $utc, string $service = 'royal_mail'): array
    {
        return app(RaDispatchCutoff::class)->dispatchDay($this->branch->id, $service, CarbonImmutable::parse($utc, 'UTC'));
    }

    public function test_cutoff_minute_in_winter_and_summer_time(): void
    {
        // Winter (GMT = UTC): Wednesday 14:59 makes today, 15:00 does not.
        $this->assertSame(['2026-03-04', true], [$this->day('2026-03-04 14:59:59')['dispatch_on'], $this->day('2026-03-04 14:59:59')['made_cutoff']]);
        $this->assertSame(['2026-03-05', false], [$this->day('2026-03-04 15:00:00')['dispatch_on'], $this->day('2026-03-04 15:00:00')['made_cutoff']]);
        // Summer (BST = UTC+1): the 15:00 local deadline is 14:00 UTC.
        $this->assertSame('2026-04-01', $this->day('2026-04-01 13:59:00')['dispatch_on']);
        $this->assertSame('2026-04-02', $this->day('2026-04-01 14:00:00')['dispatch_on']);
        $this->assertSame('2026-04-01T14:00:00Z', $this->day('2026-04-01 13:00:00')['deadline_utc']);
        $this->assertSame('2026-04-01T15:00:00+01:00', $this->day('2026-04-01 13:00:00')['deadline_local']);
    }

    public function test_weekend_rolls_to_monday_and_friday_after_cutoff_too(): void
    {
        $this->assertSame('2026-03-09', $this->day('2026-03-06 15:01:00')['dispatch_on']); // Friday late
        $this->assertSame('2026-03-09', $this->day('2026-03-07 10:00:00')['dispatch_on']); // Saturday
        $this->assertSame('2026-03-09', $this->day('2026-03-08 23:59:00')['dispatch_on']); // Sunday
    }

    public function test_closures_are_skipped(): void
    {
        $this->actingAs($this->owner)->postJson('/pos/dispatch-cutoffs/closures', ['branch_id' => $this->branch->id, 'closed_on' => '2026-03-05', 'reason' => 'Stocktake'])->assertCreated();
        $this->actingAs($this->owner)->postJson('/pos/dispatch-cutoffs/closures', ['branch_id' => $this->branch->id, 'closed_on' => '2026-03-06'])->assertCreated();
        $this->assertSame('2026-03-09', $this->day('2026-03-04 16:00:00')['dispatch_on']);
        $this->assertSame('2026-03-09', $this->day('2026-03-05 10:00:00')['dispatch_on']); // closed today, before cut-off
        $this->actingAs($this->owner)->postJson('/pos/dispatch-cutoffs/closures/remove', ['branch_id' => $this->branch->id, 'closed_on' => '2026-03-06'])->assertOk();
        $this->assertSame('2026-03-06', $this->day('2026-03-04 16:00:00')['dispatch_on']);
    }

    public function test_clock_change_days_use_local_wall_time(): void
    {
        // Seven-day dispatch with a noon cut-off, across both 2026 UK changes.
        $this->actingAs($this->owner)->postJson('/pos/dispatch-cutoffs', ['branch_id' => $this->branch->id, 'service' => 'instant_courier',
            'cutoff_time' => '12:00', 'dispatch_weekdays' => [1, 2, 3, 4, 5, 6, 7]])->assertOk();
        // 29 March: clocks go forward at 01:00 UTC. 11:00 UTC = 12:00 BST: too late.
        $this->assertSame('2026-03-30', $this->day('2026-03-29 11:00:00', 'instant_courier')['dispatch_on']);
        $this->assertSame('2026-03-29', $this->day('2026-03-29 10:59:00', 'instant_courier')['dispatch_on']);
        // 25 October: clocks go back at 01:00 UTC. 11:30 UTC = 11:30 GMT: in time.
        $this->assertSame('2026-10-25', $this->day('2026-10-25 11:30:00', 'instant_courier')['dispatch_on']);
        // The day before (still BST) 11:30 UTC = 12:30 local: next day.
        $this->assertSame('2026-10-25', $this->day('2026-10-24 11:30:00', 'instant_courier')['dispatch_on']);
        // Late on 24 Oct local (23:30 BST = 22:30 UTC) is still 24 Oct locally, so next dispatch is 25 Oct.
        $this->assertSame('2026-10-25', $this->day('2026-10-24 22:30:00', 'instant_courier')['dispatch_on']);
        // 23:30 UTC on 24 Oct is 00:30 BST on 25 Oct: before the cut-off that day.
        $this->assertSame(['2026-10-25', true], [$this->day('2026-10-24 23:30:00', 'instant_courier')['dispatch_on'], $this->day('2026-10-24 23:30:00', 'instant_courier')['made_cutoff']]);
    }

    public function test_service_must_be_set_up_and_access_is_scoped(): void
    {
        $this->assertFalse($this->day('2026-03-04 10:00:00', 'instant_courier')['eligible']);
        $this->assertFalse($this->day('2026-03-04 10:00:00', 'carrier_pigeon')['eligible']);
        $this->actingAs($this->owner)->getJson('/pos/dispatch-cutoffs/preview?branch_id='.$this->branch->id.'&service=royal_mail&at=2026-03-04T14:30:00Z')
            ->assertOk()->assertJsonPath('dispatch_on', '2026-03-04');
        $manager = User::create(['name' => 'M', 'email' => 'dc-m@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        $this->actingAs($manager)->postJson('/pos/dispatch-cutoffs', ['branch_id' => $this->branch->id, 'service' => 'royal_mail', 'cutoff_time' => '16:00', 'dispatch_weekdays' => [1]])->assertForbidden();
        $other = RaShop::create(['name' => 'O', 'slug' => 'o-dc', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $otherOwner = User::create(['name' => 'O', 'email' => 'o-dc@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->actingAs($otherOwner)->getJson('/pos/dispatch-cutoffs/preview?branch_id='.$this->branch->id.'&service=royal_mail')->assertForbidden();
        $this->actingAs($this->owner)->postJson('/pos/dispatch-cutoffs', ['branch_id' => $this->branch->id, 'service' => 'royal_mail', 'cutoff_time' => '25:00', 'dispatch_weekdays' => [1]])->assertStatus(422);
    }

    public function test_settings_page_saves_rules_and_preview_reads_local_time(): void
    {
        $this->actingAs($this->owner)->get('/pos/dispatch-cutoffs')->assertOk()->assertSee('Dispatch cut-off times')->assertSee('Not set up yet.');
        $this->actingAs($this->owner)->postJson('/pos/dispatch-cutoffs', ['branch_id' => $this->branch->id, 'service' => 'royal_mail', 'cutoff_time' => '15:00',
            'dispatch_weekdays' => ['1', '2', '3', '4', '5'], 'timezone' => 'Europe/London', 'enabled' => '1'])->assertOk();
        $this->actingAs($this->owner)->get('/pos/dispatch-cutoffs')->assertSee('value="15:00"', false);
        // Monday 2 March 2026, 14:59 UK time (GMT) makes the cut-off; the form sends the zone name with the local time.
        $this->actingAs($this->owner)->getJson('/pos/dispatch-cutoffs/preview?branch_id='.$this->branch->id.'&service=royal_mail&at='.urlencode('2026-03-02T14:59:00 Europe/London'))
            ->assertOk()->assertJsonPath('dispatch_on', '2026-03-02')->assertJsonPath('made_cutoff', true);
        $this->actingAs($this->owner)->getJson('/pos/dispatch-cutoffs/preview?branch_id='.$this->branch->id.'&service=royal_mail&at='.urlencode('2026-03-02T15:00:00 Europe/London'))
            ->assertOk()->assertJsonPath('dispatch_on', '2026-03-03');
    }
}
