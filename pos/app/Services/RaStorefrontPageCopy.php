<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class RaStorefrontPageCopy
{
    private const FIELDS = ['brand_name', 'headline', 'intro'];

    public static function forShop(int $shopId): array
    {
        $row = DB::table('ra_storefront_page_copy')->where('ra_shop_id', $shopId)
            ->first(['brand_name', 'headline', 'intro', 'revision']);

        return [
            'brand_name' => $row->brand_name ?? null,
            'headline' => $row->headline ?? null,
            'intro' => $row->intro ?? null,
            'revision' => (int) ($row->revision ?? 0),
        ];
    }

    public static function publish(int $shopId, int $actorId, array $input): void
    {
        DB::transaction(function () use ($shopId, $actorId, $input) {
            // Lock the parent so two owners cannot both insert a first revision.
            $shop = DB::table('ra_shops')->where('id', $shopId)->where('status', 'approved')
                ->lockForUpdate()->first(['id']);
            abort_unless($shop, 404);
            $current = DB::table('ra_storefront_page_copy')->where('ra_shop_id', $shopId)
                ->lockForUpdate()->first();

            $values = [];
            $changed = [];
            foreach (self::FIELDS as $field) {
                $text = trim((string) $input[$field]);
                $values[$field] = $text === '' ? null : $text;
                if ($values[$field] !== ($current->$field ?? null)) {
                    $changed[] = $field;
                }
            }
            if (!$changed) {
                return;
            }
            $revision = (int) ($current->revision ?? 0);
            abort_unless((int) $input['revision'] === $revision, 409,
                'Another owner has updated the homepage. Reload the editor to see the latest text.');

            $now = now();
            $values['revision'] = $revision + 1;
            $values['updated_at'] = $now;
            if ($current) {
                DB::table('ra_storefront_page_copy')->where('ra_shop_id', $shopId)->update($values);
            } else {
                DB::table('ra_storefront_page_copy')->insert($values + ['ra_shop_id' => $shopId, 'created_at' => $now]);
            }
            DB::table('ra_audit_logs')->insert([
                'actor_id' => $actorId,
                'ra_shop_id' => $shopId,
                'action' => 'website.homepage_text_published',
                'details' => json_encode(['revision' => $values['revision'], 'fields' => $changed], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }, 3);
    }
}
