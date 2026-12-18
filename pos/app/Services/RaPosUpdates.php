<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * One-click POS updates (18 Dec brief). Super Admin publishes versions centrally; a shop owner updates from one
 * button. On the shared web POS the code is the same for every shop, so a version is "ready" once the server runs
 * its revision and the button moves the shop onto it and reloads. A separately installed POS only gets an update
 * scheduled for its server-side agent; nothing is run from the browser.
 */
class RaPosUpdates
{
    public static function available(): bool
    {
        return (bool) config('ra_pos_updates.enabled') && Schema::hasTable('ra_pos_releases') && Schema::hasTable('ra_shop_pos_updates');
    }

    /** Revision the server runs, as written by the release script; null when unknown. */
    public static function deployedRevision(): ?string
    {
        $f = (string) config('ra_pos_updates.release_file');
        if (!is_file($f)) return null;
        $rev = json_decode((string) file_get_contents($f), true)['rev'] ?? null;
        return is_string($rev) && preg_match('/^[0-9a-f]{7,40}$/', $rev) ? $rev : null;
    }

    public static function isDeployed(object $release): bool
    {
        $rev = self::deployedRevision();
        return $rev !== null && (str_starts_with($rev, $release->revision) || str_starts_with($release->revision, $rev));
    }

    public static function shared(): bool
    {
        return config('ra_pos_updates.installation', 'shared') !== 'separate';
    }

    public function latest(): ?object
    {
        return DB::table('ra_pos_releases')->where('status', 'published')->orderByDesc('published_at')->orderByDesc('id')->first();
    }

    /** The version this shop is on: its last completed update, else the oldest published version. */
    public function current(int $shop): ?object
    {
        $id = DB::table('ra_shop_pos_updates')->where('ra_shop_id', $shop)->where('status', 'done')->orderByDesc('id')->value('ra_pos_release_id');
        return $id ? DB::table('ra_pos_releases')->find($id) : null;
    }

    /** Reasons to wait before updating: a card payment, checkout stock hold or similar in progress for this shop. */
    public function busy(int $shop): array
    {
        $why = [];
        if (Schema::hasTable('ra_terminal_payments') && DB::table('ra_terminal_payments')->where('ra_shop_id', $shop)->where('status', 'pending')
                ->where('created_at', '>=', now()->subMinutes(15))->exists()) $why[] = 'a card payment is in progress at a till';
        if (Schema::hasTable('ra_stripe_stock_reservations') && DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop)->where('status', 'reserved')
                ->where('expires_at', '>', now())->exists()) $why[] = 'an online checkout is holding stock';
        return $why;
    }

    /**
     * Owner presses Update POS. Returns the update row. Repeat clicks return the existing row (one per shop and version).
     */
    public function update(int $shop, int $actor, int $releaseId): object
    {
        return DB::transaction(function () use ($shop, $actor, $releaseId) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->value('id'); // one update at a time per shop
            $release = DB::table('ra_pos_releases')->where('id', $releaseId)->where('status', 'published')->first();
            if (!$release) throw ValidationException::withMessages(['release' => 'That version is not available.']);
            $existing = DB::table('ra_shop_pos_updates')->where('ra_shop_id', $shop)->where('ra_pos_release_id', $release->id)->first();
            if ($existing && in_array($existing->status, ['done', 'scheduled'], true)) return $existing;

            $from = $this->current($shop)?->version;
            [$status, $message] = match (true) {
                !self::shared() => ['scheduled', 'Scheduled for the server-managed update of this installation.'],
                !self::isDeployed($release) => ['waiting', 'This version is still being prepared on the server. Try again shortly.'],
                ($busy = $this->busy($shop)) !== [] => ['waiting', 'Waiting for a safe moment: '.implode(' and ', $busy).'.'],
                default => ['done', 'Your POS is on version '.$release->version.'.'],
            };
            $row = ['from_version' => $from, 'status' => $status, 'message' => $message, 'requested_by' => $actor,
                'finished_at' => $status === 'done' ? now() : null, 'updated_at' => now()];
            if ($existing) DB::table('ra_shop_pos_updates')->where('id', $existing->id)->update($row);
            else DB::table('ra_shop_pos_updates')->insert($row + ['ra_shop_id' => $shop, 'ra_pos_release_id' => $release->id, 'created_at' => now()]);
            return DB::table('ra_shop_pos_updates')->where('ra_shop_id', $shop)->where('ra_pos_release_id', $release->id)->first();
        });
    }

    /** Owner moves back to the version before the last update (the web POS keeps serving the same code). */
    public function rollBack(int $shop, int $actor): ?object
    {
        return DB::transaction(function () use ($shop, $actor) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->value('id');
            $last = DB::table('ra_shop_pos_updates')->where('ra_shop_id', $shop)->where('status', 'done')->orderByDesc('id')->first();
            if (!$last) return null;
            DB::table('ra_shop_pos_updates')->where('id', $last->id)->update(['status' => 'rolled_back',
                'message' => 'Rolled back by the owner.', 'requested_by' => $actor, 'updated_at' => now()]);
            return $last;
        });
    }

    public function history(int $shop): \Illuminate\Support\Collection
    {
        return DB::table('ra_shop_pos_updates as u')->join('ra_pos_releases as r', 'r.id', '=', 'u.ra_pos_release_id')
            ->where('u.ra_shop_id', $shop)->orderByDesc('u.id')->limit(20)
            ->get(['u.*', 'r.version']);
    }
}
