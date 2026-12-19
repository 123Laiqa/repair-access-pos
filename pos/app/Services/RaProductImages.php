<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Product photos stored on Repair Access's ImageKit account, one folder per shop (/repair-access/shop-{id}/products).
 * Photos come from the phone ("Take photo"), an upload, or the shop's Google Drive Stock Images folder (picked in
 * Google's file picker, matched to an item by SKU or barcode in the file name: 12345.jpg, 12345-2.jpg).
 * Nothing is stored on the POS server; usage is tracked per shop.
 */
class RaProductImages
{
    public static function settings(): ?object
    {
        return Schema::hasTable('ra_image_storage_settings') ? DB::table('ra_image_storage_settings')->orderBy('id')->first() : null;
    }

    public static function configured(): bool
    {
        $s = self::settings();
        return (bool) ($s?->public_key && $s?->private_key_encrypted && $s?->url_endpoint);
    }

    public static function available(): bool
    {
        return (bool) config('ra_image_storage.enabled') && Schema::hasTable('ra_product_images') && self::configured();
    }

    public function saveSettings(int $actor, string $public, ?string $private, string $endpoint): void
    {
        $public = trim($public);
        $endpoint = rtrim(trim($endpoint), '/');
        if (!preg_match('/^public_[A-Za-z0-9+\/=]{8,100}$/', $public)) throw ValidationException::withMessages(['public_key' => 'Enter the ImageKit public key (it starts with public_).']);
        if (!preg_match('#^https://ik\.imagekit\.io/[A-Za-z0-9_-]{2,60}$#', $endpoint)) throw ValidationException::withMessages(['url_endpoint' => 'Enter the URL endpoint, like https://ik.imagekit.io/your_id']);
        $row = ['public_key' => $public, 'url_endpoint' => $endpoint, 'updated_by' => $actor, 'updated_at' => now()];
        if ($private !== null && trim($private) !== '') {
            if (!preg_match('/^private_[A-Za-z0-9+\/=]{8,100}$/', trim($private))) throw ValidationException::withMessages(['private_key' => 'Enter the ImageKit private key (it starts with private_).']);
            $row['private_key_encrypted'] = Crypt::encryptString(trim($private));
        } elseif (!self::settings()?->private_key_encrypted) {
            throw ValidationException::withMessages(['private_key' => 'Enter the ImageKit private key.']);
        }
        $id = self::settings()?->id;
        $id ? DB::table('ra_image_storage_settings')->where('id', $id)->update($row) : DB::table('ra_image_storage_settings')->insert($row + ['created_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => 'image_storage.keys_saved', 'details' => json_encode(['public_key' => $public]), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function folder(int $shop): string
    {
        return rtrim((string) config('ra_image_storage.root_folder'), '/') . '/shop-' . $shop . '/products';
    }

    /** Checks a photo and stores it on ImageKit against one of the shop's products. */
    public function store(int $shop, int $product, string $bytes, string $name, string $source, ?string $sourceRef, ?int $actor): object
    {
        abort_unless(self::available(), 404);
        $p = DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $product)->first();
        if (!$p) throw ValidationException::withMessages(['photo' => 'That item is not in your shop.']);
        if (strlen($bytes) === 0 || strlen($bytes) > (int) config('ra_image_storage.max_bytes')) throw ValidationException::withMessages(['photo' => 'Photos must be under ' . round(config('ra_image_storage.max_bytes') / 1048576) . ' MB.']);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!in_array($mime, (array) config('ra_image_storage.mimes'), true) || @getimagesizefromstring($bytes) === false) throw ValidationException::withMessages(['photo' => 'Use a JPG, PNG or WebP photo.']);
        $count = DB::table('ra_product_images')->where('ra_shop_id', $shop)->where('ra_product_id', $product)->count();
        if ($count >= (int) config('ra_image_storage.max_per_product')) throw ValidationException::withMessages(['photo' => 'An item can have up to ' . config('ra_image_storage.max_per_product') . ' photos.']);
        if ($sourceRef && DB::table('ra_product_images')->where('ra_shop_id', $shop)->where('source_ref', $sourceRef)->exists()) throw ValidationException::withMessages(['photo' => 'This photo was already imported.']);
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
        $fileName = Str::slug(Str::limit($p->sku, 60, ''), '-') . '-' . ($count + 1) . '.' . $ext;
        $r = Http::withBasicAuth(Crypt::decryptString(self::settings()->private_key_encrypted), '')->timeout(60)->attach('file', $bytes, $fileName)
            ->post(config('ra_image_storage.upload_url'), ['fileName' => $fileName, 'folder' => self::folder($shop), 'useUniqueFileName' => 'true']);
        if ($r->failed() || !$r->json('fileId') || !str_starts_with((string) $r->json('url'), 'https://')) {
            throw ValidationException::withMessages(['photo' => 'Image storage did not accept the photo. Try again later.']);
        }
        $id = DB::table('ra_product_images')->insertGetId(['ra_shop_id' => $shop, 'ra_product_id' => $product, 'provider' => 'imagekit',
            'file_id' => Str::limit((string) $r->json('fileId'), 115, ''), 'url' => Str::limit((string) $r->json('url'), 495, ''), 'file_name' => Str::limit($name, 185, ''),
            'size_bytes' => (int) ($r->json('size') ?? strlen($bytes)), 'position' => $count + 1, 'source' => $source, 'source_ref' => $sourceRef,
            'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_product_images')->find($id);
    }

    public function delete(int $shop, int $imageId, ?int $actor): void
    {
        $img = DB::table('ra_product_images')->where('ra_shop_id', $shop)->where('id', $imageId)->first();
        abort_unless($img, 404);
        $r = Http::withBasicAuth(Crypt::decryptString(self::settings()->private_key_encrypted), '')->timeout(30)
            ->delete(config('ra_image_storage.api_url') . '/files/' . rawurlencode($img->file_id));
        if ($r->failed() && $r->status() !== 404) throw ValidationException::withMessages(['photo' => 'Image storage did not remove the photo. Try again later.']);
        DB::table('ra_product_images')->where('id', $img->id)->delete();
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'product.photo_removed', 'details' => json_encode(['product_id' => $img->ra_product_id]), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** "12345-2.jpg" → the shop's product whose SKU or barcode is 12345 (null when none or more than one match). */
    public static function match(int $shop, string $fileName): ?int
    {
        $base = preg_replace('/\.[A-Za-z0-9]{2,5}$/', '', trim($fileName));
        $code = preg_replace('/-\d{1,2}$/', '', $base);
        if ($code === '') return null;
        foreach ([$base, $code] as $c) {
            $ids = DB::table('ra_products')->where('ra_shop_id', $shop)->where(fn ($q) => $q->where('sku', $c)->orWhere('barcode', $c))->limit(2)->pluck('id');
            if ($ids->count() === 1) return (int) $ids->first();
        }
        return null;
    }

    /** Count and bytes per shop, for Super Admin. */
    public static function usage(): \Illuminate\Support\Collection
    {
        return DB::table('ra_product_images as i')->leftJoin('ra_shops as s', 's.id', '=', 'i.ra_shop_id')
            ->groupBy('i.ra_shop_id', 's.name')->orderByDesc(DB::raw('SUM(i.size_bytes)'))
            ->get(['i.ra_shop_id', 's.name', DB::raw('COUNT(*) as photos'), DB::raw('SUM(i.size_bytes) as bytes')]);
    }
}
