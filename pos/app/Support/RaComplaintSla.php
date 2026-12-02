<?php
namespace App\Support;

use Carbon\CarbonImmutable;

/** England and Wales bank-holiday SLA indicator, no customer notifications or sanctions. */
final class RaComplaintSla
{
    private const HOLIDAYS = [
        '2026-01-01','2026-04-03','2026-04-06','2026-05-04','2026-05-25','2026-08-31','2026-12-25','2026-12-28',
        '2027-01-01','2027-03-26','2027-03-29','2027-05-03','2027-05-31','2027-08-30','2027-12-27','2027-12-28',
        '2028-01-03','2028-04-14','2028-04-17','2028-05-01','2028-05-29','2028-08-28','2028-12-25','2028-12-26'
    ];

    public static function deadline($created, int $days): ?CarbonImmutable
    {
        if (!$created) return null;
        $date = CarbonImmutable::parse($created, 'UTC')->setTimezone('Europe/London')->startOfDay();
        if ((int)$date->year < 2026 || (int)$date->year > 2028) return null;
        $count = 0;
        for ($n=0; $n<20; $n++) {
            $date = $date->addDay();
            if ((int)$date->year > 2028) return null;
            if ($date->isWeekend() || in_array($date->format('Y-m-d'), self::HOLIDAYS, true)) continue;
            if (++$count === $days) return $date->setTime(17,0);
        }
        return null;
    }

    public static function status(object $case): array
    {
        $first = self::deadline($case->created_at,2);
        $resolve = self::deadline($case->created_at,5);
        $now = CarbonImmutable::now('Europe/London');
        $needsReply = empty($case->first_responded_at);
        $resolved = in_array($case->status,['resolved','closed'],true);
        return [
            'first_due' => $first?->format('d M Y, H:i T'),
            'resolution_due' => $resolve?->format('d M Y, H:i T'),
            'first_overdue' => $needsReply && $first !== null && $now->greaterThan($first),
            'resolution_overdue' => !$resolved && $resolve !== null && $now->greaterThan($resolve),
            'first_done' => !$needsReply,
            'resolution_done' => $resolved,
        ];
    }
}
