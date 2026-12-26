<?php

namespace App\Services\Prices;

use App\Services\RepairPrices\RaRepairPriceSheet as Sheet;
use App\Support\RaBrandOrder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Which device types, brands and models a shop shows, in what order, and with which picture (owner's design, 26 Dec 2026).
 * Newest launch first. Once the shop has moved a model by hand its order is kept, and a model added later still goes in beside
 * the phones of its year. Unticking hides; nothing is deleted.
 */
final class RaPriceModels
{
    public const KINDS = ['types' => 'ra_device_types', 'brands' => 'ra_device_brands'];
    /** One picture everywhere, or a different one for a tab. */
    public const USES = ['all', 'repairs', 'buy', 'sell'];
    /** Device types we offer a shop that does not have them yet. */
    public const TYPES = ['Mobile phones', 'Tablets', 'Laptops', 'Smartwatches', 'Consoles', 'Cameras', 'Earbuds', 'E-readers', 'Desktops'];

    public static function ready(): bool
    {
        static $ready = false;
        return $ready = $ready || Schema::hasColumn('ra_catalog_devices', 'page_position');
    }

    public static function on(int $shop): bool
    {
        return RaPriceGrades::on($shop) && self::ready();
    }

    public static function fold(?string $name): string
    {
        return trim(preg_replace('/[^a-z0-9+]+/', ' ', mb_strtolower((string) $name)) ?? '');
    }

    // ---------------------------------------------------------------- launch years and the order

    /** "Samsung Galaxy S24" and "Galaxy S24" are the same phone, and a brand called iPhone is Apple's. */
    private static function key(string $maker, string $model): string
    {
        $b = self::fold($maker); $m = self::fold($model);
        if (str_starts_with($m, $b.' ') && $b !== 'iphone') $m = substr($m, strlen($b) + 1);
        return ($b === 'iphone' ? 'apple' : $b).'|'.$m;
    }

    /** Years we know from our own device list: ["brand|model" => year]. */
    private static function known(): array
    {
        static $years;
        if ($years !== null) return $years;
        $years = [];
        foreach ((array) require database_path('data/ra_device_catalogue_2026.php') as $x) $years[self::key($x[1], $x[3])] = (int) $x[4];
        return $years;
    }

    /** Sets ->year (what the shop typed, else ours, else null) on each model. */
    public static function years(Collection $models): Collection
    {
        $known = self::known();
        $master = $models->pluck('master_id')->filter()->unique()->values();
        $theirs = $master->isEmpty() ? collect() : DB::table('ra_master_catalogue')->whereIn('id', $master)->whereNotNull('release_year')->pluck('release_year', 'id');
        return $models->each(function ($m) use ($known, $theirs) {
            $m->year = (int) (($m->release_year ?? null) ?: ($theirs[$m->master_id ?? 0] ?? null) ?: ($known[self::key($m->maker, $m->model)] ?? 0)) ?: null;
        });
    }

    /** The models of ONE brand and type, in order. Each needs ->rank (Sheet::rank), ->year and ->page_position. */
    public static function order(Collection $models): Collection
    {
        // A model with no year is placed by its number, beside the ones we do know in the same line.
        $lines = [];
        foreach ($models as $m) if ($m->year && $m->rank[1]) $lines[$m->rank[0]][$m->rank[1]] = max($lines[$m->rank[0]][$m->rank[1]] ?? 0, $m->year);
        foreach ($models as $m) {
            $m->at = (float) $m->year;
            if ($m->year || !($line = $lines[$m->rank[0]] ?? [])) continue;
            $n = $m->rank[1];
            $above = array_filter($line, fn ($k) => $k > $n, ARRAY_FILTER_USE_KEY);
            $m->at = isset($line[$n]) ? (float) $line[$n] : ($above ? $above[min(array_keys($above))] - .5 : max($line) + .5);
        }
        $natural = $models->sort(fn ($a, $b) => $b->at <=> $a->at ?: $b->rank <=> $a->rank ?: strnatcasecmp($b->model, $a->model))->values();
        if (!$natural->contains(fn ($m) => $m->page_position !== null)) return $natural;
        $index = $natural->pluck('id')->flip();
        $out = $natural->filter(fn ($m) => $m->page_position !== null)->sort(fn ($a, $b) => $a->page_position <=> $b->page_position ?: $index[$a->id] <=> $index[$b->id])->values()->all();
        foreach ($natural as $m) {
            if ($m->page_position !== null) continue;
            // Right after the closest newer one, wherever the shop put that; with nothing newer it goes to the top.
            $i = 0; $near = -1;
            foreach ($out as $at => $x) if ($index[$x->id] < $index[$m->id] && $index[$x->id] > $near) { $near = $index[$x->id]; $i = $at + 1; }
            array_splice($out, $i, 0, [$m]);
        }
        return collect($out);
    }

    /** Every model of the shop, brand by brand as it came, each brand in the shop's order. Hidden types and brands are left out. */
    public static function arrange(int $shop, Collection $models): Collection
    {
        if (!self::on($shop) || $models->isEmpty()) return $models;
        $off = [DB::table('ra_device_types')->where('ra_shop_id', $shop)->where('on_page', false)->pluck('id')->flip(), DB::table('ra_device_brands')->where('ra_shop_id', $shop)->where('on_page', false)->pluck('id')->flip()];
        $models = self::years($models->reject(fn ($m) => isset($off[0][$m->type_id]) || isset($off[1][$m->brand_id])));
        return $models->groupBy(fn ($m) => $m->brand_id.':'.$m->brand)->flatMap(fn ($some) => self::order($some))->values();
    }

    // ---------------------------------------------------------------- the pages

    private static function pictures(?string $json): array
    {
        return array_intersect_key(array_filter((array) json_decode((string) $json, true), 'is_string'), array_flip(self::USES));
    }

    private static function urls(array $pictures): array
    {
        return array_map(fn ($p) => url('/website-media/'.$p), $pictures);
    }

    /** Device types as tiles: the shop's own, then the ones we can add. */
    public static function types(int $shop): array
    {
        $n = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('active', true)->groupBy('device_type_id')->selectRaw('device_type_id, count(*) n')->pluck('n', 'device_type_id');
        $own = DB::table('ra_device_types')->where('ra_shop_id', $shop)->orderBy('id')->get()->map(fn ($t) => ['id' => (int) $t->id, 'n' => $t->name, 'on' => (bool) $t->on_page, 'pic' => (object) self::urls(self::pictures($t->pictures)), 'art' => self::art($t->name), 'count' => (int) ($n[$t->id] ?? 0)]);
        $order = array_flip(['phone', 'tablet', 'laptop', 'watch', 'console']);
        $own = $own->sortBy(fn ($t) => [$order[$t['art']] ?? 9, $t['id']])->values();
        $have = $own->pluck('art')->flip();
        $new = collect(self::TYPES)->reject(fn ($x) => isset($have[self::art($x)]) || $own->contains(fn ($t) => self::fold($t['n']) === self::fold($x)))
            ->map(fn ($x) => ['id' => 0, 'n' => $x, 'on' => false, 'pic' => (object) [], 'art' => self::art($x), 'count' => 0]);
        return $own->concat($new)->values()->all();
    }

    /** Brands of one device type as tiles: the shop's own, then ours. */
    public static function brands(int $shop, int $type): array
    {
        $t = self::own('types', $shop, $type);
        $n = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('device_type_id', $type)->where('active', true)->groupBy('device_brand_id')->selectRaw('device_brand_id, count(*) n')->pluck('n', 'device_brand_id');
        $own = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->where('device_type_id', $type)->get()->map(fn ($b) => ['id' => (int) $b->id, 'n' => $b->name, 'on' => (bool) $b->on_page, 'pic' => (object) self::urls(self::pictures($b->pictures)), 'art' => '', 'count' => (int) ($n[$b->id] ?? 0)]);
        $have = $own->map(fn ($b) => self::fold($b['n']))->flip();
        $new = self::masterBrands($t->name)->reject(fn ($x) => isset($have[self::fold($x)]))->unique(fn ($x) => self::fold($x))->map(fn ($x) => ['id' => 0, 'n' => $x, 'on' => false, 'pic' => (object) [], 'art' => '', 'count' => 0]);
        return $own->concat($new)->sortBy(fn ($b) => [RaBrandOrder::rank($b['n']), mb_strtolower($b['n'])])->values()->all();
    }

    private static function masterTypes(string $type): Collection
    {
        $art = self::art($type);
        return DB::table('ra_master_catalogue')->where('kind', 'type')->where('published', true)->get(['id', 'name'])->filter(fn ($x) => self::art($x->name) === $art && ($art !== '' || self::fold($x->name) === self::fold($type)))->pluck('id');
    }

    private static function masterBrands(string $type): Collection
    {
        $ids = self::masterTypes($type);
        $names = $ids->isEmpty() ? collect() : DB::table('ra_master_catalogue')->where('kind', 'brand')->where('published', true)->whereIn('parent_id', $ids)->pluck('name');
        // The brands shops sell most are offered for phones even before our catalogue has them.
        return self::art($type) === 'phone' ? $names->concat((array) config('ra_price_page.brands')) : $names;
    }

    /** Our models for this brand, from the Super Admin catalogue: [name fold => row]. */
    private static function masterModels(string $type, string $brand): Collection
    {
        $types = self::masterTypes($type);
        if ($types->isEmpty()) return collect();
        $brands = DB::table('ra_master_catalogue')->where('kind', 'brand')->where('published', true)->whereIn('parent_id', $types)->get(['id', 'name'])->filter(fn ($b) => self::fold($b->name) === self::fold($brand))->pluck('id');
        if ($brands->isEmpty()) return collect();
        $parents = $brands->concat(DB::table('ra_master_catalogue')->where('kind', 'series')->where('published', true)->whereIn('parent_id', $brands)->pluck('id'));
        return DB::table('ra_master_catalogue')->where('kind', 'model')->where('published', true)->whereIn('parent_id', $parents)->get(['id', 'name', 'release_year', 'image_url'])->keyBy(fn ($m) => self::fold($m->name));
    }

    private static function brandModels(int $shop, object $brand): Collection
    {
        return DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('device_brand_id', $brand->id)->where('device_type_id', $brand->device_type_id)->get()
            ->map(function ($m) use ($brand) {
                $m->id = (int) $m->id; $m->maker = $brand->name; $m->model = trim($m->model);
                $m->rank = Sheet::rank(Sheet::brand($brand->name, $m->model), $m->model);
                return $m;
            });
    }

    /** The models page for one brand: the shop's own models and the ones in our catalogue it does not have yet, in order. */
    public static function models(int $shop, int $brandId): array
    {
        $brand = self::own('brands', $shop, $brandId);
        $type = self::own('types', $shop, (int) $brand->device_type_id);
        $own = self::brandModels($shop, $brand);
        $ours = self::masterModels($type->name, $brand->name);
        $have = $own->keyBy(fn ($m) => self::fold($m->model)); $linked = $own->pluck('master_id')->filter()->flip();
        $new = $ours->reject(fn ($x, $k) => isset($have[$k]) || isset($linked[$x->id]))->map(fn ($x) => (object) ['id' => 'm'.$x->id, 'model' => $x->name, 'maker' => $brand->name, 'active' => 0, 'master_id' => $x->id, 'release_year' => $x->release_year,
            'page_position' => null, 'created_at' => null, 'rank' => Sheet::rank(Sheet::brand($brand->name, $x->name), $x->name)])->values();
        $all = self::order(self::years($own->concat($new)));
        $photos = DB::table('ra_catalog_media')->where('ra_shop_id', $shop)->where('entity_type', 'model')->whereIn('entity_id', $own->pluck('id'))->pluck('entity_id')->flip();
        $masterPics = DB::table('ra_master_catalogue')->whereIn('id', $all->pluck('master_id')->filter()->unique()->values())->whereNotNull('image_url')->pluck('image_url', 'id');
        $priced = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->whereIn('device_id', $own->pluck('id'))->where('is_active', true)->distinct()->pluck('device_id')->flip();
        $week = now()->subDays(7)->toDateTimeString();
        $fresh = $own->filter(fn ($m) => $m->created_at && $m->created_at > $week)->pluck('id');
        // A whole brand loaded at once is not "just added".
        if ($fresh->count() > 5 && $fresh->count() * 2 > $own->count()) $fresh = collect();
        return ['moved' => $own->contains(fn ($m) => $m->page_position !== null), 'rows' => $all->map(fn ($m) => ['id' => (string) $m->id, 'n' => $m->model, 'on' => (bool) $m->active, 'y' => $m->year, 'own' => is_int($m->id),
            'new' => $fresh->contains($m->id), 'none' => is_int($m->id) && $m->active && !isset($priced[$m->id]),
            'pic' => is_int($m->id) && isset($photos[$m->id]) ? route('ra.catalog2.image.show', ['kind' => 'model', 'id' => $m->id]) : (str_starts_with((string) ($masterPics[$m->master_id] ?? ''), 'https://') ? $masterPics[$m->master_id] : '')])->all()];
    }

    // ---------------------------------------------------------------- saving

    public static function own(string $kind, int $shop, int $id): object
    {
        $row = DB::table(self::KINDS[$kind])->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($row, 404);
        return $row;
    }

    private static function name(string $name, int $max = 100): string
    {
        $name = mb_substr(trim(preg_replace('/[\p{C}\s]+/u', ' ', $name) ?? ''), 0, $max);
        if ($name === '') throw ValidationException::withMessages(['name' => 'Type a name.']);
        return $name;
    }

    /** Adds a device type or a brand, or shows it again when the shop already has it. */
    public static function add(int $shop, int $actor, string $kind, string $name, int $type = 0): int
    {
        $name = self::name($name);
        return DB::transaction(function () use ($shop, $actor, $kind, $name, $type) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            if ($kind === 'brands') self::own('types', $shop, $type);
            $q = DB::table(self::KINDS[$kind])->where('ra_shop_id', $shop)->when($kind === 'brands', fn ($q) => $q->where('device_type_id', $type));
            $old = (clone $q)->whereRaw('LOWER(name)=?', [mb_strtolower($name)])->first(['id']);
            if ($old) { DB::table(self::KINDS[$kind])->where('id', $old->id)->update(['on_page' => true, 'updated_at' => now()]); return (int) $old->id; }
            $id = DB::table(self::KINDS[$kind])->insertGetId(['ra_shop_id' => $shop, 'name' => $name, 'on_page' => true, 'created_at' => now(), 'updated_at' => now()] + ($kind === 'brands' ? ['device_type_id' => $type] : []));
            self::audit($shop, $actor, 'prices.'.$kind.'-added', ['id' => $id, 'name' => $name]);
            return $id;
        });
    }

    /** Which tiles are ticked. $names are ticked ones the shop did not have. */
    public static function show(int $shop, int $actor, string $kind, array $on, array $names, int $type = 0): void
    {
        DB::transaction(function () use ($shop, $actor, $kind, $on, $names, $type) {
            $q = fn () => DB::table(self::KINDS[$kind])->where('ra_shop_id', $shop)->when($kind === 'brands', fn ($q) => $q->where('device_type_id', $type));
            if ($kind === 'brands') self::own('types', $shop, $type);
            $ids = $q()->lockForUpdate()->pluck('id')->map(fn ($i) => (int) $i)->all();
            if (array_diff($on, $ids)) abort(404);
            if ($ids && !$on && !$names) throw ValidationException::withMessages(['on' => $kind === 'types' ? 'Keep at least one device type.' : 'Keep at least one brand.']);
            $q()->whereIn('id', $on)->where('on_page', false)->update(['on_page' => true, 'updated_at' => now()]);
            $q()->whereIn('id', array_diff($ids, $on))->where('on_page', true)->update(['on_page' => false, 'updated_at' => now()]);
            foreach ($names as $n) self::add($shop, $actor, $kind, $n, $type);
            self::audit($shop, $actor, 'prices.'.$kind.'-shown', ['on' => count($on) + count($names), 'off' => count(array_diff($ids, $on))]);
        });
    }

    /** One new model typed by the shop, with the year it came out. */
    public static function addModel(int $shop, int $actor, int $brandId, string $name, ?int $year): int
    {
        $brand = self::own('brands', $shop, $brandId);
        $type = self::own('types', $shop, (int) $brand->device_type_id);
        return self::putModel($shop, $actor, $brand, $type, self::name($name, 150), null, $year);
    }

    private static function putModel(int $shop, int $actor, object $brand, object $type, string $name, ?int $master, ?int $year): int
    {
        return DB::transaction(function () use ($shop, $actor, $brand, $type, $name, $master, $year) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $q = fn () => DB::table('ra_catalog_devices')->where('ra_shop_id', $shop);
            $old = ($master ? $q()->where('master_id', $master)->first() : null)
                ?? $q()->where('device_brand_id', $brand->id)->where('device_type_id', $type->id)->get()->first(fn ($m) => self::fold($m->model) === self::fold($name));
            if ($old) {
                $q()->where('id', $old->id)->update(['active' => 1, 'updated_at' => now()] + ($master && !$old->master_id ? ['master_id' => $master] : []) + ($year ? ['release_year' => $year] : []));
                return (int) $old->id;
            }
            if ($q()->whereRaw('LOWER(brand)=?', [mb_strtolower($brand->name)])->whereRaw('LOWER(model)=?', [mb_strtolower($name)])->where(fn ($w) => $w->whereNull('device_type_id')->orWhere('device_type_id', $type->id))->exists())
                throw ValidationException::withMessages(['name' => $name.' is already in your device list without a brand and type. Open it there first.']);
            $id = $q()->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type->id, 'device_brand_id' => $brand->id, 'device_type' => $type->name, 'brand' => $brand->name, 'model' => $name, 'active' => 1,
                'master_id' => $master, 'release_year' => $year, 'created_at' => now(), 'updated_at' => now()]);
            self::audit($shop, $actor, 'prices.model-added', ['id' => $id, 'model' => $name]);
            return $id;
        });
    }

    /**
     * The models page saved: which are ticked, and the order. $order null leaves the order alone, [] goes back to newest first,
     * and a list is the shop's own order. An id like m12 is one of ours the shop has just ticked.
     */
    public static function saveModels(int $shop, int $actor, int $brandId, array $on, ?array $order): array
    {
        $brand = self::own('brands', $shop, $brandId);
        $type = self::own('types', $shop, (int) $brand->device_type_id);
        $ours = self::masterModels($type->name, $brand->name)->keyBy(fn ($m) => 'm'.$m->id);
        return DB::transaction(function () use ($shop, $actor, $brand, $type, $on, $order, $ours) {
            $q = fn () => DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('device_brand_id', $brand->id)->where('device_type_id', $brand->device_type_id);
            $ids = $q()->lockForUpdate()->pluck('id')->map(fn ($i) => (string) $i)->all();
            $new = array_values(array_diff($on, $ids));
            foreach ($new as $x) abort_unless(isset($ours[$x]), 404);
            $made = [];
            foreach ($new as $x) $made[$x] = (string) self::putModel($shop, $actor, $brand, $type, $ours[$x]->name, (int) $ours[$x]->id, null);
            $keep = array_intersect($on, $ids);
            $q()->whereIn('id', $keep)->where('active', false)->update(['active' => 1, 'updated_at' => now()]);
            $off = $q()->whereIn('id', array_diff($ids, $keep, array_values($made)))->where('active', true)->update(['active' => 0, 'updated_at' => now()]);
            if ($order !== null) {
                $q()->update(['page_position' => null]);
                $n = 0; $seen = [];
                foreach ($order as $x) {
                    $id = $made[$x] ?? $x;
                    if (isset($seen[$id]) || !(in_array($id, $ids, true) || in_array($id, $made, true))) continue;
                    $seen[$id] = true;
                    $q()->where('id', $id)->update(['page_position' => ++$n]);
                }
            }
            self::audit($shop, $actor, 'prices.models-saved', ['brand' => (int) $brand->id, 'added' => count($made), 'hidden' => $off, 'order' => $order === null ? 'same' : ($order ? 'own' : 'newest first')]);
            return ['added' => count($made), 'hidden' => $off];
        });
    }

    public static function year(int $shop, int $id, ?int $year): void
    {
        abort_unless(DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('id', $id)->exists(), 404);
        DB::table('ra_catalog_devices')->where('id', $id)->update(['release_year' => $year, 'updated_at' => now()]);
    }

    // ---------------------------------------------------------------- pictures

    /** The picture customers see for a device type or a brand, everywhere or for one tab. No file takes it away again. */
    public static function picture(int $shop, int $actor, string $kind, int $id, string $use, ?UploadedFile $file): array
    {
        abort_unless(in_array($use, self::USES, true), 404);
        self::own($kind, $shop, $id);
        $path = null;
        if ($file) {
            $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$file->getMimeType()] ?? null;
            if (!$ext || !$file->isValid() || $file->getSize() > 3072 * 1024 || !@getimagesize($file->getRealPath())) throw ValidationException::withMessages(['picture' => 'Use a JPG, PNG or WebP picture under 3 MB.']);
            $path = $shop.'/'.($kind === 'types' ? 'type' : 'brand').'-'.Str::lower(Str::random(16)).'.'.$ext;
            Storage::disk('local')->putFileAs('website-media/'.$shop, $file, basename($path));
        }
        [$now, $old] = DB::transaction(function () use ($shop, $kind, $id, $use, $path) {
            $row = DB::table(self::KINDS[$kind])->where('id', $id)->lockForUpdate()->first(['pictures']);
            $now = self::pictures($row->pictures); $before = $now;
            // One picture for all of them replaces the separate ones.
            if ($use === 'all') $now = [];
            unset($now[$use]);
            if ($path) $now[$use] = $path;
            DB::table(self::KINDS[$kind])->where('id', $id)->update(['pictures' => $now ? json_encode($now) : null, 'updated_at' => now()]);
            return [$now, array_diff($before, $now)];
        });
        foreach ($old as $p) if (preg_match('~^'.$shop.'/(type|brand)-[a-z0-9]{16}\.(png|jpg|webp)$~D', $p)) Storage::disk('local')->delete('website-media/'.$p);
        self::audit($shop, $actor, 'prices.picture', ['kind' => $kind, 'id' => $id, 'for' => $use, 'removed' => !$path]);
        return self::urls($now);
    }

    /** For the website: ['types' => [name => [use => url]], 'brands' => [...]]. Only what the shop picked. */
    public static function forWebsite(int $shop): array
    {
        if (!self::on($shop)) return [];
        $out = [];
        foreach (self::KINDS as $kind => $table) foreach (DB::table($table)->where('ra_shop_id', $shop)->where('on_page', true)->whereNotNull('pictures')->orderBy('id')->get(['name', 'pictures']) as $x)
            if ($p = self::urls(self::pictures($x->pictures))) $out[$kind][$x->name] ??= $p;
        return $out;
    }

    /** Which of our drawings suits a device type: phone, tablet, laptop, watch, console, or ''. */
    public static function art(string $type): string
    {
        $n = mb_strtolower($type);
        foreach (['camera' => 'camera', 'earbud|headphone|airpod' => 'earbuds', 'reader|kindle' => 'reader', 'desktop|imac' => 'desktop'] as $p => $a) if (preg_match("/$p/", $n)) return $a;
        $t = Sheet::type($type, '');
        return $t !== 'phone' || preg_match('/phone|mobile|handset|samsung|android/', $n) ? $t : '';
    }

    private static function audit(int $shop, int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
