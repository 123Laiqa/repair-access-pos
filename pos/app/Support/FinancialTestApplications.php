<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\Config;

class FinancialTestApplications
{
    private static function connection()
    {
        $path = '/home/phonelabs/ra-v195s-stage/isolated-laravel/database/staging/financial-test.sqlite';

        if (!is_file($path)) {
            throw new \RuntimeException('Financial staging database unavailable.');
        }

        Config::set('database.connections.financial_test', [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
        ]);

        return DB::connection('financial_test');
    }


    public static function reviewApplication(int $shopId, string $status, int $adminId, ?string $note = null): void
    {
        if (!in_array($status, ['approved', 'rejected'], true)) {
            throw new \InvalidArgumentException('Invalid approval status.');
        }

        if ($shopId < 1 || $adminId < 1) {
            throw new \InvalidArgumentException('Invalid shop or admin.');
        }

        $db = self::connection();

        $db->transaction(function () use ($db, $shopId, $status, $adminId, $note) {
            $shop = $db->table('ra_shops')->where('id', $shopId)->first();

            if (!$shop || $shop->status !== 'pending') {
                throw new \RuntimeException('Application is not pending.');
            }

            $changed = $db->table('ra_shops')->where('id', $shopId)
                ->where('status', 'pending')
                ->update([
                    'status' => $status,
                    'review_note' => $note,
                    'reviewed_at' => now(),
                    'reviewed_by' => null,
                ]);

            if ($changed !== 1) {
                throw new \RuntimeException('Application status changed during review.');
            }

            $db->table('ra_audit_logs')->insert([
                'actor_id' => null,
                'ra_shop_id' => $shopId,
                'action' => 'financial_test.reviewed_by_live_admin',
                'details' => json_encode([
                    'live_admin_id' => $adminId,
                    'status' => $status,
                    'note' => $note,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public static function applications()
    {
        return self::connection()
            ->table('ra_shops')
            ->select('id', 'name', 'contact_email', 'status', 'created_at')
            ->orderByDesc('id')
            ->get();
    }
}
