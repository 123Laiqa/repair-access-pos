<?php

namespace App\Services;

use App\Models\RaShop;
use App\Models\User;
use App\Support\RaActiveBranch;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class RaAppBuilder
{
    public const THEMES = ['retail' => ['match@1' => 'Match my website', 'studio@1' => 'Studio'], 'trade' => ['bench@1' => 'Parts desk', 'studio@1' => 'Studio']];

    public const CONCEPTS = [
        'retail' => ['signature@2' => 'Match my website', 'care@2' => 'Pocket Care'],
        'trade' => ['supply@2' => 'Supply Desk', 'workshop@2' => 'Workshop', 'ledger@2' => 'Ledger'],
    ];

    public static function catalogue(string $kind): array
    {
        return config('ra_mobile_builder.concepts') === true ? self::CONCEPTS[$kind] : self::THEMES[$kind];
    }

    public const NEXT = [
        'draft' => ['submitted'],
        'submitted' => ['in review', 'blocked'],
        'in review' => ['changes requested', 'preview ready', 'blocked'],
        'preview ready' => ['changes requested', 'approved'],
        'approved' => ['building/testing', 'blocked'],
        'building/testing' => ['submitted to store', 'blocked'],
        'submitted to store' => ['live', 'blocked'],
        'blocked' => ['in review'],
    ];

    public static function pilot(): bool
    {
        return config('ra_mobile_builder.enabled') === true && app()->environment('local', 'testing', 'staging')
            && preg_match('/^[1-9][0-9]*$/D', (string) config('ra_mobile_builder.shop'))
            && preg_match('/^[1-9][0-9]*$/D', (string) config('ra_mobile_builder.branch'));
    }

    public static function visible(?User $u): bool
    {
        return self::pilot() && $u && ! $u->ra_support_grant_id && ! $u->trashed() && $u->ra_status === 'active'
            && (string) $u->ra_shop_id === (string) config('ra_mobile_builder.shop')
            && ($u->ra_role === 'owner' || ($u->ra_role === 'manager' && (string) $u->id === (string) config('ra_mobile_builder.reviewer')))
            && RaActiveBranch::id($u) === (int) config('ra_mobile_builder.branch')
            && RaShopFeatures::allows($u->ra_shop_id, 'retail-website');
    }

    public static function host(): string
    {
        $domain = (string) config('ra_mobile_builder.verified_domain');
        $host = 'testmobileapp.'.$domain;
        abort_unless(self::pilot() && str_contains($domain, '.') && strtolower($domain) === $domain
            && ! str_ends_with($domain, '.') && ! filter_var($domain, FILTER_VALIDATE_IP)
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && $host !== config('ra_mobile_builder.staff_host'), 404);

        return $host;
    }

    public function __construct(public User $actor, public int $shop, public int $branch)
    {
        abort_unless(self::visible($actor) && $shop === (int) $actor->ra_shop_id && $branch === (int) config('ra_mobile_builder.branch'), 403);
        abort_unless(RaShop::whereKey($shop)->where('status', 'approved')->exists() && ! RaPrivacyLock::active($shop), 403);
        $host = self::host();
        abort_unless(DB::table('ra_storefront_domains')->where('domain', config('ra_mobile_builder.verified_domain'))
            ->where('ra_shop_id', $shop)->where(fn ($q) => $q->whereNull('default_branch_id')->orWhere('default_branch_id', $branch))->exists(), 403);
        abort_if(DB::table('ra_storefront_domains')->where('domain', $host)->exists()
            || DB::table('ra_frontend_sites')->where('host', $host)->exists(), 409);
    }

    public function scope(): array
    {
        return ['shop' => $this->shop, 'branch' => $this->branch];
    }

    public function binding(bool $ready = true): ?object
    {
        $row = DB::table('ra_app_bindings')->where($this->scope() + ['host' => self::host()])->first();
        if ($ready) {
            abort_unless($row && $row->id === config('ra_mobile_builder.binding'), 409);
        }

        return $row;
    }

    public function services(string $kind): array
    {
        if (! isset(self::THEMES[$kind]) || config('ra_mobile_builder.'.$kind) !== true) {
            return [];
        }
        $features = RaShopFeatures::states($this->shop);
        $sections = RaWebsiteSections::states($this->shop);
        $map = $kind === 'retail' ? ['repair' => 'retail-repairs', 'buy' => 'retail-checkout', 'sell' => 'retail-buyback', 'accessories' => 'retail-accessories']
            : (RaTradeWebsite::accountsEnabled() ? ['parts' => 'retail-wholesale'] : []);
        $out = [];
        foreach ($map as $key => $feature) {
            if ($sections[$key]['enabled'] && $sections[$key]['published'] && $features[$feature]['enabled']
                && ($key !== 'accessories' || $features['retail-checkout']['enabled'])) {
                $out[$key] = $sections[$key]['name'];
            }
        }

        if ($kind === 'retail' && $out && config('ra_mobile_builder.concepts') === true) {
            $out['test'] = 'Test My Phone';
        }
        if ($kind === 'trade' && RaTradeWebsiteBulk::enabled()) {
            if (isset($out['parts'])) {
                $out['history'] = 'Orders';
            }
            if ($sections['repair']['enabled'] && $features['retail-repairs']['enabled'] && $features['retail-trade']['enabled']) {
                $out['bulk'] = 'Bulk repairs';
            }
        }

        return $out;
    }

    public function brand(): array
    {
        $site = DB::table('ra_theme_sites')->where('ra_shop_id', $this->shop)->where('live_domain', config('ra_mobile_builder.verified_domain'))->first();
        $live = json_decode($site->live_branding ?? '{}', true);
        $shop = RaShop::findOrFail($this->shop);
        $path = array_key_exists('logo_path', $live ?? []) ? $live['logo_path'] : $shop->logo_path;
        $logo = null;
        if ($path && preg_match('~^'.$this->shop.'/[a-zA-Z0-9_-]+\.(png|jpg|webp)$~D', $path)) {
            $bytes = Storage::disk('local')->get('website-media/'.$path);
            if ($bytes && strlen($bytes) <= 1048576 && ($img = @getimagesizefromstring($bytes)) && in_array($img['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)) {
                $logo = 'data:'.$img['mime'].';base64,'.base64_encode($bytes);
            }
        }

        return ['name' => $shop->name, 'logo' => $logo, 'colour' => $live['primary'] ?? '#164a83', 'font' => RaAppearance::FONTS[$live['font'] ?? 'default'][1] ?? RaAppearance::FONTS['default'][1]];
    }

    public function revisions(string $kind)
    {
        return DB::table('ra_app_revisions')->where($this->scope() + ['kind' => $kind, 'binding' => $this->binding()->id])->orderByDesc('id');
    }

    public static function renderer(string $theme): string
    {
        $dir = resource_path('views/ra/mobile-builder/');
        $hash = hash_file('sha256', $dir.'phone.blade.php');

        return str_ends_with($theme, '@2') ? hash('sha256', $hash.hash_file('sha256', $dir.'concept.blade.php')) : $hash;
    }

    public function usable(string $kind, array $data): bool
    {
        return (isset(self::THEMES[$kind][$data['theme']]) || isset(self::catalogue($kind)[$data['theme']]))
            && $data['renderer'] === self::renderer($data['theme'])
            && ! array_diff($data['services'], array_keys($this->services($kind)));
    }

    public function current(string $kind, int $id): object
    {
        $row = $this->revisions($kind)->first();
        abort_unless($row && $row->id === $id, 409);
        $data = json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR);
        abort_unless($this->usable($kind, $data), 409);

        return $row;
    }

    public function event(int $id, string $status, ?string $note = null): void
    {
        DB::table('ra_app_events')->insert(['revision' => $id, 'actor' => $this->actor->id, 'status' => $status, 'note' => $note, 'created_at' => now()]);
    }
}
