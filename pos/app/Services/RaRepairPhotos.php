<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Photos of the customer's device on a repair ticket. Files are private (never in public/), named by a random token,
 * checked to be real images and re-saved so hidden details such as GPS location are not kept.
 */
class RaRepairPhotos
{
    public const STAGES = ['intake' => 'Booked in', 'during' => 'During repair', 'completed' => 'Repair finished', 'collection' => 'At collection'];
    private const TYPES = [IMAGETYPE_JPEG => ['image/jpeg', 'jpg'], IMAGETYPE_PNG => ['image/png', 'png'], IMAGETYPE_WEBP => ['image/webp', 'webp']];

    public static function available(): bool
    {
        return (bool) config('ra_repair_photos.enabled') && Schema::hasTable('ra_repair_photos');
    }

    public static function dir(int $shop, int $repair): string
    {
        return storage_path('app/private/ra_repair_photos/'.$shop.'/'.$repair);
    }

    public static function list(object $repair)
    {
        return DB::table('ra_repair_photos as p')->leftJoin('users as u', 'u.id', '=', 'p.uploaded_by')
            ->where('p.ra_shop_id', $repair->ra_shop_id)->where('p.ra_repair_id', $repair->id)->whereNull('p.removed_at')
            ->orderBy('p.id')->get(['p.*', 'u.name as uploader']);
    }

    public static function count(object $repair): int
    {
        return DB::table('ra_repair_photos')->where('ra_shop_id', $repair->ra_shop_id)->where('ra_repair_id', $repair->id)->whereNull('removed_at')->count();
    }

    /** @return int id of the new photo */
    public static function store(object $repair, UploadedFile $file, string $stage, ?string $caption, int $actor): int
    {
        $info = @getimagesize($file->getRealPath());
        if (!$info || !isset(self::TYPES[$info[2]])) throw new \InvalidArgumentException('That file is not a JPEG, PNG or WebP photo.');
        [$mime, $ext] = self::TYPES[$info[2]];
        $dir = self::dir((int) $repair->ra_shop_id, (int) $repair->id);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Photo storage is unavailable.');
        $stored = bin2hex(random_bytes(24)).'.'.$ext;
        $path = $dir.'/'.$stored;
        [$w, $h] = self::resave($file->getRealPath(), $path, $info);
        @chmod($path, 0600);
        try {
            return DB::transaction(function () use ($repair, $stage, $caption, $actor, $stored, $mime, $path, $w, $h) {
                $id = DB::table('ra_repair_photos')->insertGetId(['ra_shop_id' => $repair->ra_shop_id, 'ra_repair_id' => $repair->id, 'stage' => $stage,
                    'stored_name' => $stored, 'mime_type' => $mime, 'file_size' => (int) filesize($path), 'width' => $w, 'height' => $h,
                    'caption' => $caption !== null && trim($caption) !== '' ? mb_substr(trim($caption), 0, 200) : null,
                    'uploaded_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
                // Audit only: a ra_repair_events row would look like a status change to the SMS/email scanners.
                DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $repair->ra_shop_id, 'action' => 'repair.photo_added',
                    'details' => json_encode(['repair' => (int) $repair->id, 'photo' => $id, 'stage' => $stage]), 'created_at' => now(), 'updated_at' => now()]);
                return $id;
            });
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        }
    }

    /** Re-save through GD when it is installed (drops EXIF/GPS and shrinks large photos); otherwise keep the checked file. */
    private static function resave(string $from, string $to, array $info): array
    {
        [$w, $h, $type] = $info;
        if (!function_exists('imagecreatefromstring')) {
            if (!copy($from, $to)) throw new \RuntimeException('Photo could not be saved.');
            return [min($w, 65535), min($h, 65535)];
        }
        $src = @imagecreatefromstring((string) file_get_contents($from));
        if (!$src) throw new \InvalidArgumentException('That photo could not be read.');
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $o = (int) (@exif_read_data($from)['Orientation'] ?? 1);
            $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($rot) { $src = imagerotate($src, $rot, 0); [$w, $h] = [imagesx($src), imagesy($src)]; }
        }
        $max = max(320, (int) config('ra_repair_photos.max_side', 2000));
        if (max($w, $h) > $max) {
            $scale = $max / max($w, $h);
            $src = imagescale($src, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
            [$w, $h] = [imagesx($src), imagesy($src)];
        }
        $ok = match ($type) {
            IMAGETYPE_PNG => (function () use ($src, $to) { imagesavealpha($src, true); return imagepng($src, $to, 6); })(),
            IMAGETYPE_WEBP => imagewebp($src, $to, 85),
            default => imagejpeg($src, $to, 85),
        };
        imagedestroy($src);
        if (!$ok) throw new \RuntimeException('Photo could not be saved.');
        return [$w, $h];
    }

    public static function path(object $photo): ?string
    {
        if (!preg_match('/^[a-f0-9]{48}\.(jpg|png|webp)$/D', (string) $photo->stored_name)) return null;
        $dir = realpath(self::dir((int) $photo->ra_shop_id, (int) $photo->ra_repair_id));
        $real = $dir ? realpath($dir.'/'.$photo->stored_name) : false;
        return $real && str_starts_with($real, $dir.DIRECTORY_SEPARATOR) && is_file($real) ? $real : null;
    }

    /** Takes a photo off the ticket and deletes the file. The row stays as a record of who removed it and why. */
    public static function remove(object $photo, int $actor, string $reason): void
    {
        $path = self::path($photo);
        DB::transaction(function () use ($photo, $actor, $reason) {
            DB::table('ra_repair_photos')->where('id', $photo->id)->whereNull('removed_at')
                ->update(['removed_at' => now(), 'removed_by' => $actor, 'removed_reason' => mb_substr($reason, 0, 200), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $photo->ra_shop_id, 'action' => 'repair.photo_removed',
                'details' => json_encode(['repair' => (int) $photo->ra_repair_id, 'photo' => (int) $photo->id, 'reason' => $reason]), 'created_at' => now(), 'updated_at' => now()]);
        });
        if ($path) @unlink($path);
    }

    /** Customer erasure: delete every photo file of the customer's repairs. */
    public static function wipeForCustomer(int $shop, int $customer, int $actor): int
    {
        if (!Schema::hasTable('ra_repair_photos')) return 0;
        $photos = DB::table('ra_repair_photos')->where('ra_shop_id', $shop)->whereNull('removed_at')
            ->whereIn('ra_repair_id', DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('ra_customer_id', $customer)->select('id'))->get();
        foreach ($photos as $p) {
            if ($path = self::path($p)) @unlink($path);
        }
        DB::table('ra_repair_photos')->whereIn('id', $photos->pluck('id'))
            ->update(['removed_at' => now(), 'removed_by' => $actor, 'removed_reason' => 'Customer data erased', 'caption' => null, 'updated_at' => now()]);
        return $photos->count();
    }
}
