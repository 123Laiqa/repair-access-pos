<?php

namespace App\Http\Controllers;

use App\Services\RaTradeConditions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class RaTradeConditionController extends RaOperationsController
{
    public function reviewKeys(Request $request, \App\Services\RaSellKeyReview $review)
    {
        abort_unless($this->member($request,['owner']) === 3 && $review::enabled(),403);
        $actor = (int)$request->user()->id;
        $ids = null;
        $ticket = '';
        if ($request->isMethod('post')) {
            abort_unless(config('ra_sell_review.apply') === true,403);
            $input = $request->validate([
                'action'=>'required|in:select,apply,undo',
                'ticket'=>'required|string|max:12000',
                'ids'=>'required_unless:action,undo|array|min:1|max:100',
                'ids.*'=>'integer|min:1|distinct',
                'batch'=>'required_if:action,undo|integer|min:1',
                'confirmed'=>'required_unless:action,select|accepted_if:action,apply',
            ]);
            $ticket = $input['ticket'];
            $ids = array_map('intval',$input['ids'] ?? []);
            if ($input['action'] !== 'select') {
                abort_unless($request->boolean('confirmed'),422);
                $review->commit($actor,$ticket,$ids,$input['action']==='undo'?(int)$input['batch']:0);
                return redirect()->route('ra.sell.conditions.keys')->with('message','Reviewed identities updated. No prices or publication settings changed.');
            }
        }
        return response()->view('ra.trade-conditions.keys',$review->preview($actor,$ids,$ticket))
            ->header('Cache-Control','private, no-store');
    }

    public function index(Request $request, RaTradeConditions $conditions)
    {
        $shop = $this->member($request, ['owner']);
        $filters = $request->validate(['q'=>'nullable|string|max:80','status'=>['nullable',Rule::in(['active','archived','all'])]]);
        $status = $filters['status'] ?? 'active';
        $term = trim($filters['q'] ?? '');
        $rows = array_values(array_filter($conditions->definitions($shop), function ($row) use ($term,$status) {
            return ($status === 'all' || (bool)$row['active'] === ($status === 'active'))
                && ($term === '' || mb_stripos($row['name'],$term) !== false);
        }));
        $scopes = $this->labels($shop,collect($rows)->pluck('scopes')->collapse()->all());
        return view('ra.trade-conditions.index',compact('rows','status','term','scopes') + ['conflicts'=>$conditions->conflicts($shop),'unmapped'=>$conditions->unmapped($shop)]);
    }

    public function create(Request $request)
    {
        $shop=$this->member($request,['owner']);
        return $this->form($request,$shop,['id'=>null,'name'=>'','bullets'=>[],'active'=>true,'scope_mode'=>'global','scopes'=>[],'version'=>'']);
    }

    public function edit(Request $request,int $id,RaTradeConditions $conditions)
    {
        $shop=$this->member($request,['owner']);
        $record=collect($conditions->definitions($shop))->firstWhere('id',$id);
        abort_unless($record,404);
        return $this->form($request,$shop,$record);
    }

    private function form(Request $request,int $shop,array $record)
    {
        $tokens=$request->old('targets');
        $selected=$request->old('scope_mode')===null ? $record['scopes'] : $this->targets(is_array($tokens)?$tokens:[]);
        return view('ra.trade-conditions.form',compact('record')+['selected'=>$this->labels($shop,$selected)]);
    }

    private function targets(array $tokens): array
    {
        $scopes=[];
        foreach ($tokens as $token) {
            if (!is_string($token) || !preg_match('/^(type|brand|model):([1-9][0-9]{0,17})$/D',$token,$m)) continue;
            $scopes[]=['kind'=>$m[1],'id'=>(int)$m[2]];
        }
        return $scopes;
    }

    private function save(Request $request,RaTradeConditions $conditions,?int $id)
    {
        $shop=$this->member($request,['owner']);
        $data=$request->validate(['name'=>'required|string|max:80','bullets'=>'nullable|string','scope_mode'=>['required',Rule::in(['global','selected'])],
            'targets'=>'nullable|array','targets.*'=>['string','distinct','regex:/^(type|brand|model):[1-9][0-9]{0,17}$/D'],
            'active'=>'required|boolean','version'=>[$id?'required':'nullable','string']]);
        $scopes=$data['scope_mode']==='global' ? [] : $this->targets($data['targets'] ?? []);
        $conditions->save($shop,(int)$request->user()->id,[
            'name'=>$data['name'],'bullets'=>$data['bullets'] ?? '', 'scope_mode'=>$data['scope_mode'],
            'active'=>(bool)$data['active'],'scopes'=>$scopes,
        ],$id,$data['version']??null);
        return redirect()->route('ra.sell.conditions.index',['status'=>$data['active']?'active':'archived'])->with('message','Condition saved.');
    }

    public function store(Request $request,RaTradeConditions $conditions) { return $this->save($request,$conditions,null); }
    public function update(Request $request,int $id,RaTradeConditions $conditions) { return $this->save($request,$conditions,$id); }

    public function archive(Request $request,int $id,RaTradeConditions $conditions)
    {
        $shop=$this->member($request,['owner']);
        $data=$request->validate(['version'=>'required|string']);
        $conditions->archive($shop,(int)$request->user()->id,$id,$data['version']);
        return redirect()->route('ra.sell.conditions.index')->with('message','Condition archived.');
    }

    public function resolve(Request $request,string $key,RaTradeConditions $conditions)
    {
        $shop=$this->member($request,['owner']);
        $data=$request->validate(['version'=>'required|string','offer'=>['required','regex:/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/D'],
            'active'=>'required|boolean','publish_website'=>'required|boolean','reviewed'=>'accepted']);
        [$whole,$fraction]=array_pad(explode('.',(string)$data['offer']),2,'');
        $offer=(int)$whole*100+(int)str_pad($fraction,2,'0');
        $conditions->resolveConflict($shop,(int)$request->user()->id,$key,$data['version'],$offer,(bool)$data['active'],(bool)$data['publish_website']);
        return redirect()->route('ra.sell.conditions.index')->with('message','Replacement offer saved. The original prices are preserved in the price history.');
    }

    private function catalogue(int $shop,string $kind): array
    {
        $types=DB::table('ra_device_types as t')->where('t.ra_shop_id',$shop);
        if ($kind==='type') return [$types,'t.id',['t.name']];
        $types->join('ra_device_brands as b',function($j){$j->on('b.device_type_id','=','t.id')->on('b.ra_shop_id','=','t.ra_shop_id');});
        if ($kind==='brand') return [$types,'b.id',['t.name','b.name']];
        $types->join('ra_catalog_devices as m',function($j){$j->on('m.device_brand_id','=','b.id')->on('m.device_type_id','=','t.id')->on('m.ra_shop_id','=','t.ra_shop_id');});
        return [$types,'m.id',['t.name','b.name','m.model']];
    }

    private function optionsFor(int $shop,string $kind,array $ids,string $search='',bool $searching=false): array
    {
        [$q,$id,$names]=$this->catalogue($shop,$kind);
        $q->select($id.' as id');
        foreach($names as $i=>$column) $q->addSelect($column.' as part'.$i)->orderBy($column);
        $q->orderBy($id);
        if ($searching) {
            if ($kind==='model') $q->where('m.active',true);
            $terms=preg_split('/\s+/u',trim($search),-1,PREG_SPLIT_NO_EMPTY);
            foreach ($terms as $term) {
                $pattern='%'.strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
                $q->where(function($filter)use($names,$pattern){
                    foreach ($names as $column) $filter->orWhereRaw($column." LIKE ? ESCAPE '!'",[$pattern]);
                });
            }
            $q->limit(26);
        } else {
            if (!$ids) return [];
            $q->whereIntegerInRaw($id,$ids);
        }
        $rows=[];
        foreach($q->get() as $record) {
            $parts=[];
            foreach(array_keys($names) as $i) $parts[]=$record->{'part'.$i};
            $rows[]=['key'=>$kind.':'.$record->id,'label'=>implode(' → ',$parts)];
        }
        return $rows;
    }

    private function labels(int $shop,array $scopes): array
    {
        $labels=[];
        foreach(['type','brand','model'] as $kind) {
            $ids=collect($scopes)->where('kind',$kind)->pluck('id')->unique()->values()->all();
            foreach($this->optionsFor($shop,$kind,$ids) as $row) $labels[$row['key']]=$row['label'];
        }
        return $labels;
    }

    public function options(Request $request)
    {
        $shop=$this->member($request,['owner']);
        $data=$request->validate(['kind'=>['required',Rule::in(['type','brand','model'])],'q'=>'nullable|string|max:100']);
        $options=$this->optionsFor($shop,$data['kind'],[],$data['q']??'',true);
        return response()->json(['items'=>array_slice($options,0,25),'more'=>count($options)>25])->header('Cache-Control','private, no-store');
    }
}
