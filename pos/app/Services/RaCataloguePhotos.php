<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Photos a shop adds to its website product and repair-model pages (RA_SEO_SERVICE_PAGES_ENABLED). */
final class RaCataloguePhotos
{
    public const SUBJECTS = ['product', 'model'];

    public static function enabled(): bool
    {
        return (bool) config('ra_seo_pages.enabled') && Schema::hasTable('ra_catalogue_photos');
    }

    /** subject => [subject_id => [['url' => ..., 'alt' => ...], ...]] for one shop. */
    public static function forShop(int $shop): array
    {
        if (!self::enabled()) return [];
        $out = [];
        foreach (DB::table('ra_catalogue_photos')->where('ra_shop_id', $shop)->orderBy('position')->orderBy('id')->get() as $p) {
            $out[$p->subject][(int) $p->subject_id][] = ['id' => (int) $p->id, 'url' => url('/website-media/'.$p->path), 'alt' => $p->alt];
        }
        return $out;
    }

    public static function subjectExists(int $shop, string $subject, int $id): bool
    {
        return $subject === 'product'
            ? DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $id)->exists()
            : DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('id', $id)->exists();
    }

    public function add(int $shop, string $subject, int $id, UploadedFile $file, ?string $alt, int $actor): int
    {
        abort_unless(in_array($subject, self::SUBJECTS, true) && self::subjectExists($shop, $subject, $id), 404);
        $count = DB::table('ra_catalogue_photos')->where('ra_shop_id', $shop)->where('subject', $subject)->where('subject_id', $id)->count();
        $max = (int) config('ra_seo_pages.photos_per_item', 6);
        if ($count >= $max) throw ValidationException::withMessages(['photo' => "Up to $max photos per item. Remove one first."]);
        $kb = (int) config('ra_seo_pages.photo_max_kb', 3072);
        if (!$file->isValid() || $file->getSize() > $kb * 1024) throw ValidationException::withMessages(['photo' => 'Photos must be under '.round($kb / 1024).' MB.']);
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$file->getMimeType()] ?? null;
        if (!$ext || !@getimagesize($file->getRealPath())) throw ValidationException::withMessages(['photo' => 'Use a JPG, PNG or WebP photo.']);
        $name = 'photo-'.Str::lower(Str::random(16)).'.'.$ext;
        Storage::disk('local')->putFileAs('website-media/'.$shop, $file, $name);
        $photoId = DB::table('ra_catalogue_photos')->insertGetId(['ra_shop_id' => $shop, 'subject' => $subject, 'subject_id' => $id,
            'path' => $shop.'/'.$name, 'alt' => $alt !== null && trim($alt) !== '' ? mb_substr(trim($alt), 0, 160) : null,
            'position' => $count, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        self::audit($shop, $actor, 'website.photo-added', ['photo' => $photoId, 'subject' => $subject, 'id' => $id]);
        return $photoId;
    }

    public function remove(int $shop, int $photoId, int $actor): void
    {
        $p = DB::table('ra_catalogue_photos')->where('ra_shop_id', $shop)->where('id', $photoId)->first();
        abort_unless($p, 404);
        DB::table('ra_catalogue_photos')->where('id', $p->id)->delete();
        if (preg_match('~^[0-9]+/photo-[a-z0-9]{16}\.(png|jpg|webp)$~D', $p->path)) Storage::disk('local')->delete('website-media/'.$p->path);
        self::audit($shop, $actor, 'website.photo-removed', ['photo' => $p->id, 'subject' => $p->subject, 'id' => $p->subject_id]);
    }

    private static function audit(int $shop, int $actor, string $action, array $details): void
    {
        if (Schema::hasTable('ra_audit_logs')) {
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
