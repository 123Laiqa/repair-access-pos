<?php

namespace App\Services\BrowserAssist;

use App\Models\User;
use App\Services\RaBrowserAssist;
use App\Services\RaPlatformAccounts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class EvaBrowser
{
    public function __construct(private RaBrowserAssist $assist, private EvaClaude $claude, private EvaCloud $cloud) {}

    public static function scoped(?User $owner): bool
    {
        return config('eva_browser.enabled') === true && $owner
            && isset(config('eva_browser.shops')[$owner->ra_shop_id]);
    }

    public static function available(?User $owner): bool
    {
        $shops = config('eva_browser.shops');

        return self::scoped($owner) && config('eva_browser.credit_confirmed') === true
            && is_array($shops) && count($shops) <= 20 && $owner && $owner->ra_role === 'owner'
            && RaBrowserAssist::canHelp($owner)
            && RaBrowserAssist::settings()->ai_enabled && Schema::hasTable('ra_eva_browser_usage')
            && DB::table('ra_shops')->where('id', $owner->ra_shop_id)->where('status', 'approved')->exists();
    }

    private function policy(User $owner, string $mode, string $kind, string $target): array
    {
        abort_unless(self::available($owner) && in_array($mode, ['tab', 'cloud'], true) && config('eva_browser.'.$mode) === true, 403);
        $shop = config('eva_browser.shops')[$owner->ra_shop_id];
        abort_unless(($shop[$mode.'_url'] ?? null) === $target && strlen($target) <= 255 &&
            preg_match('~\Ahttps://[a-z0-9.-]+\.[a-z]{2,}/[a-zA-Z0-9/_-]*\z~D', $target)
            && in_array($kind, $mode === 'tab' ? ['read_page', 'scroll'] : ['read_page'], true), 403);
        if ($mode === 'cloud') {
            $this->cloud->ready();
        }

        return $shop;
    }

    public function approve(User $owner, array $d): array
    {
        $this->policy($owner, $d['mode'], $d['kind'], $d['target']);

        return EvaLedger::locked(function () use ($owner, $d) {
            abort_if(EvaLedger::rows()->where('approval', $d['approval'])->exists(), 409);
            [$s, $code] = $this->assist->create($owner, 'ai', 'Eva '.$d['mode'].' / '.$d['kind']);
            DB::table('ra_browser_assist_sessions')->where('id', $s->id)->update(['controller' => 'eva_'.$d['mode']]);
            EvaLedger::rows()->insert(['session_id' => $s->id, 'owner_id' => $owner->id, 'ra_shop_id' => $owner->ra_shop_id,
                'mode' => $d['mode'], 'kind' => $d['kind'], 'target' => $d['target'], 'approval' => $d['approval'],
                'phase' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
            if ($d['mode'] === 'cloud') {
                [$paired] = $this->assist->pair($code, 'eva_cloud');
                $this->expireSoon($paired->id);
            }

            return [$s->id, $d['mode'] === 'tab' ? $code : null];
        });
    }

    private function current(int $id, string $phase): array
    {
        $row = EvaLedger::rows()->where('session_id', $id)->where('phase', $phase)->first();
        abort_unless($row, 409);
        $owner = User::find($row->owner_id);
        abort_unless($owner && (int) $owner->ra_shop_id === (int) $row->ra_shop_id, 403);
        $shop = $this->policy($owner, $row->mode, $row->kind, $row->target);
        DB::table('ra_browser_assist_sessions')->where('id', $id)->lockForUpdate()->first();
        $s = $this->assist->forHelper($owner, $id);
        abort_unless($s->controller === 'eva_'.$row->mode && (int) $s->created_by === (int) $owner->id, 403);
        abort_unless($s->status === 'paired' && now()->lt($s->expires_at) &&
            (! $row->deadline_ms || EvaLedger::nowMs() < $row->deadline_ms), 410);
        if ($phase !== 'approved') {
            abort_unless($s->can_view && ! $s->can_screen && ($row->kind !== 'scroll' || $s->can_control), 403);
        }

        return [$row, $s, $shop];
    }

    private function expireSoon(int $id): void
    {
        DB::table('ra_browser_assist_sessions')->where('id', $id)->where('status', 'paired')
            ->update(['expires_at' => now()->addSeconds(30)]);
    }

    public function pair(string $code): array
    {
        return EvaLedger::locked(function () use ($code) {
            [$s, $token] = $this->assist->pair($code, 'eva_tab');
            $this->expireSoon($s->id);
            [$row] = $this->current($s->id, 'approved');

            return ['token' => $token, 'target' => $row->target, 'kind' => $row->kind,
                'shop' => DB::table('ra_shops')->where('id', $row->ra_shop_id)->value('name')];
        });
    }

    public function run(int $id, string $mode, string $target, bool $control): array
    {
        $row = EvaLedger::locked(function () use ($id, $mode, $target, $control) {
            [$row, $s, $shop] = $this->current($id, 'approved');
            abort_unless($row->mode === $mode && $row->target === $target && $control === ($row->kind === 'scroll'), 403);
            abort_unless(RaPlatformAccounts::get('anthropic', 'api_key'), 503);
            EvaLedger::reserve($row, $shop);
            $this->assist->consent($s, true, $control);

            return $row;
        });
        try {
            EvaLedger::locked(fn () => $this->current($id, 'reserved'));
            $this->claude->authorize($id, $row->kind);
            $lease = EvaLedger::locked(function () use ($id) {
                [$r, $session] = $this->current($id, 'metered');
                EvaLedger::rows()->where('session_id', $id)->update(['phase' => 'sent', 'updated_at' => now()]);

                $expires = Carbon::parse($session->expires_at)->getTimestampMs();

                return ['kind' => $r->kind, 'remaining_ms' => min($expires, $r->deadline_ms) - EvaLedger::nowMs()];
            });
            if ($mode === 'tab') {
                return $lease;
            }
            $start = hrtime(true);
            $count = $this->cloud->count($target, $lease['remaining_ms']);
            $this->finish($id, $count, (int) ceil((hrtime(true) - $start) / 1000000));

            return ['rows' => $count];
        } catch (\Throwable $e) {
            $this->assist->end($this->assist->find($id), 'helper');
            throw $e;
        }
    }

    public function finish(int $id, ?int $count, ?int $runtime = null): void
    {
        EvaLedger::locked(function () use ($id, $count, $runtime) {
            [$row, $s] = $this->current($id, 'sent');
            abort_unless(($row->mode === 'cloud') === ($runtime !== null) && ($row->kind === 'read_page') === ($count !== null)
                && ($count === null || ($count >= 0 && $count <= 1000000)), 422);
            $ms = $runtime ?? (EvaLedger::nowMs() - $row->started_ms);
            abort_if($ms < 0 || $ms > EvaLedger::LEASE, 410);
            EvaLedger::rows()->where('session_id', $id)->update(['phase' => 'done', 'row_count' => $count,
                $row->mode.'_ms' => max(1, $ms), 'updated_at' => now()]);
            $this->assist->end($s, 'helper');
        });
    }
}
