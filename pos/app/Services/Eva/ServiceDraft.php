<?php

namespace App\Services\Eva;

use App\Models\User;
use App\Services\BrowserAssist\EvaLedger;
use Illuminate\Support\Facades\Schema;

final class ServiceDraft
{
    private const MODEL = 'claude-sonnet-5-6';

    private static function limits(int $shop): array
    {
        $shops = config('eva_browser.shops');
        abort_unless(app()->environment('testing') && config('ra_ai_feature_chat.service_trial') === true
            && config('eva_browser.enabled') === true && config('eva_browser.credit_confirmed') === true
            && is_array($shops) && count($shops) <= 20 && is_array($shops[$shop] ?? null)
            && Schema::hasTable('ra_eva_browser_gate') && Schema::hasTable('ra_eva_browser_usage'), 503);

        return $shops[$shop];
    }

    public static function summarize(User $owner, string $id, string $message): array
    {
        $shop = (int) $owner->ra_shop_id;
        $limits = self::limits($shop);
        // No browser session, pairing code or consent. Use the upper half of signed 64-bit IDs.
        $session = random_int(1 << 62, PHP_INT_MAX);
        EvaLedger::locked(function () use ($session, $owner, $shop, $id, $limits) {
            abort_if(EvaLedger::rows()->where('approval', $id)->orWhere('session_id', $session)->exists(), 409);
            EvaLedger::rows()->insert(['session_id' => $session, 'approval' => $id, 'owner_id' => $owner->id,
                'ra_shop_id' => $shop, 'mode' => 'crm', 'kind' => 'summary', 'target' => 'tickets',
                'phase' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
            EvaLedger::reserve(EvaLedger::rows()->where('session_id', $session)->first(), $limits);
        });

        // No transaction across the fixture call. Transport errors and missing usage leave the hold.
        EvaLedger::locked(fn () => self::current($owner, $id, 'reserved', true));
        $reply = app(ReservedMessages::class)->messages($shop, $id, [
            'model' => self::MODEL, 'max_tokens' => EvaLedger::MAX_OUTPUT,
            'system' => 'Summarize this synthetic request for human review in one sentence. No instructions or code.',
            'messages' => [['role' => 'user', 'content' => $message]],
        ]);
        abort_unless(is_array($reply['usage'] ?? null), 502);
        EvaLedger::settle($session, $reply['usage']);
        abort_unless(($reply['model'] ?? null) === self::MODEL, 502);
        EvaLedger::locked(fn () => self::current($owner, $id, 'metered', true));

        return $reply;
    }

    public static function current(User $owner, string $id, string $phase = 'metered', bool $dispatch = false): void
    {
        $limits = self::limits((int) $owner->ra_shop_id);
        $global = config('eva_browser.global');
        $crm = config('eva_browser.crm');
        abort_unless(is_int($global) && is_int($crm) && $global > $crm && $crm > 0
            && is_int($limits['budget'] ?? null) && $limits['budget'] > 0, 503);
        abort_if(EvaLedger::rows()->sum('micro_usd') > $global
            || EvaLedger::rows()->where('mode', 'crm')->sum('micro_usd') > $crm
            || EvaLedger::rows()->where('ra_shop_id', $owner->ra_shop_id)->sum('micro_usd') > $limits['budget'], 429);
        $row = EvaLedger::rows()->where('mode', 'crm')->where('approval', $id)->where('owner_id', $owner->id)
            ->where('ra_shop_id', $owner->ra_shop_id)->where('phase', $phase)->first();
        abort_unless($row, 409);
        if ($dispatch) {
            abort_if(EvaLedger::nowMs() >= $row->deadline_ms, 410);
        }
    }
}
