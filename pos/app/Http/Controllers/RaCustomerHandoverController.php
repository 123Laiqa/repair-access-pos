<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RaCustomerHandover as Handover;
use App\Services\RaSignInMemory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

final class RaCustomerHandoverController extends Controller
{
    public function __construct(private Handover $handover) {}
    private function operator(Request $r): User
    {
        $u=$r->user();
        abort_unless(Handover::enabled(),404);
        abort_unless($u && !(class_exists(\App\Services\RaReviewerLogin::class) && \App\Services\RaReviewerLogin::is($u)) && $u->ra_role==='super_admin' && $u->ra_status==='active' && !$u->trashed() && !$u->ra_support_grant_id && $u->hasMfa()
            && $r->session()->get('ra_mfa_passed')===$u->id && $r->session()->get(RaSignInMemory::SESSION_TRUSTED)!==$u->id,403);
        return $u;
    }
    private function confirmOperator(User $u,string $password,string $code): void
    {
        \Illuminate\Support\Facades\DB::transaction(function() use($u,$password,$code) {
            $fresh=User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            abort_unless($fresh->ra_role==='super_admin' && $fresh->ra_status==='active' && !$fresh->ra_support_grant_id
                && $fresh->hasMfa() && Hash::check($password,$fresh->password),403);
            $step=\App\Services\RaTotp::verify((string)$fresh->mfa_secret,$code);
            abort_unless($step!==null && $step>(int)$fresh->mfa_last_step,403,'Enter a fresh authenticator code.');
            $fresh->forceFill(['mfa_last_step'=>$step])->save();
        },3);
    }
    public function index(Request $r)
    {
        $this->operator($r);
        $ids=collect(config('ra_customer_handover.owners',[]))->map(fn($v)=>(int)(explode(':',$v)[1] ?? '0'))->filter()->all();
        $rows=User::whereIn('id',$ids)->with('raShop')->get()->map(fn($u)=>['user'=>$u,'row'=>Handover::row($u),'eligible'=>Handover::eligible($u)]);
        return response()->view('ra.customer_handover.index',compact('rows'))->header('Cache-Control','private, no-store');
    }
    public function arm(Request $r, int $shop, int $owner)
    {
        $u=$this->operator($r);
        $data=$r->validate(['email'=>'required|email','password'=>'required|string','code'=>'required|string|max:10','confirmed'=>'accepted']);
        $this->confirmOperator($u,$data['password'],$data['code']);
        $temporary=$this->handover->arm($u,$owner,$shop,$data['email']);
        return response()->view('ra.customer_handover.temporary',['temporary'=>$temporary,'email'=>$data['email']])->header('Cache-Control','private, no-store');
    }
    public function cancel(Request $r, int $shop, int $owner)
    {
        $u=$this->operator($r);
        $data=$r->validate(['password'=>'required|string','code'=>'required|string|max:10','confirmed'=>'accepted']);
        $this->confirmOperator($u,$data['password'],$data['code']);
        $this->handover->cancel($u,$owner,$shop);
        return redirect()->route('ra.customer_handover.index')->with('message','Unclaimed temporary credential revoked. Contact authorised support for manual reissue.');
    }
    public function passwordForm(Request $r)
    {
        $u=$r->user(); $row=Handover::row($u);
        abort_unless($row && $row->state==='armed' && Handover::validOwner($u,$row) && Handover::interactive($r,$u,$row),403);
        return response()->view('ra.customer_handover.password')->header('Cache-Control','private, no-store');
    }
    public function savePassword(Request $r)
    {
        $d=$r->validate(['password'=>['required','confirmed',Password::min(12)->letters()->numbers()]]);
        $this->handover->password($r,$r->user(),$d['password']);
        return redirect()->route('ra.mfa.setup');
    }

    public function later(Request $r)
    {
        abort_unless(Handover::row($r->user()),404);
        return app(RaMfaController::class)->later($r);
    }
}
