<?php

namespace App\Services\AgentPro;

use App\Services\RaPrivacyLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A single page-local reminder. No queue, bell, phone push or marketplace calls. */
final class EvaMarketplaceAdvice
{
    private const TABLE = 'ra_eva_marketplace_advice';
    public const DAYS = 30;

    private static function available(object $user): bool
    {
        $shop = (int) $user->ra_shop_id;
        $shops = trim((string) config('ra_eva_reminders.marketplace_shops'));
        return $shop > 0 && $user->ra_role === 'owner'
            && in_array((string) $shop, array_map('trim', explode(',', $shops)), true)
            && EvaReminders::on($user) && Schema::hasTable(self::TABLE)
            && !in_array($shop, RaPrivacyLock::lockedShops())
            && DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists();
    }

    private static function scope(object $user): array
    {
        return ['ra_shop_id' => $user->ra_shop_id, 'user_id' => $user->id];
    }

    /** One outstanding item stays visible until acknowledged. Never catch up missed periods. */
    public static function state(object $user, bool $alerts): ?array
    {
        if (!self::available($user)) return null;
        $due = DB::table(self::TABLE)->where(self::scope($user))->value('due_at');
        return ['enabled' => $due !== null, 'due' => $alerts && $due !== null && $due <= now()->toDateTimeString()];
    }

    public static function change(object $user, string $action): void
    {
        abort_unless(self::available($user), 404);
        $scope = self::scope($user);
        $row = DB::table(self::TABLE)->where($scope);
        if ($action === 'off') {
            $row->delete();
            return;
        }

        abort_unless(EvaReminders::choices((int) $user->id)['alerts'], 409);
        $now = now();
        $next = ['due_at' => $now->copy()->addDays(self::DAYS), 'updated_at' => $now];
        if ($action === 'on') {
            DB::table(self::TABLE)->insertOrIgnore($scope + $next + ['created_at' => $now]);
        } elseif ($action === 'dismiss') {
            $row->where('due_at', '<=', $now)->update($next);
        }
    }
}
