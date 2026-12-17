<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;

final class RaFeaturePreferences
{
    public function apply(int $shop, int $actor, array $changes, ?array $proposal = null, array $audit = []): array
    {
        return DB::transaction(function () use ($shop, $actor, $changes, $proposal, $audit) {
            abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->lockForUpdate()->first(), 403);
            $before = RaShopFeatures::states($shop);
            if ($proposal !== null) {
                abort_unless($proposal == $this->preview($before, $changes), 409, 'Feature settings changed. Please request a new preview.');
            }
            foreach ($changes as $feature => $enabled) {
                abort_if($enabled && !$before[$feature]['entitled'], 403, 'This feature is outside your plan.');
                DB::table('ra_feature_preferences')->upsert(
                    [['ra_shop_id' => $shop, 'feature' => $feature, 'enabled' => $enabled]],
                    ['ra_shop_id', 'feature'], ['enabled']
                );
            }
            $effects = $this->effects($before, RaShopFeatures::states($shop), $changes);
            $switch = count($changes) === 1
                ? ['feature' => array_key_first($changes), 'enabled' => reset($changes)]
                : ['changes' => $changes];
            DB::table('ra_audit_logs')->insert([
                'actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'feature.preference_changed',
                'details' => json_encode($switch + $effects + $audit, JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return $effects;
        }, 3);
    }

    public function preview(array $before, array $changes): array
    {
        $after = RaShopFeatures::previewPreferences($before, $changes);
        $rows = [];
        foreach ($changes as $key => $enabled) {
            $rows[$key] = [
                'name' => $before[$key]['name'], 'description' => $before[$key]['description'],
                'current' => $before[$key]['enabled'], 'preferred' => $before[$key]['preferred'],
                'desired' => $enabled, 'effective' => $after[$key]['enabled'],
                'entitled' => $before[$key]['entitled'], 'paused_by' => $after[$key]['paused_by'],
            ];
        }
        return ['features' => $rows] + $this->effects($before, $after, $changes);
    }

    private function effects(array $before, array $after, array $changes): array
    {
        $paused = $resumed = [];
        foreach (array_diff_key($after, $changes) as $key => $state) {
            if ($before[$key]['enabled'] && !$state['enabled']) {
                $paused[] = $key;
            } elseif (!$before[$key]['enabled'] && $state['enabled']) {
                $resumed[] = $key;
            }
        }
        return ['paused' => $paused, 'resumed' => $resumed];
    }
}
