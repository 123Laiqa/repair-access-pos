<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RaW81RepairLifecycleController extends Controller
{
    public function show(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed(), 403);
        abort_unless(in_array($user->ra_role, ['owner','manager','cashier','technician'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $user->ra_shop_id)->where('status','approved')->exists(), 403);
        $repair = DB::table('ra_repairs')->where('id', $id)->where('ra_shop_id', $user->ra_shop_id)->first();
        abort_unless($repair, 404);
        abort_unless(DB::table('ra_branches')->where('id', $repair->ra_branch_id)->where('ra_shop_id', $user->ra_shop_id)->where('is_active', 1)->exists(), 403);
        if ($user->ra_role !== 'owner') {
            abort_unless(DB::table('ra_branch_user')->where('ra_shop_id', $user->ra_shop_id)
                ->where('ra_branch_id', $repair->ra_branch_id)->where('user_id', $user->id)->exists(), 403);
        }
        if ($user->ra_role === 'technician') {
            abort_unless((int) $repair->assigned_to === (int) $user->id, 403);
        }
        $shop = (int) $user->ra_shop_id;
        $diagnostics = DB::table('ra_repair_diagnostics')->where('ra_shop_id',$shop)->where('ra_repair_id',$id)->orderByDesc('id')->first();
        $quote = \App\Support\RaQuoteValidity::versions()->where('ra_shop_id',$shop)->where('ra_repair_id',$id)->orderByDesc('version')->first();
        $parts = DB::table('ra_repair_parts')->where('ra_shop_id',$shop)->where('ra_repair_id',$id)
            ->selectRaw('COUNT(*) as issue_count, COALESCE(SUM(quantity),0) as units')->first();
        $events = DB::table('ra_repair_events')->where('ra_repair_id',$id)->orderByDesc('id')->limit(12)->get();
        $customer = DB::table('ra_customers')->where('id', $repair->ra_customer_id)->where('ra_shop_id',$shop)->first();
        $branch = DB::table('ra_branches')->where('id',$repair->ra_branch_id)->where('ra_shop_id',$shop)->first();
        $technician = $repair->assigned_to ? DB::table('users')->where('id',$repair->assigned_to)->where('ra_shop_id',$shop)->value('name') : null;
        $closed = in_array($repair->status,['completed','collected','cancelled'],true);
        $checkpoints = [
            ['label'=>'Customer booking', 'done'=>true, 'detail'=>'Ticket recorded'],
            ['label'=>'Technician assignment', 'done'=>(bool)$repair->assigned_to, 'detail'=>$technician ?: 'Unassigned'],
            ['label'=>'Quote and customer decision', 'done'=>(bool)$quote && $quote->decision_status==='approved', 'detail'=>$quote ? ('v'.$quote->version.' · '.str_replace('_',' ',$quote->decision_status)) : 'No quote revision'],
            ['label'=>'Diagnostics', 'done'=>(bool)$diagnostics, 'detail'=>$diagnostics ? ('Latest: '.$diagnostics->condition) : 'No diagnostic checklist'],
            ['label'=>'Parts issued', 'done'=>(int)$parts->issue_count>0, 'detail'=>$parts->issue_count.' issue(s), '.$parts->units.' unit(s); none may be needed'],
            ['label'=>'Quality check / customer handover', 'done'=>false, 'detail'=>'Dedicated QC sign-off not yet verified; do not infer completion from ticket status'],
        ];
        return view('ra.operations.w81_repair_lifecycle',compact('repair','customer','branch','technician','checkpoints','events','diagnostics','quote','parts','closed'));
    }
}
