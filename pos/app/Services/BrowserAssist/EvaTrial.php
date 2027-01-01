<?php

namespace App\Services\BrowserAssist;

use App\Models\User;
use App\Services\RaBrowserAssist;
use Illuminate\Support\Facades\DB;

/** Offline only. One shared ledger row, created by the test harness. No transport or paid fallback. */
final class EvaTrial
{
    private const MODEL = 'claude-sonnet-5-6';

    private const MODES = ['tab_ms', 'cloud_ms'];

    public function __construct(private RaBrowserAssist $assist) {}

    private function authorize(User $actor, int $id, string $mode): int
    {
        abort_unless(app()->environment('testing') && config('ra_browser_assist.eva_trial') === true, 403);
        $user = $actor->fresh();
        $session = $this->assist->find($id);
        abort_unless($user && $user->ra_role === $actor->ra_role && RaBrowserAssist::canHelp($user)
            && $user->ra_shop_id && RaBrowserAssist::settings()->ai_enabled
            && $session && $session->controller === 'ai' && $session->can_view && ! $session->can_screen
            && (int) $session->created_by === (int) $user->id
            && (int) $session->ra_shop_id === (int) $user->ra_shop_id
            && now()->lt($session->expires_at) && in_array($mode, self::MODES, true), 403);

        return (int) $user->ra_shop_id;
    }

    /** Only fixed inputs leave the policy layer. Never include DOM, form values, URLs or screenshots. */
    public static function request(): array
    {
        return [
            'model' => self::MODEL, 'max_tokens' => 128,
            'messages' => [['role' => 'user', 'content' => 'Suggest a safe step on the synthetic inventory fixture.']],
            'tools' => [['name' => 'eva_step', 'description' => 'Count rows or scroll down once.',
                'input_schema' => ['type' => 'object', 'additionalProperties' => false,
                    'properties' => ['kind' => ['type' => 'string', 'enum' => ['read_page', 'scroll']]],
                    'required' => ['kind']]]],
        ];
    }

    /** Reserve before the simulated request. Unknown usage keeps the entire hold. */
    public function simulate(User $actor, int $id, string $mode, array $fixture, int $durationMs, bool $approved): string
    {
        $shop = $this->authorize($actor, $id, $mode);
        $limits = config('ra_browser_assist.trial_limits');
        $shops = $limits['shops'] ?? [];
        abort_unless(is_array($shops) && count($shops) <= 20 && isset($shops[$shop]), 403);
        $global = $limits['global'] ?? [];
        $reserve = $limits['crm_tokens'] ?? null;
        $max = $limits['request_tokens'] ?? null;
        foreach ([$global, $shops[$shop]] as $caps) {
            foreach (['tokens', ...self::MODES] as $key) {
                abort_unless(is_int($caps[$key] ?? null) && $caps[$key] >= 0, 403);
            }
        }
        abort_unless(is_int($reserve) && $reserve > 0 && $reserve <= $global['tokens']
            && is_int($max) && $max > 0 && $durationMs > 0, 403);
        $global['tokens'] -= $reserve;
        $hold = ['tokens' => $max, $mode => $durationMs];
        $this->update($shop, function (&$usage, $scope, $stopped) use ($global, $shops, $shop, $hold, $id, $mode) {
            abort_if($stopped, 429);
            if ($scope === 'global') {
                $usage['sessions'][$id] ??= [$shop, $mode];
                abort_unless($usage['sessions'][$id] === [$shop, $mode], 403);
            }
            $cap = $scope === 'global' ? $global : $shops[$shop];
            foreach ($hold as $key => $amount) {
                abort_if($amount > $cap[$key] - ($usage[$key] ?? 0), 429);
                $usage[$key] = ($usage[$key] ?? 0) + $amount;
            }
        });

        $usage = $fixture['usage'] ?? [];
        abort_unless(is_array($usage), 502);
        $actual = [];
        foreach (['input_tokens', 'output_tokens', 'cache_creation_input_tokens', 'cache_read_input_tokens'] as $field) {
            $value = array_key_exists($field, $usage) ? $usage[$field] : (str_starts_with($field, 'cache_') ? 0 : null);
            abort_unless(is_int($value) && $value >= 0, 502);
            $actual[$field] = $value;
        }
        $total = array_sum($actual);
        abort_unless($total > 0, 502);
        $this->update($shop, function (&$usage) use ($actual, $max, $total) {
            $usage['tokens'] += $total - $max;
            foreach ($actual as $field => $value) {
                $usage[$field] = ($usage[$field] ?? 0) + $value;
            }
        }, $total > $max);
        abort_if($total > $max, 429);

        $this->authorize($actor, $id, $mode);
        abort_if(DB::table('eva_test_budget')->where('id', 1)->value('stopped') != 0, 429);
        $parts = $fixture['content'] ?? [];
        abort_unless(is_array($parts), 403);
        $call = $parts[0] ?? [];
        $kind = $call['input']['kind'] ?? null;
        abort_unless(($fixture['model'] ?? null) === self::MODEL && ($fixture['stop_reason'] ?? null) === 'tool_use'
            && count($parts) === 1 && ($call['type'] ?? null) === 'tool_use' && ($call['name'] ?? null) === 'eva_step'
            && ($call['input'] ?? null) === ['kind' => $kind] && in_array($kind, ['read_page', 'scroll'], true), 403);
        abort_if($kind === 'scroll' && (! $approved || ! $this->assist->find($id)->can_control), 403);

        return $kind;
    }

    private function update(int $shop, callable $change, bool $stop = false): void
    {
        DB::transaction(function () use ($shop, $change, $stop) {
            $row = DB::table('eva_test_budget')->where('id', 1)->lockForUpdate()->first();
            abort_unless($row, 403);
            $data = json_decode($row->usage, true, flags: JSON_THROW_ON_ERROR);
            foreach (['global', $shop] as $scope) {
                $data[$scope] ??= [];
                $change($data[$scope], $scope, $row->stopped);
            }
            DB::table('eva_test_budget')->where('id', 1)->update([
                'usage' => json_encode($data, JSON_THROW_ON_ERROR), 'stopped' => $stop || $row->stopped,
            ]);
        });
    }
}
