<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Marketing idea filters: topic, sales channel and branch, alone or together.
 * Tips may carry optional `topic`, `channels` (list) and `branch_ids` (list);
 * a tip without them is general, for every channel and branch. A tip limited
 * to branches is shown only to staff of one of those branches.
 */
final class RaTipFilters
{
    public const CHANNEL_LABELS = ['in_store' => 'In store', 'website' => 'Website', 'social' => 'Social media',
        'email' => 'Email', 'marketplace' => 'Marketplaces', 'local' => 'Local community'];

    /** @param Collection<int,array> $tips @param list<int> $permittedBranches */
    public static function permitted(Collection $tips, array $permittedBranches): Collection
    {
        return $tips->filter(function ($t) use ($permittedBranches) {
            $ids = self::branchIds($t);
            return $ids === [] || array_intersect($ids, $permittedBranches) !== [];
        })->values();
    }

    /** @param array{topic?:?string,channel?:?string,branch_id?:?int} $f */
    public static function apply(Collection $tips, array $f): Collection
    {
        $topic = isset($f['topic']) && $f['topic'] !== '' ? mb_strtolower((string) $f['topic']) : null;
        $channel = isset($f['channel']) && $f['channel'] !== '' ? (string) $f['channel'] : null;
        $branch = isset($f['branch_id']) && $f['branch_id'] !== '' && $f['branch_id'] !== null ? (int) $f['branch_id'] : null;
        return $tips->filter(function ($t) use ($topic, $channel, $branch) {
            if ($topic !== null && mb_strtolower(self::topic($t)) !== $topic) return false;
            if ($channel !== null) {
                $channels = self::channels($t);
                if ($channels !== [] && !in_array($channel, $channels, true)) return false;
            }
            if ($branch !== null) {
                $ids = self::branchIds($t);
                if ($ids !== [] && !in_array($branch, $ids, true)) return false;
            }
            return true;
        })->values();
    }

    public static function options(Collection $tips): array
    {
        $topics = $tips->map(fn ($t) => self::topic($t))->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
        $channels = $tips->flatMap(fn ($t) => self::channels($t))->unique()->sort()->values()
            ->mapWithKeys(fn ($c) => [$c => self::CHANNEL_LABELS[$c] ?? ucfirst(str_replace('_', ' ', $c))])->all();
        return ['topics' => $topics, 'channels' => $channels];
    }

    public static function topic($t): string
    {
        $topic = is_array($t) ? trim((string) ($t['topic'] ?? '')) : '';
        return $topic === '' ? 'General' : mb_substr($topic, 0, 60);
    }

    /** @return list<string> */
    public static function channels($t): array
    {
        $c = is_array($t) ? ($t['channels'] ?? []) : [];
        return is_array($c) ? array_values(array_filter(array_map(fn ($v) => is_string($v) ? preg_replace('/[^a-z_]/', '', strtolower($v)) : '', $c))) : [];
    }

    /** @return list<int> */
    public static function branchIds($t): array
    {
        $b = is_array($t) ? ($t['branch_ids'] ?? []) : [];
        return is_array($b) ? array_values(array_filter(array_map('intval', $b), fn ($v) => $v > 0)) : [];
    }
}
