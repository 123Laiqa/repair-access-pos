<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use App\Support\RaW118ModuleAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

final class RaW118StaffModuleAccessController extends Controller
{
    private function owner(Request $r): array
    {
        $u = $r->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && $u->ra_role === 'owner' && $u->ra_shop_id, 403);
        abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
        return [$u, (int)$u->ra_shop_id];
    }
    public function index(Request $r)
    {
        [$owner,$shop] = $this->owner($r);
        $ready = Schema::hasTable('ra_staff_module_access');
        $staff = DB::table('users')->where('ra_shop_id',$shop)
            ->whereIn('ra_role',['manager','cashier'])->whereNull('deleted_at')
            ->orderBy('name')->get(['id','name','email','ra_role','ra_status']);
        $grantRows = $ready ? DB::table('ra_staff_module_access')->where('ra_shop_id',$shop)->get() : collect();
        $grants=[];
        foreach ($staff as $person) {
            foreach (RaW118ModuleAccess::MODULES as $module) {
                $explicit = $grantRows->first(fn($row) => (int)$row->user_id === (int)$person->id && $row->module_key === $module);
                $grants[$person->id][$module] = $explicit ? (bool)$explicit->enabled : ($person->ra_role === 'manager');
            }
        }
        return view('ra.permissions.customer_service',compact('staff','grants','ready'));
    }
    public function update(Request $r, int $userId)
    {
        [$owner,$shop] = $this->owner($r);
        abort_unless(Schema::hasTable('ra_staff_module_access'),503);
        $data = $r->validate(['modules'=>'sometimes|array','modules.*'=>[Rule::in(RaW118ModuleAccess::MODULES)]]);
        $selected = array_values(array_unique($data['modules'] ?? []));
        DB::transaction(function () use ($owner,$shop,$userId,$selected) {
            $person = DB::table('users')->where('id',$userId)->where('ra_shop_id',$shop)
                ->whereIn('ra_role',['manager','cashier'])->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($person,404);
            foreach (RaW118ModuleAccess::MODULES as $module) {
                $existing = DB::table('ra_staff_module_access')
                    ->where('user_id',$userId)->where('module_key',$module)->first(['id']);
                $values = ['ra_shop_id'=>$shop,'enabled'=>in_array($module,$selected,true) ? 1 : 0,
                    'updated_by'=>$owner->id,'updated_at'=>now()];
                if ($existing) DB::table('ra_staff_module_access')->where('id',$existing->id)->update($values);
                else DB::table('ra_staff_module_access')->insert(array_merge(
                    ['user_id'=>$userId,'module_key'=>$module,'created_at'=>now()],$values
                ));
            }
            DB::table('ra_audit_logs')->insert([
                'actor_id'=>$owner->id,'ra_shop_id'=>$shop,'action'=>'staff.customer_service_access_updated',
                'details'=>json_encode(['user_id'=>$userId,'modules'=>$selected]),
                'created_at'=>now(),'updated_at'=>now()
            ]);
        },3);
        return redirect()->route('ra.w118.access.index')->with('message','Customer Service permissions saved.');
    }
}
