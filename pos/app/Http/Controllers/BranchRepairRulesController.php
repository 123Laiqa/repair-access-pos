<?php

namespace App\Http\Controllers;

use App\Services\BranchRepairRules as Rules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class BranchRepairRulesController extends Controller
{
    private function shop(Request $request): int
    {
        $user=$request->user();
        abort_unless($user && !$user->trashed() && $user->ra_role==='owner' && $user->ra_status==='active',403);
        abort_unless(DB::table('ra_shops')->where('id',$user->ra_shop_id)->where('status','approved')->exists(),403);
        return (int)$user->ra_shop_id;
    }

    private function branches(int $shop)
    {
        return DB::table('ra_branches')->where('ra_shop_id',$shop)->where('is_active',true)->whereNull('deleted_at')->orderBy('name');
    }

    public function index(Request $request)
    {
        $shop=$this->shop($request);
        $request->validate(['scope'=>['sometimes',Rule::in(array_keys(Rules::SCOPES))],'q'=>'nullable|string|max:100']);
        $scope=$request->input('scope','type');
        $options=Rules::options($shop,$scope,(string)$request->input('q',''));
        if ($request->expectsJson()) return response()->json(['options'=>$options->map(fn($label,$id)=>compact('id','label'))->values()]);
        $branches=$this->branches($shop)->pluck('name','id');
        $rules=DB::table('ra_branch_repair_rules as r')->join('ra_branches as b','b.id','=','r.ra_branch_id')
            ->where('r.ra_shop_id',$shop)->where('b.ra_shop_id',$shop)->orderBy('b.name')->orderBy('r.scope')->orderBy('r.id')
            ->paginate(40,['r.*','b.name as branch_name']);
        $labels=[];
        foreach ($rules->getCollection()->groupBy('scope') as $kind=>$rows) {
            $labels[$kind]=Rules::options($shop,$kind,'',$rows->pluck('target_id')->all());
        }
        return view('ra.branch_repair_rules',compact('scope','options','branches','rules','labels'));
    }

    public function store(Request $request)
    {
        $shop=$this->shop($request);
        $data=$request->validate(['scope'=>['required',Rule::in(array_keys(Rules::SCOPES))],
            'action'=>['required',Rule::in(['disable','enable','price','default_price','inherit'])],
            'branches'=>'required|array|min:1|max:100','branches.*'=>'required|integer|distinct|min:1',
            'targets'=>'required|array|min:1|max:250','targets.*'=>'required|integer|distinct|min:1',
            'price'=>['nullable','required_if:action,price','regex:/^\d{1,6}(\.\d{1,2})?$/D']]);
        $action=$data['action']; $scope=$data['scope'];
        if (in_array($action,['price','default_price'],true) && $scope!=='service') {
            throw ValidationException::withMessages(['price'=>'Choose specific repair services to change their prices.']);
        }
        if (count($data['targets'])*count($data['branches'])>1500)
            throw ValidationException::withMessages(['targets'=>'Apply up to 1,500 branch and item combinations at a time.']);
        DB::transaction(function () use ($request,$shop,$data,$scope,$action) {
            DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
            if ($this->branches($shop)->whereIn('id',$data['branches'])->count()!==count($data['branches']) ||
                Rules::options($shop,$scope,'',$data['targets'])->count()!==count($data['targets'])) {
                throw ValidationException::withMessages(['targets'=>'Choose current items and active branches belonging to your shop.']);
            }
            $selected=DB::table('ra_branch_repair_rules')->where('ra_shop_id',$shop)->where('scope',$scope)
                ->whereIn('ra_branch_id',$data['branches'])->whereIn('target_id',$data['targets']);
            if ($action==='inherit') $selected->delete();
            elseif ($action==='enable' || $action==='default_price') {
                $selected->update(($action==='enable'?['disabled'=>false]:['price_pence'=>null])+['updated_at'=>now()]);
                (clone $selected)->where('disabled',false)->whereNull('price_pence')->delete();
            } else {
                $changes=$action==='disable'?['disabled'=>true]:['price_pence'=>(int)round((float)$data['price']*100)];
                $rows=[];
                foreach ($data['branches'] as $branch) foreach ($data['targets'] as $target)
                    $rows[]=['ra_shop_id'=>$shop,'ra_branch_id'=>$branch,'scope'=>$scope,'target_id'=>$target,
                        'created_at'=>now(),'updated_at'=>now()]+$changes;
                foreach (array_chunk($rows,100) as $chunk)
                    DB::table('ra_branch_repair_rules')->upsert($chunk,['ra_shop_id','ra_branch_id','scope','target_id'],[...array_keys($changes),'updated_at']);
            }
            DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$request->user()->id,
                'action'=>'website.branch_repairs','details'=>json_encode($data,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
        },3);
        return redirect()->route('ra.website.branch_repairs',['scope'=>$scope])->with('message','Branch repair settings saved.');
    }
}
