<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
class RaRepairStorageController extends Controller {
    private function scope(Request $req):array {
        $u=$req->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true),403);
        $shop=(int)$u->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
        $q=DB::table('ra_branches')->where('ra_shop_id',$shop)->where('is_active',1);
        if($u->ra_role==='manager')$q->whereIn('id',DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('user_id',$u->id)->select('ra_branch_id'));
        $branches=$q->orderBy('id')->get(['id','name']);
        return [$u,$shop,$branches];
    }
    private function ready():bool {return Schema::hasTable('ra_repair_storage_locations') && Schema::hasTable('ra_repair_storage_positions') && Schema::hasTable('ra_repair_storage_movements');}
    private function checkBranch($branches,int $branch):void {abort_unless($branches->contains(fn($b)=>(int)$b->id===$branch),403,'Branch not permitted');}
    private function scopedRepair(int $shop,$branches,int $id):object {
        $repair=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$branches->pluck('id')->all())->first();
        abort_unless($repair,404);return $repair;
    }
    public function index(Request $req){[$u,$shop,$branches]=$this->scope($req);$ready=$this->ready();$ids=$branches->pluck('id')->all();
        $locations=$ready?DB::table('ra_repair_storage_locations as l')->leftJoin('ra_repair_storage_positions as p',function($join){$join->on('p.ra_repair_storage_location_id','=','l.id')->on('p.ra_shop_id','=','l.ra_shop_id')->on('p.ra_branch_id','=','l.ra_branch_id');})
            ->where('l.ra_shop_id',$shop)->whereIn('l.ra_branch_id',$ids)->select('l.id','l.ra_branch_id','l.location_code','l.description','l.is_active',DB::raw('COUNT(p.id) as occupancy'))->groupBy('l.id','l.ra_branch_id','l.location_code','l.description','l.is_active')->orderBy('l.ra_branch_id')->orderBy('l.location_code')->get():collect();
        return view('ra.operations.w106_storage_locations',compact('ready','branches','locations'));
    }
    public function createLocation(Request $req){[$u,$shop,$branches]=$this->scope($req);abort_unless($this->ready(),409,'W106 migration pending');
        $d=$req->validate(['ra_branch_id'=>'required|integer|min:1','location_code'=>'required|string|min:2|max:60|regex:/^[A-Za-z0-9][A-Za-z0-9 _.-]*$/','description'=>'required|string|min:3|max:240','confirmed'=>'accepted']);$branch=(int)$d['ra_branch_id'];$this->checkBranch($branches,$branch);
        $code=strtoupper(trim($d['location_code']));
        DB::transaction(function()use($shop,$branch,$u,$code,$d){DB::table('ra_branches')->where('id',$branch)->where('ra_shop_id',$shop)->lockForUpdate()->first();
            if(DB::table('ra_repair_storage_locations')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('location_code',$code)->exists())throw ValidationException::withMessages(['location_code'=>'This storage code already exists in the branch.']);
            DB::table('ra_repair_storage_locations')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$branch,'created_by'=>$u->id,'location_code'=>$code,'description'=>trim($d['description']),'is_active'=>1,'created_at'=>now(),'updated_at'=>now()]);
        });return back()->with('message','Storage location registered.');
    }
    public function setLocationStatus(Request $req,int $location){[$u,$shop,$branches]=$this->scope($req);abort_unless($this->ready(),409);$d=$req->validate(['status'=>'required|in:active,inactive','reason'=>'required|string|min:8|max:300']);
        DB::transaction(function()use($shop,$branches,$location,$d){$l=DB::table('ra_repair_storage_locations')->where('id',$location)->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$branches->pluck('id')->all())->lockForUpdate()->first();abort_unless($l,404);
            $active=$d['status']==='active';if(!$active && DB::table('ra_repair_storage_positions')->where('ra_shop_id',$shop)->where('ra_repair_storage_location_id',$l->id)->exists())throw ValidationException::withMessages(['status'=>'Move all repairs out of this bin before deactivation.']);
            DB::table('ra_repair_storage_locations')->where('id',$l->id)->update(['is_active'=>$active?1:0,'updated_at'=>now()]);
        });return back()->with('message','Location availability updated.');
    }
    public function repair(Request $req,int $id){[$u,$shop,$branches]=$this->scope($req);$repair=$this->scopedRepair($shop,$branches,$id);$ready=$this->ready();
        $locations=$ready?DB::table('ra_repair_storage_locations')->where('ra_shop_id',$shop)->where('ra_branch_id',$repair->ra_branch_id)->where('is_active',1)->orderBy('location_code')->get(['id','location_code','description']):collect();
        $current=$ready?DB::table('ra_repair_storage_positions as p')->join('ra_repair_storage_locations as l','l.id','=','p.ra_repair_storage_location_id')->where('p.ra_shop_id',$shop)->where('p.ra_branch_id',$repair->ra_branch_id)->where('p.ra_repair_id',$id)->select('p.*','l.location_code')->first():null;
        $movements=$ready?DB::table('ra_repair_storage_movements as m')->leftJoin('ra_repair_storage_locations as a','a.id','=','m.from_location_id')->join('ra_repair_storage_locations as b','b.id','=','m.to_location_id')->leftJoin('users as u','u.id','=','m.performed_by')->where('m.ra_shop_id',$shop)->where('m.ra_branch_id',$repair->ra_branch_id)->where('m.ra_repair_id',$id)->orderByDesc('m.id')->limit(100)->get(['m.*','a.location_code as from_code','b.location_code as to_code','u.name as performed_name']):collect();
        return view('ra.operations.w106_repair_storage',compact('repair','ready','locations','current','movements'));
    }
    public function place(Request $req,int $id){[$u,$shop,$branches]=$this->scope($req);$repair=$this->scopedRepair($shop,$branches,$id);abort_unless($this->ready(),409,'W106 migration pending');
        $d=$req->validate(['location_id'=>'required|integer|min:1','reference'=>'required|string|min:3|max:160','reason'=>'required|string|min:12|max:2000','confirmed'=>'accepted']);$destination=(int)$d['location_id'];
        DB::transaction(function()use($id,$u,$shop,$repair,$destination,$d){
            DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->where('ra_branch_id',$repair->ra_branch_id)->lockForUpdate()->first();
            $bin=DB::table('ra_repair_storage_locations')->where('id',$destination)->where('ra_shop_id',$shop)->where('ra_branch_id',$repair->ra_branch_id)->where('is_active',1)->lockForUpdate()->first();abort_unless($bin,422,'Invalid/inactive bin for this repair branch');
            // W106.3: A real job-sheet reference is single-use for each repair.
            // The repair row is locked above, serialising simultaneous requests for this ticket.
            $movementReference=trim($d['reference']);
            abort_unless($movementReference!=='',422,'Movement reference is required');
            abort_if(DB::table('ra_repair_storage_movements')
                ->where('ra_shop_id',$shop)
                ->where('ra_branch_id',$repair->ra_branch_id)
                ->where('ra_repair_id',$id)
                ->where('reference',$movementReference)
                ->exists(),409,'This repair movement reference was already recorded.');
            $p=DB::table('ra_repair_storage_positions')->where('ra_shop_id',$shop)->where('ra_branch_id',$repair->ra_branch_id)->where('ra_repair_id',$id)->lockForUpdate()->first();
            if($p && (int)$p->ra_repair_storage_location_id===$destination)throw ValidationException::withMessages(['location_id'=>'This device is already in that location.']);
            $from=$p?(int)$p->ra_repair_storage_location_id:null;
            if($p)DB::table('ra_repair_storage_positions')->where('id',$p->id)->update(['ra_repair_storage_location_id'=>$destination,'updated_by'=>$u->id,'updated_at'=>now()]);
            else DB::table('ra_repair_storage_positions')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$repair->ra_branch_id,'ra_repair_id'=>$id,'ra_repair_storage_location_id'=>$destination,'updated_by'=>$u->id,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('ra_repair_storage_movements')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$repair->ra_branch_id,'ra_repair_id'=>$id,'from_location_id'=>$from,'to_location_id'=>$destination,'performed_by'=>$u->id,'reference'=>$movementReference,'reason'=>trim($d['reason']),'created_at'=>now()]);
        },3);return redirect()->route('ra.w106.storage.repair',$id)->with('message','Current device storage location and immutable movement event recorded.');
    }
}
