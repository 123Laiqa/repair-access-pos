<?php

namespace App\Services\Grow;

use App\Services\AgentPro\EvaVoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The switches of the six call ideas, and who may use them. */
final class Grow
{
    public static function shop(string $what, int $shop): bool
    {
        return $shop > 0 && EvaVoice::named((string) config("ra_grow.$what"), $shop) && Schema::hasTable('ra_seo_work_log');
    }

    /** The owner or a manager of an approved shop that has this switched on. */
    public static function for(string $what, ?object $u): bool
    {
        return $u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, ['owner', 'manager'], true) && self::shop($what, (int) $u->ra_shop_id)
            && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists();
    }

    public static function audit(object $u, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id ?: ($details['shop'] ?? null), 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
