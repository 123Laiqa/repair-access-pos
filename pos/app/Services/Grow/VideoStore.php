<?php

namespace App\Services\Grow;

use App\Services\Videos\RaVideos;
use Illuminate\Support\Facades\{DB, Storage};

/**
 * Shops can offer a clip they filmed, without their name or logo, for other shops to use with their own. Clips can show people,
 * so everyone in one must have agreed, and our team looks at each clip before any other shop sees it. Free: nothing is charged.
 */
final class VideoStore
{
    public const MOST = 10; // clips one shop can have in the store

    public static function for(?object $u): bool
    {
        return Grow::for('videos', $u) && RaVideos::on((int) $u->ra_shop_id);
    }

    public static function list(int $shop): array
    {
        return DB::table('ra_video_shares')->where(fn ($q) => $q->where('status', 'live')->orWhere(fn ($w) => $w->where('ra_shop_id', $shop)->where('status', 'waiting')))->orderByDesc('uses')->orderByDesc('id')->limit(200)->get()
            ->map(fn ($s) => ['id' => (int) $s->id, 'template' => $s->template, 'title' => $s->title, 'uses' => (int) $s->uses, 'mine' => (int) $s->ra_shop_id === $shop, 'waiting' => $s->status === 'waiting'])->all();
    }

    /** The clip itself: a live one for any shop with the store, a waiting one only for the shop that sent it. */
    public static function clip(int $shop, int $id): object
    {
        $s = DB::table('ra_video_shares')->where('id', $id)->first();
        abort_unless($s && ($s->status === 'live' || ($s->status === 'waiting' && (int) $s->ra_shop_id === $shop)), 404);
        return $s;
    }

    public static function path(object $s): string
    {
        return RaVideos::path((object) ['ra_shop_id' => $s->ra_shop_id, 'id' => $s->ra_video_id], 'share');
    }

    public static function full(int $shop): bool
    {
        return DB::table('ra_video_shares')->where('ra_shop_id', $shop)->where('status', '!=', 'down')->count() >= self::MOST;
    }

    /** All of the clip has arrived: it waits for our team. */
    public static function offered(object $v, string $title, int $user): void
    {
        $mime = 'video/'.match ((string) (new \finfo(FILEINFO_MIME_TYPE))->file(Storage::disk('local')->path(RaVideos::path($v, 'share')))) { 'video/quicktime' => 'quicktime', 'video/webm', 'video/x-matroska' => 'webm', default => 'mp4' };
        DB::table('ra_video_shares')->updateOrInsert(['ra_video_id' => $v->id], ['ra_shop_id' => $v->ra_shop_id, 'template' => $v->template, 'title' => $title, 'mime' => $mime, 'status' => 'waiting', 'agreed_by' => $user, 'agreed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Out of the store for good: the clip goes. Copies other shops already made stay theirs. */
    public static function down(object $s): void
    {
        DB::table('ra_video_shares')->where('id', $s->id)->update(['status' => 'down', 'updated_at' => now()]);
        Storage::disk('local')->delete([self::path($s), self::path($s).'.part']);
    }

    public static function used(int $shop, int $share, int $video): void
    {
        $s = self::clip($shop, $share);
        if ((int) $s->ra_shop_id === $shop) return;
        abort_unless(DB::table('ra_videos')->where('id', $video)->where('ra_shop_id', $shop)->whereNotNull('final_mime')->exists(), 404);
        if (DB::table('ra_video_share_uses')->insertOrIgnore(['share_id' => $share, 'ra_shop_id' => $shop, 'ra_video_id' => $video, 'created_at' => now(), 'updated_at' => now()])) DB::table('ra_video_shares')->where('id', $share)->increment('uses');
    }
}
