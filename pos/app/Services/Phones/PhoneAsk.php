<?php

namespace App\Services\Phones;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Reads a typed question about sales with plain word rules. Nothing leaves the POS and no AI is used, so it always answers from the shop's own records. */
final class PhoneAsk
{
    public const SHOW = ['total' => 'Sales', 'profit' => 'Profit', 'items' => 'Items sold', 'cost' => 'Cost', 'returned' => 'Returned'];
    public const BY = ['customer' => 'Customer', 'model' => 'Model', 'make' => 'Make', 'capacity' => 'Capacity', 'grade' => 'Grade', 'colour' => 'Colour', 'type' => 'Sale type', 'staff' => 'Staff', 'day' => 'Day', 'weekday' => 'Day of the week', 'month' => 'Month'];
    /** Words of the question itself, never a name. */
    private const PLAIN = ['a', 'all', 'and', 'best', 'biggest', 'bought', 'by', 'capacity', 'colour', 'cost', 'costs', 'count', 'customer', 'customers', 'daily', 'day', 'days', 'did', 'each', 'every', 'first', 'for', 'from', 'grade', 'grades', 'highest', 'how', 'i', 'in', 'is', 'item', 'items', 'last', 'made', 'make', 'makes', 'many', 'me', 'model', 'models', 'month', 'monthly', 'months', 'most', 'much', 'my', 'number', 'of', 'on', 'only', 'past', 'per', 'phone', 'phones', 'profit', 'profits', 'returned', 'returns', 'sale', 'sales', 'seller', 'sellers', 'selling', 'show', 'since', 'sold', 'staff', 'the', 'this', 'to', 'today', 'top', 'total', 'type', 'types', 'was', 'we', 'week', 'weeks', 'were', 'what', 'which', 'who', 'with', 'year', 'yesterday'];
    private const MONTHS = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];

    /** @return array{show: string, by: string, from: string, to: string, top: int, only: string} */
    public static function read(string $q): array
    {
        $t = ' '.preg_replace('/[^a-z0-9 ]+/', ' ', mb_strtolower($q)).' ';
        $has = fn (string $re) => (bool) preg_match("/\\b(?:$re)\\b/", $t);
        $show = $has('profit|profits|profitable|margin|earned|earn|made') ? 'profit' : ($has('returned|returns|refunded|refunds') ? 'returned' : ($has('how many|number|quantity|units|count|best selling|best seller|best sellers|bestselling') ? 'items' : ($has('cost|costs|spent') ? 'cost' : 'total')));
        $by = match (true) {
            $has('weekday|weekdays|day of the week|which day') => 'weekday', $has('by month|per month|each month|monthly|every month|which month') => 'month', $has('by day|per day|each day|daily|every day') => 'day',
            $has('staff|employee|employees|who sold|seller|sellers') => 'staff', $has('customer|customers|buyer|buyers|client|clients|who') => 'customer', $has('sale type|sale types|channel|channels|back market|wholesale') => 'type',
            $has('grade|grades|condition') => 'grade', $has('colour|colours|color') => 'colour', $has('capacity|storage|size|sizes') => 'capacity', $has('make|makes|brand|brands|manufacturer') => 'make', default => 'model',
        };
        $now = CarbonImmutable::now('Europe/London');
        [$from, $to] = [$now->subDays(29), $now];
        if ($has('today')) $from = $now;
        elseif ($has('yesterday')) $from = $to = $now->subDay();
        elseif ($has('this week')) $from = $now->startOfWeek();
        elseif ($has('last week')) [$from, $to] = [$now->subWeek()->startOfWeek(), $now->subWeek()->endOfWeek()];
        elseif ($has('this month')) $from = $now->startOfMonth();
        elseif ($has('last month')) [$from, $to] = [$now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()];
        elseif ($has('this year')) $from = $now->startOfYear();
        elseif ($has('last year')) [$from, $to] = [$now->subYear()->startOfYear(), $now->subYear()->endOfYear()];
        elseif (preg_match('/\b(?:last|past) (\d{1,3}) (day|week|month)s?\b/', $t, $m)) $from = match ($m[2]) { 'day' => $now->subDays(max(0, (int) $m[1] - 1)), 'week' => $now->subWeeks((int) $m[1]), default => $now->subMonthsNoOverflow(min(24, (int) $m[1])) };
        elseif (preg_match('/\b(?:in|for|during|since) ('.implode('|', self::MONTHS).')(?: (20\d\d))?\b/', $t, $m)) {
            $n = array_search($m[1], self::MONTHS, true) + 1;
            $y = (int) ($m[2] ?? 0) ?: ($n > $now->month ? $now->year - 1 : $now->year);
            $from = $now->setDate($y, $n, 1);
            $to = str_contains($t, ' since ') ? $now : $from->endOfMonth();
        }
        $top = preg_match('/\b(?:top|best|first) (\d{1,3})\b/', $t, $m) ? max(1, min(200, (int) $m[1])) : 0;
        return ['show' => $show, 'by' => $by, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'top' => $top, 'only' => ''];
    }

    /** A make, model, grade, colour, sale type or customer named in the question: "profit on iPhone 13 last month". */
    public static function named(string $q, Collection $facts): string
    {
        $plain = fn ($v) => trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower((string) $v)));
        $words = explode(' ', $plain($q));
        $names = [];
        foreach (['customer', 'model', 'make', 'type', 'colour', 'staff'] as $k) foreach ($facts->pluck($k)->unique()->filter() as $v) $names[$plain($v)] = (string) $v;
        // The longest run of words that is a name, or part of one: "corner phones", "iphone 13", "iphone".
        foreach ([true, false] as $whole) for ($n = min(6, count($words)); $n > 0; $n--) for ($i = 0; $i + $n <= count($words); $i++) {
            $some = array_slice($words, $i, $n);
            $run = implode(' ', $some);
            if (!array_diff($some, self::PLAIN) || !preg_match('/\p{L}{3}/u', $run)) continue;
            if ($whole) { if (isset($names[$run])) return $names[$run]; continue; }
            if (in_array($some[0], self::PLAIN, true) || in_array(end($some), self::PLAIN, true)) continue;
            foreach ($names as $w => $v) if (str_contains(" $w ", " $run ")) return $run;
        }
        return '';
    }

    /** @return list<array{0: string, 1: int}> */
    public static function answer(Collection $facts, array $a): array
    {
        if ($a['only'] !== '') { $w = mb_strtolower($a['only']); $facts = $facts->filter(fn ($f) => collect(['customer', 'make', 'model', 'capacity', 'grade', 'colour', 'type', 'staff'])->contains(fn ($k) => str_contains(mb_strtolower((string) $f->$k), $w))); }
        $time = in_array($a['by'], ['day', 'weekday', 'month'], true);
        $key = fn ($f) => match ($a['by']) { 'day' => $f->on->format('Y-m-d'), 'weekday' => $f->on->format('N'), 'month' => $f->on->format('Y-m'), default => (string) $f->{$a['by']} };
        $sum = fn ($g) => (int) $g->sum(fn ($f) => match ($a['show']) { 'items' => $f->qty, 'cost' => $f->cost, 'returned' => $f->qty < 0 ? -$f->gross : 0, 'profit' => $f->profit, default => $f->gross });
        $rows = $facts->groupBy($key)->map($sum);
        $rows = $time ? $rows->sortKeys() : $rows->sortDesc();
        $none = ['customer' => 'Walk-in', 'type' => 'Till sale'][$a['by']] ?? 'Not set';
        $rows = $rows->filter(fn ($n) => $n !== 0)->map(fn ($n, $k) => [match (true) { $a['by'] === 'day' => CarbonImmutable::parse($k)->format('D d M Y'), $a['by'] === 'month' => CarbonImmutable::parse($k.'-01')->format('F Y'), $a['by'] === 'weekday' => ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'][(int) $k], default => (string) $k !== '' ? (string) $k : $none }, $n])->values();
        return ($a['top'] && !$time ? $rows->take($a['top']) : $rows)->all();
    }
}
