<?php
declare(strict_types=1);

namespace RepairAccess\CallerImport;

use DateTimeImmutable;
use InvalidArgumentException;

/** Projection of authorized, completed single-day ledger entries. No report bytes or call data. */
final class Coverage
{
    public static function summarize(Scope $scope, DateTimeImmutable $now, iterable $completed): array
    {
        $today = $now->setTimezone($scope->binding->timeZone)->setTime(0, 0);
        $days = [];
        for ($i = 7; $i > 0; --$i) {
            $days[$today->modify("-$i days")->format('Y-m-d')] = null;
        }
        foreach ($completed as $entry) {
            $source = $entry['scope'] ?? null;
            $report = $entry['report'] ?? null;
            $revision = $entry['revision'] ?? null;
            $counts = $entry['counts'] ?? null;
            if (!$source instanceof Scope || !$scope->matches($source)
                || !$report instanceof ReportMetadata || $report->from !== $report->to
                || !is_int($revision) || $revision < 1 || !is_array($counts)) {
                throw new InvalidArgumentException('invalid_coverage');
            }
            $day = $report->from;
            if (!array_key_exists($day, $days)) continue;
            $prior = $days[$day];
            if ($prior && $prior['revision'] > $revision) continue;
            $quality = [];
            foreach (['withheld','masked','ambiguous','ambiguous_csv_rows','unmatched',
                      'invalid_or_ambiguous_time_duration','conflict','stale_or_conflict'] as $key) {
                $n = $counts[$key] ?? 0;
                if (!is_int($n) || $n < 0) throw new InvalidArgumentException('invalid_counts');
                $quality[$key] = $n;
            }
            $next = ['revision'=>$revision, 'artifact'=>$report->artifactId, 'counts'=>$quality];
            if ($prior && $prior['revision'] === $revision && $prior !== $next) {
                throw new InvalidArgumentException('ambiguous_revision');
            }
            $days[$day] = $next;
        }
        $covered = array_filter($days);
        $yesterday = array_key_last($days);
        $totals = ['withheld'=>0, 'masked'=>0, 'needs_review'=>0];
        foreach ($covered as $item) {
            foreach ($item['counts'] as $key=>$value) {
                $totals[in_array($key, ['withheld','masked'], true) ? $key : 'needs_review'] += $value;
            }
        }
        return $totals + [
            'latest_day'=>array_key_last($covered),
            'missing_days'=>array_keys(array_diff_key($days, $covered)),
            'yesterday_processed'=>isset($covered[$yesterday]),
            'status'=>!isset($covered[$yesterday]) ? 'pending' : (count($covered) === 7 ? 'complete' : 'gaps'),
        ];
    }
}
