<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RaStorefrontPublicContact
{
    public const FIELDS = ['address', 'phone', 'email', 'opening_hours', 'website'];

    private const BRANCH_FIELDS = ['phone', 'email', 'opening_hours'];

    private static function document(int $shop, bool $lock = false): array
    {
        $query = DB::table('ra_shops')->where('id', $shop)->where('status', 'approved');
        $row = ($lock ? $query->lockForUpdate() : $query)->firstOrFail(['website_public_contact']);
        $values = $row->website_public_contact ? json_decode($row->website_public_contact, true, flags: JSON_THROW_ON_ERROR) : [];
        return $values;
    }

    public static function saved(int $shop): array
    {
        return self::values(self::document($shop));
    }

    public static function values(array $input): array
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $value = trim((string) ($input[$field] ?? ''));
            if ($value !== '') $values[$field] = $value;
        }
        return $values;
    }

    public static function revision(array $values): string
    {
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    public static function save(int $shop, int $actor, array $input, string $revision): void
    {
        $values = self::values($input);
        DB::transaction(function () use ($shop, $actor, $values, $revision) {
            $document = self::document($shop, true);
            $current = self::values($document);
            if ($current === $values) return;
            abort_unless(hash_equals(self::revision($current), $revision), 409, 'Public contact details changed. Reload the page and try again.');
            $document = $values + array_intersect_key($document, ['branch_fields' => true]);
            self::write($shop, $document);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop,
                'action' => 'website.public_contact_published', 'details' => json_encode(['fields' => array_keys($values)], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now()]);
        }, 3);
    }

    private static function write(int $shop, array $document): void
    {
        DB::table('ra_shops')->where('id', $shop)->update(['website_public_contact' => $document ? json_encode($document, JSON_THROW_ON_ERROR) : null]);
    }

    private static function nativeFields(): bool
    {
        return Schema::hasColumns('ra_branches', ['website_fields', 'website_fields_revision'])
            && defined(RaShopFeatures::class.'::DEFINITIONS') && isset(RaShopFeatures::DEFINITIONS['website-branch-details']);
    }

    private static function fields(array $values): array
    {
        return array_values(array_intersect(self::BRANCH_FIELDS, $values));
    }

    private static function branches(int $shop)
    {
        $query = \App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', true));
        if (Schema::hasColumn('ra_branches', 'deleted_at')) $query->whereNull('deleted_at');
        return $query;
    }

    private static function choices(object $branch, array $document, bool $native): array
    {
        $fields = $native ? json_decode($branch->website_fields ?? '[]', true, flags: JSON_THROW_ON_ERROR) : ($document['branch_fields'][$branch->id] ?? []);
        return self::fields($fields);
    }

    public static function branchEditor(int $shop): array
    {
        $native = self::nativeFields();
        $document = self::document($shop);
        $rows = [];
        foreach (self::branches($shop)->orderBy('name')->orderBy('id')->get() as $b) {
            $selected = self::choices($b, $document, $native);
            $rows[] = ['id'=>(int)$b->id, 'name'=>$b->name, 'selected'=>$selected, 'revision'=>self::revision($selected)];
        }
        return ['rows'=>$rows, 'available'=>!$native || RaShopFeatures::allows($shop, 'website-branch-details')];
    }

    public static function saveBranch(int $shop, int $actor, int $branchId, array $fields, string $revision): void
    {
        $selected = self::fields($fields);
        DB::transaction(function () use ($shop, $actor, $branchId, $selected, $revision) {
            $document = self::document($shop, true);
            $branch = self::branches($shop)->where('id', $branchId)->lockForUpdate()->firstOrFail();
            $native = self::nativeFields();
            abort_if($native && !RaShopFeatures::allows($shop, 'website-branch-details'), 403);
            $current = self::choices($branch, $document, $native);
            if ($current === $selected) return;
            abort_unless(hash_equals(self::revision($current), $revision), 409, 'Branch publication changed. Reload before saving.');
            if ($native) {
                self::branches($shop)->where('id', $branchId)->update(['website_fields'=>$selected ? json_encode($selected, JSON_THROW_ON_ERROR) : null,
                    'website_fields_revision'=>(int) $branch->website_fields_revision + 1, 'updated_at'=>now()]);
            } else {
                if ($selected) $document['branch_fields'][$branchId] = $selected;
                else unset($document['branch_fields'][$branchId]);
                if (empty($document['branch_fields'])) unset($document['branch_fields']);
                self::write($shop, $document);
            }
            DB::table('ra_audit_logs')->insert(['actor_id'=>$actor,'ra_shop_id'=>$shop,'action'=>'website.branch_public_contact',
                'details'=>json_encode(['branch_id'=>$branchId,'fields'=>$selected], JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
        }, 3);
    }

    public static function profile(int $shop, array $profile): array
    {
        $document = self::document($shop);
        $published = [];
        $native = self::nativeFields();
        if (!$native || RaShopFeatures::allows($shop, 'website-branch-details')) {
            foreach (self::branches($shop)->whereIn('id', array_column($profile['branches'], 'id'))->get() as $branch) {
                $fields = self::choices($branch, $document, $native);
                $published[(int) $branch->id] = self::values(array_intersect_key((array)$branch, array_flip($fields)));
            }
        }
        $main = [];
        foreach ($profile['branches'] as &$branch) {
            // The base profile already decides which branches and addresses are public.
            unset($branch['phone'], $branch['email'], $branch['opening_hours']);
            $branch += $published[(int) $branch['id']] ?? [];
            if ((int) $branch['id'] === (int) $profile['mainBranchId']) $main = self::values($branch);
        }
        unset($branch);
        $profile['publicContact'] = self::values($document) + $main;
        return $profile;
    }
}
