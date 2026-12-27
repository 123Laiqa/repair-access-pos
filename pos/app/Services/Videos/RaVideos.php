<?php

namespace App\Services\Videos;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, File, Schema, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Video maker: a shop films a clip (on a phone, without signing in there) and its own browser adds the start, logo and phone number.
 * Clips show customers, so they are private files, and the raw clip goes as soon as the finished video is saved or after a day.
 */
final class RaVideos
{
    private const TYPES = ['video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm', 'video/x-matroska' => 'webm', 'video/x-m4v' => 'mp4', 'application/mp4' => 'mp4'];

    public static function on(int $shop): bool
    {
        $s = trim((string) config('ra_videos.shops'));
        return $shop > 0 && ($s === 'all' || in_array((string) $shop, array_map('trim', explode(',', $s)), true)) && Schema::hasTable('ra_videos');
    }

    /** The choices, most used first. Stars are real ratings from shops, and show only once there are a few. */
    public static function templates(): Collection
    {
        $made = DB::table('ra_videos')->whereNotNull('final_mime')->groupBy('template')->selectRaw('template, count(*) as made, count(stars) as rated, avg(stars) as stars')->get()->keyBy('template');
        return collect(config('ra_videos.templates'))->map(function ($t, $k) use ($made) {
            $m = $made->get($k);
            return $t + ['key' => $k, 'soon' => false, 'image' => asset("images/ra-videos/$k.webp"), 'made' => (int) ($m->made ?? 0),
                'stars' => $m && $m->rated >= (int) config('ra_videos.ratings_needed') ? round((float) $m->stars, 1) : null];
        })->sortBy(fn ($t) => [$t['soon'] ? 1 : 0, -$t['made']])->values();
    }

    /** @return array{0: int, 1: string} the video, and the secret in the phone's filming link */
    public static function begin(object $u, string $template): array
    {
        $shop = (int) $u->ra_shop_id;
        if (DB::table('ra_videos')->where('ra_shop_id', $shop)->whereNotNull('final_mime')->count() >= (int) config('ra_videos.keep_videos'))
            throw ValidationException::withMessages(['template' => 'You have '.config('ra_videos.keep_videos').' saved videos, the most a shop can keep. Delete one under My videos first.']);
        // One unfinished video for each person: starting again replaces it.
        foreach (DB::table('ra_videos')->where('ra_shop_id', $shop)->where('user_id', $u->id)->whereNull('final_mime')->pluck('id') as $old) self::delete($shop, (int) $old);
        $secret = Str::random(40);
        $id = DB::table('ra_videos')->insertGetId(['ra_shop_id' => $shop, 'user_id' => $u->id, 'template' => $template, 'film_hash' => hash('sha256', $secret),
            'film_until' => now()->addMinutes((int) config('ra_videos.film_minutes')), 'created_at' => now(), 'updated_at' => now()]);
        return [$id, $secret];
    }

    /** A new link for the same video, for when the first one has run out or they film again. The old link and clip stop. */
    public static function filmAgain(object $v): string
    {
        $secret = Str::random(40);
        Storage::disk('local')->delete([self::path($v, 'clip'), self::path($v, 'clip').'.part']);
        DB::table('ra_videos')->where('id', $v->id)->update(['film_hash' => hash('sha256', $secret), 'film_until' => now()->addMinutes((int) config('ra_videos.film_minutes')),
            'film_seen_at' => null, 'clip_mime' => null, 'updated_at' => now()]);
        return $secret;
    }

    public static function find(int $shop, int $id): ?object
    {
        return DB::table('ra_videos')->where('ra_shop_id', $shop)->where('id', $id)->first();
    }

    /** The video a filming link belongs to: only while it is fresh and the shop still has the video maker. */
    public static function byLink(string $secret): ?object
    {
        $v = DB::table('ra_videos')->where('film_hash', hash('sha256', $secret))->where('film_until', '>', now())->first();
        return $v && self::on((int) $v->ra_shop_id) ? $v : null;
    }

    public static function path(object $v, string $kind): string
    {
        return "ra-videos/{$v->ra_shop_id}/{$v->id}-$kind";
    }

    /**
     * Files arrive in small pieces, so a shared server's upload limit never matters and a dropped signal only repeats one piece.
     * Returns how many bytes have arrived.
     */
    public static function piece(object $v, string $kind, UploadedFile $piece, int $at, bool $last): int
    {
        $disk = Storage::disk('local');
        $part = self::path($v, $kind).'.part';
        $disk->makeDirectory(dirname($part));
        $f = fopen($disk->path($part), 'c+b');
        try {
            flock($f, LOCK_EX);
            if ($at === 0) ftruncate($f, 0);
            $have = fstat($f)['size'];
            $end = $at + $piece->getSize();
            if ($at < $have && $end <= $have) $have = max($have, $end);  // a repeat of a piece that did arrive
            elseif ($at !== $have) return $have;                          // the sender carries on from here
            else {
                if ($end > (int) config("ra_videos.{$kind}_max_mb") * 1048576) {
                    ftruncate($f, 0);
                    throw ValidationException::withMessages(['piece' => 'That video is too big. Keep it to '.config('ra_videos.clip_seconds').' seconds.']);
                }
                fseek($f, $at);
                fwrite($f, $piece->getContent());
                fflush($f);
                $have = $end;
            }
        } finally {
            flock($f, LOCK_UN);
            fclose($f);
        }
        if ($last && $have === $end) self::arrived($v, $kind, $part, $have);
        return $have;
    }

    private static function arrived(object $v, string $kind, string $part, int $bytes): void
    {
        $disk = Storage::disk('local');
        if (!$disk->exists($part)) return; // already dealt with
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($disk->path($part));
        if (!isset(self::TYPES[$mime]) || $bytes < 1000) {
            $disk->delete($part);
            throw ValidationException::withMessages(['piece' => 'That file is not a video we can use.']);
        }
        File::move($disk->path($part), $disk->path(self::path($v, $kind)));
        $mime = 'video/'.['mp4' => 'mp4', 'mov' => 'quicktime', 'webm' => 'webm'][self::TYPES[$mime]];
        if ($kind === 'share') return; // the video store writes its own record
        $set = $kind === 'clip' ? ['clip_mime' => $mime] : ['final_mime' => $mime, 'final_bytes' => $bytes, 'clip_mime' => null, 'film_hash' => null, 'film_until' => null];
        DB::table('ra_videos')->where('id', $v->id)->update($set + ['updated_at' => now()]);
        if ($kind === 'final') $disk->delete([self::path($v, 'clip'), self::path($v, 'clip').'.part']);
    }

    public static function delete(int $shop, int $id): bool
    {
        if (!$v = self::find($shop, $id)) return false;
        Storage::disk('local')->delete([self::path($v, 'clip'), self::path($v, 'clip').'.part', self::path($v, 'final'), self::path($v, 'final').'.part', self::path($v, 'share'), self::path($v, 'share').'.part']);
        if (Schema::hasTable('ra_video_shares')) DB::table('ra_video_shares')->where('ra_video_id', $id)->update(['status' => 'down', 'updated_at' => now()]);
        return DB::table('ra_videos')->where('id', $id)->delete() > 0;
    }

    /** Unfinished videos and their clips go after a day. */
    public static function tidy(): int
    {
        if (!Schema::hasTable('ra_videos')) return 0;
        $n = 0;
        foreach (DB::table('ra_videos')->whereNull('final_mime')->where('updated_at', '<', now()->subDay())->limit(200)->get(['id', 'ra_shop_id']) as $v) $n += (int) self::delete((int) $v->ra_shop_id, (int) $v->id);
        return $n;
    }

    /** What goes on the video: the shop's name, phone and logo, the logo inside the page so the browser may draw it. */
    public static function shop(int $shop): array
    {
        $s = DB::table('ra_shops')->where('id', $shop)->first();
        $b = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->orderBy('id')->first();
        $logo = null;
        $path = (string) ($s->logo_path ?? '');
        if (preg_match('#^'.$shop.'/logo-[a-z0-9]{16}\.(png|jpg|webp)$#', $path, $m) && Storage::disk('local')->exists('website-media/'.$path))
            $logo = 'data:image/'.($m[1] === 'jpg' ? 'jpeg' : $m[1]).';base64,'.base64_encode((string) Storage::disk('local')->get('website-media/'.$path));
        return ['name' => (string) ($s->name ?? ''), 'phone' => (string) (($b->phone ?? '') ?: ($s->phone ?? '')), 'logo' => $logo];
    }
}
