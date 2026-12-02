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
        $query = DB::table('ra_master_catalogue')->orderBy('sort_order')->orderBy('name')->orderBy('id');
        $nodes = (clone $query)->where('kind', '!=', 'model')->get()->keyBy('id');
        if (($pattern = $this->searchPattern($r)) !== null) {
            $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]);
        }
        $entries = $query->paginate(50)->withQueryString();
        return view('ra.catalog.master',compact('nodes','entries'));
    }
    public function save(Request $r)
    {
        $this->admin($r);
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
        unset($data['id'],$data['image']);
        if ($r->hasFile('image')) {
            $path=$r->file('image')->store('repair-access/master','public');
            abort_unless($path,500);
            $data['image_url']=Storage::disk('public')->url($path);
        }
        if ($id) DB::table('ra_master_catalogue')->where('id',$id)->update($data);
        else DB::table('ra_master_catalogue')->insert($data);
        return back()->with('message','Catalogue entry saved.');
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
            ->orderBy('t.sort_order')->orderBy('t.name')->orderBy('b.sort_order')->orderBy('b.name');
        if ($view!=='all') $query->whereNotNull('d.id');
        if (($pattern = $this->searchPattern($r)) !== null) {
            $query->whereRaw("(m.name LIKE ? ESCAPE '!' OR d.model LIKE ? ESCAPE '!')", [$pattern, $pattern]);
        }
        $models=$query->orderBy('m.sort_order')->orderBy('m.id')->paginate(40,['m.*','d.id as shop_model','d.model as shop_name','d.device_type_id as local_type','d.device_brand_id as local_brand','photo.path as override_path'])->withQueryString();
        return view('ra.catalog.available',compact('models','parents','view'));
    }
    public function enable(Request $r, int $id)
    {
        $shop=$this->shop($r,true);
        $withSeries=$r->boolean('with_series');
        DB::transaction(function () use ($shop,$id,$withSeries) {
            DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
            $path=[];
            do {
                $node=DB::table('ra_master_catalogue')->where('id',$id)->where('published',true)->first();
                abort_unless($node,404);
                $path[$node->kind]=$node;
                $id=(int)$node->parent_id;
            } while ($id);
            abort_unless(isset($path['model'],$path['brand'],$path['type']),422);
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
            return $local['model'];
        },3);
        return redirect()->route('ra.master.available',['view'=>'opened'])->with('message','Model enabled.');
    }
}
