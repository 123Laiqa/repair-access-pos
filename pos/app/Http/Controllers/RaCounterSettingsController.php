<?php
namespace App\Http\Controllers;

use App\Models\{RaBranch,RaShop};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RaCounterSettingsController extends Controller
{
    public static function defaults(): array
    {
        return ['default_branch_id'=>null,'show_imei'=>true,'show_notes'=>true,'show_technician'=>true];
    }

    public static function preferences(int $shop): array
    {
        $row=DB::table('ra_counter_preferences')->where('ra_shop_id',$shop)->first();
        if(!$row) return self::defaults();
        return ['default_branch_id'=>$row->default_branch_id,'show_imei'=>(bool)$row->show_imei,
            'show_notes'=>(bool)$row->show_notes,'show_technician'=>(bool)$row->show_technician];
    }

    private function owner(Request $request): int
    {
        $user=$request->user();
        abort_unless($user && $user->ra_role==='owner' && $user->ra_shop_id && $user->ra_status==='active' && !$user->trashed(),403);
        abort_unless(RaShop::whereKey($user->ra_shop_id)->where('status','approved')->exists(),403);
        return (int)$user->ra_shop_id;
    }

    public function edit(Request $request)
    {
        $shop=$this->owner($request);
        return view('ra.operations.counter_settings',[
            'preferences'=>self::preferences($shop),
            'branches'=>RaBranch::where('ra_shop_id',$shop)->where('is_active',true)->orderBy('name')->get(),
        ]);
    }

    public function save(Request $request)
    {
        $shop=$this->owner($request);
        $data=$request->validate([
            'default_branch_id'=>'nullable|integer',
            'show_imei'=>'nullable|in:1',
            'show_notes'=>'nullable|in:1',
            'show_technician'=>'nullable|in:1',
        ]);
        $branch=(int)($data['default_branch_id']??0);
        if($branch) abort_unless(RaBranch::where('ra_shop_id',$shop)->where('is_active',true)->whereKey($branch)->exists(),403);
        DB::transaction(function() use($request,$shop,$data,$branch){
            DB::table('ra_counter_preferences')->updateOrInsert(['ra_shop_id'=>$shop],[
                'default_branch_id'=>$branch?:null,'show_imei'=>isset($data['show_imei']),
                'show_notes'=>isset($data['show_notes']),'show_technician'=>isset($data['show_technician']),
                'updated_at'=>now(),
            ]);
            DB::table('ra_audit_logs')->insert(['actor_id'=>$request->user()->id,'ra_shop_id'=>$shop,
                'action'=>'counter.preferences_updated','details'=>json_encode(['default_branch_id'=>$branch?:null,
                    'show_imei'=>isset($data['show_imei']),'show_notes'=>isset($data['show_notes']),
                    'show_technician'=>isset($data['show_technician'])]),'created_at'=>now(),'updated_at'=>now()]);
        });
        return redirect()->route('ra.counter.settings')->with('message','Counter preferences saved.');
    }
}
