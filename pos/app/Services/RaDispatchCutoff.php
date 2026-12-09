<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Works out the dispatch day for an online order from the branch's own
 * local cut-off for the chosen delivery service, its dispatch weekdays and
 * its closure dates. All comparisons use branch-local wall-clock time, so
 * UK clock changes move the UTC instant of the deadline, not the deadline.
 */
final class RaDispatchCutoff
{
    public const SERVICES = ['royal_mail' => 'Royal Mail', 'instant_courier' => 'Instant courier'];
    private const LOOKAHEAD_DAYS = 60;

    public function rule(int $branchId, string $service): ?object
    {
        return DB::table('ra_dispatch_cutoffs')->where('ra_branch_id', $branchId)->where('service', $service)->where('enabled', true)->first();
    }

    /**
     * @return array{eligible:bool, dispatch_on:?string, deadline_local:?string, deadline_utc:?string, made_cutoff:?bool, reason:?string}
     */
    public function dispatchDay(int $branchId, string $service, ?CarbonImmutable $orderedAt = null): array
    {
        $orderedAt ??= CarbonImmutable::now();
        $rule = array_key_exists($service, self::SERVICES) ? $this->rule($branchId, $service) : null;
        if (!$rule) return ['eligible' => false, 'dispatch_on' => null, 'deadline_local' => null, 'deadline_utc' => null, 'made_cutoff' => null,
            'reason' => 'This branch does not dispatch online orders by this service.'];
        $tz = $rule->timezone ?: 'Europe/London';
        $weekdays = array_map('intval', array_filter(explode(',', (string) $rule->dispatch_weekdays)));
        $local = $orderedAt->setTimezone($tz);
        $closures = DB::table('ra_branch_closures')->where('ra_branch_id', $branchId)
            ->whereBetween('closed_on', [$local->toDateString(), $local->addDays(self::LOOKAHEAD_DAYS)->toDateString()])
            ->pluck('closed_on')->map(fn ($d) => substr((string) $d, 0, 10))->flip();
        $working = fn (CarbonImmutable $day) => in_array($day->isoWeekday(), $weekdays, true) && !$closures->has($day->toDateString());
        [$h, $m] = array_map('intval', explode(':', $rule->cutoff_time));
        $deadline = fn (CarbonImmutable $day) => CarbonImmutable::create($day->year, $day->month, $day->day, $h, $m, 0, $tz);

        $today = $local->startOfDay();
        $madeCutoff = $working($today) && $local->lt($deadline($today));
        $day = $madeCutoff ? $today : $today->addDay();
        for ($i = 0; !$working($day); $i++) {
            if ($i >= self::LOOKAHEAD_DAYS) {
                return ['eligible' => false, 'dispatch_on' => null, 'deadline_local' => null, 'deadline_utc' => null, 'made_cutoff' => false,
                    'reason' => 'No dispatch day is open in the next '.self::LOOKAHEAD_DAYS.' days.'];
            }
            $day = $day->addDay();
        }
        $d = $deadline($day);
        return ['eligible' => true, 'dispatch_on' => $day->toDateString(), 'deadline_local' => $d->format('Y-m-d\TH:i:sP'),
            'deadline_utc' => $d->utc()->format('Y-m-d\TH:i:s\Z'), 'made_cutoff' => $madeCutoff, 'reason' => null];
    }

    public function save(int $shop, int $branch, int $actor, string $service, array $in): object
    {
        if (!array_key_exists($service, self::SERVICES)) throw ValidationException::withMessages(['service' => 'Unknown delivery service.']);
        $days = array_values(array_unique(array_map('intval', $in['dispatch_weekdays'])));
        sort($days);
        if (!$days || array_diff($days, [1, 2, 3, 4, 5, 6, 7])) throw ValidationException::withMessages(['dispatch_weekdays' => 'Choose at least one dispatch day.']);
        DB::table('ra_dispatch_cutoffs')->updateOrInsert(['ra_branch_id' => $branch, 'service' => $service], [
            'ra_shop_id' => $shop, 'cutoff_time' => $in['cutoff_time'], 'dispatch_weekdays' => implode(',', $days),
            'timezone' => $in['timezone'] ?? 'Europe/London', 'enabled' => (bool) ($in['enabled'] ?? true), 'updated_by' => $actor,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'dispatch_cutoff.saved',
            'details' => json_encode(['branch_id' => $branch, 'service' => $service, 'cutoff_time' => $in['cutoff_time'], 'weekdays' => $days]),
            'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_dispatch_cutoffs')->where('ra_branch_id', $branch)->where('service', $service)->first();
    }
}
