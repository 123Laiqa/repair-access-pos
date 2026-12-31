<?php

namespace App\Services\Phones;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * One list, the same everywhere: a row of buttons, the table, a search box at the foot of each column, and the pages.
 * Searching looks at what the person sees, so "£250" and "Dec" both work.
 */
final class PhoneList
{
    public const ROWS = [25, 50, 100, 200, 500, 1000];
    public const MAX = 20000;

    /**
     * @param array<string, array{0: string, 1?: string}> $cols key => [heading, text|num|money|day|time|none]; none is not searched
     * @param iterable<array> $rows key => value; _to = [key => link]; _do = [[words, link, kind, more]]; _small = [key => words]
     * @param array $more keep: query kept while searching; choices: [name => [words, options, now]]; empty: words
     */
    public static function show(Request $r, string $name, array $cols, iterable $rows, array $more = [])
    {
        $cols = OldWords::columns($r->user(), $name, $cols, is_string($k = $r->route('kind') ?? $r->query('kind')) ? $k : null);
        $d = $r->validate(['f' => 'nullable|array', 'f.*' => 'nullable|string|max:80', 'q' => 'nullable|string|max:80', 's' => 'nullable|string|max:40', 'rows' => 'nullable|integer|in:'.implode(',', self::ROWS), 'format' => 'nullable|in:xlsx,csv', 'page' => 'nullable|integer|min:1']);
        $f = array_filter(array_intersect_key(array_map(fn ($v) => trim((string) $v), $d['f'] ?? []), $cols), 'strlen');
        $q = trim((string) ($d['q'] ?? ''));
        $rows = collect($rows)->filter(function ($row) use ($f, $q, $cols) {
            foreach ($f as $k => $v) if (!self::has(self::said($row, $k, $cols), $v)) return false;
            return $q === '' || self::has(implode(' ', array_map(fn ($k) => self::said($row, $k, $cols), array_keys($cols))), $q);
        })->values();
        // A press on a heading puts the list in that order, a second press turns it round. Empty ones stay last.
        $s = ltrim((string) ($d['s'] ?? ''), '-'); $down = str_starts_with((string) ($d['s'] ?? ''), '-');
        if (!isset($cols[$s]) || ($cols[$s][1] ?? '') === 'none') $s = '';
        if ($s !== '') {
            $as = $cols[$s][1] ?? 'text';
            $rows = $rows->sort(function ($a, $b) use ($s, $as, $down) {
                [$a, $b] = [$a[$s] ?? '', $b[$s] ?? ''];
                if ((string) $a === '' || (string) $b === '') return ((string) $a === '') <=> ((string) $b === '');
                $c = in_array($as, ['num', 'money'], true) ? (float) $a <=> (float) $b : strnatcasecmp((string) $a, (string) $b);
                return $down ? -$c : $c;
            })->values();
        }
        if (!empty($d['format'])) return PhoneSheet::download($name, array_column($cols, 0), $rows->map(fn ($row) => array_map(fn ($k) => ($cols[$k][1] ?? '') === 'money' ? $row[$k] : self::words($row[$k] ?? '', $cols[$k][1] ?? 'text'), array_keys($cols))), $d['format']);
        $n = (int) ($d['rows'] ?? 50);
        $at = min((int) ($d['page'] ?? 1), max(1, (int) ceil($rows->count() / $n)));
        $sum = [];
        foreach ($more['sum'] ?? [] as $k) $sum[$k] = $rows->sum($k);
        return ['cols' => $cols, 'list' => new LengthAwarePaginator($rows->forPage($at, $n)->values(), $rows->count(), $n, $at, ['path' => $r->url(), 'query' => $r->except('page')]), 'f' => $f, 'q' => $q, 'order' => $s === '' ? '' : ($down ? '-' : '').$s, 'n' => $n, 'sum' => $sum,
            'keep' => array_filter(($more['keep'] ?? []) + ['s' => $s === '' ? '' : ($down ? '-' : '').$s], fn ($v) => (string) $v !== ''), 'choices' => $more['choices'] ?? [], 'empty' => $more['empty'] ?? 'Nothing here yet.'];
    }

    private static function said(array $row, string $k, array $cols): string
    {
        return ($cols[$k][1] ?? '') === 'none' ? '' : trim(self::words($row[$k] ?? '', $cols[$k][1] ?? 'text').' '.($row['_small'][$k] ?? ''));
    }

    /** Every word typed is somewhere in the text. Money matches with or without the £ and comma. */
    private static function has(string $text, string $typed): bool
    {
        $text = mb_strtolower($text);
        $bare = str_replace([',', '£'], '', $text);
        // "grade A" finds grade A: the word itself is only the name of the column.
        foreach (preg_split('/\s+/', mb_strtolower($typed), -1, PREG_SPLIT_NO_EMPTY) as $w) if ($w !== 'grade' && !str_contains($text, $w) && !str_contains($bare, str_replace([',', '£'], '', $w))) return false;
        return true;
    }

    public static function words(mixed $v, string $kind): string
    {
        if ($v === null || $v === '') return '';
        return match ($kind) {
            'money' => PhoneTrade::money((int) $v),
            'day' => CarbonImmutable::parse((string) $v)->format('d M Y'),
            'time' => CarbonImmutable::parse((string) $v, 'UTC')->setTimezone('Europe/London')->format('d M y, H:i'),
            default => (string) $v,
        };
    }
}
