<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RaMasterCatalogueController extends Controller
{
    private const TABLES = ['type'=>'ra_device_types','brand'=>'ra_device_brands','series'=>'ra_device_series','model'=>'ra_catalog_devices'];
    private function admin(Request $r): void
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(),403);
    }
    private function shop(Request $r, bool $write = false): int
    {
        $u = $r->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && in_array($u->ra_role,$write ? ['manager','owner'] : ['manager','owner','cashier','technician'],true),403);
        abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
        return (int)$u->ra_shop_id;
    }
    private function searchPattern(Request $request): ?string
    {
        $term = $request->input('q', '');
        abort_unless(is_string($term) || $term === null, 422);
        $term = trim((string) $term);
        abort_if(mb_strlen($term) > 150, 422);
        return $term === '' ? null : '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }
    public function manage(Request $r)
    {
        $this->admin($r);
        $sections = ['type' => 'Device Types', 'brand' => 'Brands', 'model' => 'Models'];
        $section = $r->input('section', 'type');
        abort_unless(is_string($section) && (isset($sections[$section]) || $section === 'all'), 404);

        $query = DB::table('ra_master_catalogue')->orderBy('sort_order')->orderByRaw("CASE WHEN kind='brand' THEN (".\App\Support\RaBrandOrder::sql('name').") ELSE 0 END")->orderBy('name')->orderBy('id');
        $nodes = (clone $query)->where('kind', '!=', 'model')->get()->keyBy('id');
        if (($pattern = $this->searchPattern($r)) !== null) {
            $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]);
        }
        if ($section === 'all') {
            $entries = $query->paginate(50)->withQueryString();

            return view('ra.catalog.master', compact('nodes', 'entries'));
        }

        $types = $nodes->where('kind', 'type');
        $typeId = $r->integer('device_type');
        $typeId = $types->has($typeId) && $section !== 'type' ? $typeId : 0;
        $brands = $nodes->where('kind', 'brand')->when($typeId, fn ($items) => $items->where('parent_id', $typeId));
        $brandId = $r->integer('brand');
        $brandId = $brands->has($brandId) && $section === 'model' ? $brandId : 0;
        $modelBrands = $brandId ? $brands->only($brandId) : $brands;
        $series = $nodes->where('kind', 'series')->whereIn('parent_id', $modelBrands->keys());
        $parents = $section === 'brand' ? ($typeId ? $types->only($typeId) : $types) : $modelBrands->union($series);

        $query->where('kind', $section);
        if ($section === 'brand' && $typeId) {
            $query->where('parent_id', $typeId);
        }
        if ($section === 'model' && ($typeId || $brandId)) {
            $query->whereIn('parent_id', $parents->keys()->all());
        }
        if ($section === 'model') $query->reorder()->orderByRaw(self::parentOrder($nodes, 'parent_id'))->orderBy('sort_order')->orderBy('name')->orderBy('id');
        $entries = $query->paginate(48)->withQueryString();

        return view('ra.catalog.master-sections', compact('sections', 'section', 'nodes', 'types', 'typeId', 'brands', 'brandId', 'parents', 'entries'));
    }
    public function save(Request $r)
    {
        $this->admin($r);
        $r->validate([
            'gallery_images' => 'nullable|array|max:4',
            'gallery_images.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:3072',
            'gallery_credit' => 'nullable|required_with:gallery_images|string|max:400',
            'gallery_source' => 'nullable|url:http,https|max:1500',
        ]);
        $data = $r->validate(['id'=>'nullable|integer','kind'=>'required|in:type,brand,series,model','parent_id'=>'required|integer|min:0','name'=>'required|string|max:150','sort_order'=>'required|integer|min:1|max:999999','image'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:3072','credit'=>'nullable|required_with:image|string|max:400','source_url'=>'nullable|url:http,https|max:1500']);
        $p = DB::table('ra_master_catalogue')->find($data['parent_id']);
        $parents = ['type'=>[],'brand'=>['type'],'series'=>['brand'],'model'=>['brand','series']];
        abort_unless($data['kind']==='type' ? (int)$data['parent_id']===0 : ($p && in_array($p->kind,$parents[$data['kind']],true)),422);
        $id=$data['id']??null;
        $r->validate(['name'=>Rule::unique('ra_master_catalogue')->where('parent_id',$data['parent_id'])->where('kind',$data['kind'])->ignore((int)$id)]);
        if ($id) {
            $existing=DB::table('ra_master_catalogue')->find($id);
            abort_unless($existing && $existing->kind===$data['kind'] && $existing->parent_id==$data['parent_id'],422);
        }
        unset($data['id'], $data['image']);
        $data = \Illuminate\Support\Arr::except($data, ['gallery_images', 'gallery_credit', 'gallery_source']);
        $disk = Storage::disk('public');
        $stored = [];
        try {
            if ($r->hasFile('image')) {
                $path = $r->file('image')->store('repair-access/master', 'public');
                abort_unless($path, 500);
                $stored[] = $path;
                $data['image_url'] = $disk->url($path);
            }
            $added = [];
            foreach ($r->file('gallery_images', []) as $file) {
                $path = $file->store('repair-access/master', 'public');
                abort_unless($path, 500);
                $stored[] = $path;
                $added[] = ['path' => $path, 'credit' => $r->input('gallery_credit'), 'source_url' => $r->input('gallery_source')];
            }
            DB::transaction(function () use ($id, $data, $added, $disk) {
                $query = DB::table('ra_master_catalogue');
                $current = $id ? (clone $query)->where('id', $id)->lockForUpdate()->first() : null;
                abort_if($id && !$current, 404);
                if ($added) {
                    $gallery = array_merge($this->gallery($current), $added);
                    if (count($gallery) > 20) {
                        throw ValidationException::withMessages(['gallery_images' => 'A catalogue entry can hold up to 20 gallery images.']);
                    }
                    $data['gallery'] = json_encode($gallery, JSON_THROW_ON_ERROR);
                    if (empty($current->image_url) && empty($data['image_url'])) {
                        $data['image_url'] = $disk->url($added[0]['path']);
                        $data['credit'] = $added[0]['credit'];
                        $data['source_url'] = $added[0]['source_url'];
                    }
                }
                if ($id) {
                    $query->where('id', $id)->update($data);
                } else {
                    $query->insert($data);
                }
            });
        } catch (\Throwable $exception) {
            if ($stored) $disk->delete($stored);
            throw $exception;
        }
        return back()->with('message','Catalogue entry saved.');
    }

    private function gallery(?object $entry): array
    {
        return json_decode($entry->gallery ?? '[]', true) ?: [];
    }
    public function publish(Request $r, int $id)
    {
        $this->admin($r);
        DB::transaction(function () use ($id) {
            do {
                $node=DB::table('ra_master_catalogue')->where('id',$id)->lockForUpdate()->first();
                abort_unless($node,404);
                DB::table('ra_master_catalogue')->where('id',$id)->update(['published'=>true]);
                $id=(int)$node->parent_id;
            } while ($id);
        },3);
        return back()->with('message','Published to all shops.');
    }
    public function browse(Request $r)
    {
        $shop=$this->shop($r);
        $pick = $r->input('pick');
        if (in_array($pick, ['type', 'brand', 'model'], true)) {
            return $this->picker($r, $shop, $pick);
        }
        $view=$r->input('view') === 'all' ? 'all' : 'opened';
        $parents=DB::table('ra_master_catalogue')->where('published',true)->where('kind','!=','model')->get()->keyBy('id');
        $query=DB::table('ra_master_catalogue as m')->leftJoin('ra_catalog_devices as d',function ($j) use ($shop) {
            $j->on('m.id','=','d.master_id')->where('d.ra_shop_id',$shop);
        })->leftJoin('ra_catalog_media as photo',function ($j) use ($shop) {
            $j->on('photo.entity_id','=','d.id')->where('photo.ra_shop_id',$shop)->where('photo.entity_type','model');
        })->where('m.published',true)->where('m.kind','model');
        $query->join('ra_master_catalogue as p','p.id','=','m.parent_id')
            ->join('ra_master_catalogue as b',function ($join) {
                $join->on('b.id','=',DB::raw("CASE WHEN p.kind='series' THEN p.parent_id ELSE p.id END"));
            })->join('ra_master_catalogue as t','t.id','=','b.parent_id')
            ->orderBy('t.sort_order')->orderBy('t.name')->orderBy('b.sort_order')->orderByRaw(\App\Support\RaBrandOrder::sql('b.name'))->orderBy('b.name');
        if ($view!=='all') $query->whereNotNull('d.id');
        if (($pattern = $this->searchPattern($r)) !== null) {
            $query->whereRaw("(m.name LIKE ? ESCAPE '!' OR d.model LIKE ? ESCAPE '!')", [$pattern, $pattern]);
        }
        $models=$query->orderBy('m.sort_order')->orderBy('m.id')->paginate(40,['m.*','d.id as shop_model','d.model as shop_name','d.device_type_id as local_type','d.device_brand_id as local_brand','photo.path as override_path'])->withQueryString();
        return view('ra.catalog.available',compact('models','parents','view'));
    }
    /** Models sit in the order of their type and brand (parents: id => row), then newest first. Only ids of our own rows go in. */
    private static function parentOrder(\Illuminate\Support\Collection $parents, string $column): string
    {
        $type = fn ($p) => $p->kind === 'type' ? $p : (($up = $parents->get($p->parent_id)) ? ($up->kind === 'type' ? $up : $parents->get($up->parent_id)) : null);
        $brand = fn ($p) => $p->kind === 'series' ? $parents->get($p->parent_id) : $p;
        $ids = $parents->where('kind', '!=', 'type')->filter(fn ($p) => $brand($p) && $type($p))
            ->sort(fn ($a, $b) => [$type($a)->sort_order, $type($a)->name, $brand($a)->sort_order, \App\Support\RaBrandOrder::rank($brand($a)->name), $brand($a)->name]
                <=> [$type($b)->sort_order, $type($b)->name, $brand($b)->sort_order, \App\Support\RaBrandOrder::rank($brand($b)->name), $brand($b)->name])->values();
        $out = ''; $at = []; foreach ($ids as $p) { $at[$brand($p)->id] ??= count($at); $out .= ' WHEN '.(int) $p->id.' THEN '.$at[$brand($p)->id]; }

        return $out === '' ? '0' : "CASE $column$out ELSE 99999 END";
    }

    private function picker(Request $r, int $shop, string $kind)
    {
        $parents = DB::table('ra_master_catalogue')->where('published', true)->where('kind', '!=', 'model')->get()->keyBy('id');
        $typeIds = $parents->where('kind', 'type')->keys();
        $brands = $parents->where('kind', 'brand')->whereIn('parent_id', $typeIds);
        $availableParents = match ($kind) {
            'brand' => $typeIds,
            'model' => $brands->keys()->merge($parents->where('kind', 'series')->whereIn('parent_id', $brands->keys())->keys()),
            default => collect([0]),
        };
        // Device type and brand, so a shop never has to page through every model there is.
        $types = $parents->where('kind', 'type')->sortBy('sort_order');
        $typeId = $kind !== 'type' && $types->has($r->integer('device_type')) ? $r->integer('device_type') : 0;
        $brandList = \App\Support\RaBrandOrder::sort($brands->when($typeId, fn ($b) => $b->where('parent_id', $typeId)), 'name');
        $brandName = $kind === 'model' && is_string($r->input('brand')) && $brandList->contains('name', $r->input('brand')) ? $r->input('brand') : '';
        if ($kind === 'brand' && $typeId) $availableParents = collect([$typeId]);
        if ($kind === 'model' && ($typeId || $brandName !== '')) {
            $in = $brandList->when($brandName !== '', fn ($b) => $b->where('name', $brandName))->pluck('id');
            $availableParents = $in->merge($parents->where('kind', 'series')->whereIn('parent_id', $in)->keys());
        }
        $query = DB::table('ra_master_catalogue as m')->leftJoin(self::TABLES[$kind].' as local', function ($join) use ($shop) {
            $join->on('local.master_id', '=', 'm.id')->where('local.ra_shop_id', $shop);
        })->where('m.published', true)->where('m.kind', $kind)->whereIn('m.parent_id', $availableParents);
        if (($pattern = $this->searchPattern($r)) !== null) {
            $query->whereRaw("m.name LIKE ? ESCAPE '!'", [$pattern]);
        }
        $localName = $kind === 'model' ? 'model' : 'name';
        if ($kind === 'model') $query->orderByRaw(self::parentOrder($parents, 'm.parent_id'));
        $entries = $query->orderBy('m.sort_order')->orderByRaw("CASE WHEN m.kind='brand' THEN (".\App\Support\RaBrandOrder::sql('m.name').") ELSE 0 END")->orderBy('m.name')->orderBy('m.id')
            ->paginate(36, ['m.*', 'local.id as local_id', "local.$localName as local_name"])->withQueryString();
        return view('ra.catalog.master-picker', compact('entries', 'kind', 'parents', 'types', 'typeId', 'brandList', 'brandName'));
    }

    public function enable(Request $r, int $id)
    {
        $shop=$this->shop($r,true);
        $withSeries=$r->boolean('with_series');
        $selection = $r->validate(['gallery_image' => 'nullable|integer|min:0|max:19']);
        $chosenPath = null;
        $disk = Storage::disk('public');
        if (isset($selection['gallery_image'])) {
            $template = DB::table('ra_master_catalogue')->where('published', true)->find($id);
            abort_unless($template && in_array($template->kind, ['type', 'brand', 'model'], true), 404);
            $sourcePath = $this->gallery($template)[$selection['gallery_image']]['path'] ?? '';
            abort_unless(is_string($sourcePath) && str_starts_with($sourcePath, 'repair-access/master/') && $disk->exists($sourcePath), 422);
            $chosenPath = "repair-access/catalogue/$shop/{$template->kind}/".\Illuminate\Support\Str::uuid().'.'.pathinfo($sourcePath, PATHINFO_EXTENSION);
            if (!$disk->copy($sourcePath, $chosenPath)) {
                throw ValidationException::withMessages(['gallery_image' => 'Could not copy the selected image.']);
            }
        }
        $oldPath = null;
        try {
            $pick = $r->input('pick');
            $targetKind = in_array($pick, ['type', 'brand', 'model'], true) ? $pick : 'model';
            DB::transaction(function () use ($shop, $id, $withSeries, $targetKind, $chosenPath, &$oldPath) {
                DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
                $path=[];
                do {
                    $node=DB::table('ra_master_catalogue')->where('id',$id)->where('published',true)->first();
                    abort_unless($node,404);
                    $path[$node->kind]=$node;
                    $id=(int)$node->parent_id;
                } while ($id);
                $kinds = array_keys($path);
                $allowed = match ($targetKind) {
                    'type' => $kinds === ['type'],
                    'brand' => $kinds === ['brand', 'type'],
                    'model' => in_array($kinds, [['model', 'brand', 'type'], ['model', 'series', 'brand', 'type']], true),
                };
                abort_unless($allowed, 422);
                $local = [];
                $labels = [];
                foreach (array_reverse($path, true) as $kind => $node) {
                    if ($kind === 'series' && !$withSeries) continue;
                    $query = DB::table(self::TABLES[$kind])->where('ra_shop_id', $shop);
                    $match = (clone $query)->where('master_id', $node->id)->lockForUpdate()->first();
                    if (!$match) {
                        $key = [$kind === 'model' ? 'model' : 'name' => $node->name];
                        if (in_array($kind, ['brand', 'model'], true)) $key['device_type_id'] = $local['type'];
                        if (in_array($kind, ['model', 'series'], true)) $key['device_brand_id'] = $local['brand'];
                        $match = (clone $query)->where($key)->lockForUpdate()->first();
                        $values = ['master_id' => $node->id];
                        if ($kind === 'model' && !$match) {
                            // Older models can have a brand and model name with no hierarchy IDs.
                            // A fully linked model from a different device type is an independent entry.
                            $match = (clone $query)->where('brand', $labels['brand'])
                                ->where('model', $node->name)->where(fn($scope) => $scope->whereNull('device_type_id')->orWhere('device_type_id',$local['type']))
                                ->orderByDesc('device_type_id')->lockForUpdate()->first();
                            if ($match) {
                                foreach (['device_type_id' => 'type', 'device_brand_id' => 'brand'] as $column => $parent) {
                                    if ($match->$column !== null && (int) $match->$column !== (int) $local[$parent]) {
                                        throw ValidationException::withMessages(['model' => 'A model with this name already belongs to a different device type or brand in your shop. Review it in the device library.']);
                                    }
                                    if ($match->$column === null) $values[$column] = $local[$parent];
                                }
                                if ($match->device_type_id === null && filled($match->device_type)
                                    && mb_strtolower(trim($match->device_type)) !== mb_strtolower(trim($labels['type']))) {
                                    throw ValidationException::withMessages(['model' => 'The existing shop model has a different device type name. Check its device type in the device library before linking it.']);
                                }
                                if (!filled($match->device_type)) $values['device_type'] = $labels['type'];
                            }
                        }
                        if ($match && $match->master_id && $match->master_id != $node->id) {
                            throw ValidationException::withMessages(['model' => 'A different master entry is already linked to this shop record.']);
                        }
                        if ($kind === 'model' && isset($local['series']) && (!$match || $match->series_id === null)) {
                            $values['series_id'] = $local['series'];
                        }
                        if ($match) {
                            (clone $query)->where('id', $match->id)->update($values);
                        } else {
                            if ($kind === 'model') {
                                $values += ['brand' => $labels['brand'], 'device_type' => $labels['type'], 'active' => 1];
                            }
                            if ($kind !== 'series') $values += ['created_at' => now(), 'updated_at' => now()];
                            $local[$kind] = DB::table(self::TABLES[$kind])->insertGetId(['ra_shop_id' => $shop] + $key + $values);
                            $labels[$kind] = $node->name;
                            continue;
                        }
                    }
                    if (($kind === 'brand' && (int) $match->device_type_id !== (int) $local['type'])
                        || ($kind === 'series' && (int) $match->device_brand_id !== (int) $local['brand'])) {
                        throw ValidationException::withMessages(['model' => 'The linked parent has moved in your shop. Review its location in the device library before enabling this model.']);
                    }
                    $local[$kind] = $match->id;
                    if ($kind === 'type' || $kind === 'brand') $labels[$kind] = $match->name;
                }
                if ($chosenPath !== null) {
                    $media = DB::table('ra_catalog_media')->where('ra_shop_id', $shop)->where('entity_type', $targetKind)->where('entity_id', $local[$targetKind]);
                    $previous = (clone $media)->lockForUpdate()->first();
                    $oldPath = $previous->path ?? null;
                    if ($previous) {
                        $media->update(['path' => $chosenPath, 'alt_text' => null, 'updated_at' => now()]);
                    } else {
                        DB::table('ra_catalog_media')->insert(['ra_shop_id' => $shop, 'entity_type' => $targetKind, 'entity_id' => $local[$targetKind], 'path' => $chosenPath, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }, 3);
        } catch (\Throwable $exception) {
            if ($chosenPath !== null) $disk->delete($chosenPath);
            throw $exception;
        }
        if ($oldPath && str_starts_with($oldPath, "repair-access/catalogue/$shop/")) $disk->delete($oldPath);
        if (in_array($r->input('pick'), ['type', 'brand', 'model'], true)) {
            return back()->with('message', 'Saved to your shop catalogue.');
        }
        return redirect()->route('ra.master.available',['view'=>'opened'])->with('message','Model enabled.');
    }
}
