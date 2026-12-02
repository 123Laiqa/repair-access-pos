<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class RaTradeCommissionSettingsController extends Controller
{
    private function guard(Request $request): object
    {
        $u = $request->user();
        abort_unless($u && $u->ra_status === 'active' && !$u->trashed() && $u->ra_role === 'super_admin', 403);
        abort_unless(Schema::hasTable('ra_trade_fee_rules') && Schema::hasTable('ra_trade_finance_audit'), 503);
        return $u;
    }

    public function index(Request $request)
    {
        $this->guard($request);
        $providers = DB::table('ra_trade_provider_applications')->where('status', 'approved')->orderBy('business_name')->get(['id','business_name']);
        $rules = DB::table('ra_trade_fee_rules as r')
            ->leftJoin('ra_trade_provider_applications as p', 'p.id', '=', 'r.provider_application_id')
            ->select('r.*', 'p.business_name')->orderByDesc('r.id')->limit(150)->get();
        return view('ra.trade.commission_settings', compact('providers','rules'));
    }

    public function store(Request $request)
    {
        $u = $this->guard($request);
        $d = $request->validate([
            'scope' => 'required|in:global,provider',
            'provider_application_id' => 'nullable|integer|min:1',
            'percentage' => ['required','numeric','min:0','max:100','decimal:0,2'],
            'effective_from' => 'required|date_format:Y-m-d\\TH:i',
            'reason' => 'required|string|min:3|max:500',
        ]);
        $providerId = $d['scope'] === 'provider' ? (int)($d['provider_application_id'] ?? 0) : null;
        if ($d['scope'] === 'provider' && (!$providerId || !DB::table('ra_trade_provider_applications')->where('id',$providerId)->where('status','approved')->exists())) {
            throw ValidationException::withMessages(['provider_application_id' => 'Select an approved trade provider.']);
        }
        // Decimal string to basis points: "8.25" => 825. No binary floating point.
        $parts = explode('.', (string)$d['percentage'], 2);
        $bps = ((int)$parts[0] * 100) + (int)str_pad(substr($parts[1] ?? '',0,2),2,'0');
        $start = Carbon::createFromFormat('!Y-m-d\\TH:i', $d['effective_from']);
        if (!$start || $start->lt(now()->startOfMinute())) {
            throw ValidationException::withMessages(['effective_from' => 'Use current or future time; backdating is not allowed.']);
        }
        $when = $start->format('Y-m-d H:i:00');
        $scopeKey = $providerId === null ? 'global' : 'provider-'.$providerId;
        // Serialize changes for each rate scope even when no matching row exists yet.
        $mutex = 'ra_t17_fee_'.$scopeKey;
        $lock = DB::select('SELECT GET_LOCK(?, 8) AS acquired',[$mutex]);
        if ((int)($lock[0]->acquired ?? 0) !== 1) abort(503,'Commission settings are busy; retry.');
        try {
            DB::transaction(function() use($u,$providerId,$bps,$when,$d) {
                $matching = DB::table('ra_trade_fee_rules')
                    ->when($providerId === null, fn($q) => $q->whereNull('provider_application_id'), fn($q) => $q->where('provider_application_id',$providerId))
                    ->where('active',1)->whereNull('effective_until')->lockForUpdate()->get();
                if ($matching->count() > 1) {
                    throw ValidationException::withMessages(['percentage'=>'Multiple open rules exist for this scope; manual review required.']);
                }
                foreach($matching as $previous) {
                    if ($previous->effective_from >= $when) {
                        throw ValidationException::withMessages(['effective_from'=>'Must be after the existing scheduled rate start.']);
                    }
                    DB::table('ra_trade_fee_rules')->where('id',$previous->id)->update(['effective_until'=>$when,'updated_at'=>now()]);
                    DB::table('ra_trade_finance_audit')->insert(['entity_type'=>'fee_rule','entity_id'=>$previous->id,'action'=>'scheduled_end','actor_id'=>$u->id,'metadata'=>json_encode(['effective_until'=>$when]),'created_at'=>now()]);
                }
                // Prevent overlap with already-ended scheduled rules.
                $overlap = DB::table('ra_trade_fee_rules')
                    ->when($providerId === null, fn($q) => $q->whereNull('provider_application_id'), fn($q) => $q->where('provider_application_id',$providerId))
                    ->where('active',1)->where('effective_from','>=',$when)->exists();
                if ($overlap) {
                    throw ValidationException::withMessages(['effective_from'=>'An active or scheduled rule already starts at or after this time.']);
                }
                $id = DB::table('ra_trade_fee_rules')->insertGetId(['provider_application_id'=>$providerId,'rate_basis_points'=>$bps,'active'=>1,'effective_from'=>$when,'effective_until'=>null,'created_by'=>$u->id,'reason'=>$d['reason'],'created_at'=>now(),'updated_at'=>now()]);
                DB::table('ra_trade_finance_audit')->insert(['entity_type'=>'fee_rule','entity_id'=>$id,'action'=>'rate_created','actor_id'=>$u->id,'metadata'=>json_encode(['provider_application_id'=>$providerId,'rate_basis_points'=>$bps,'effective_from'=>$when,'reason'=>$d['reason']]),'created_at'=>now()]);
            },3);
        } finally {
            DB::select('SELECT RELEASE_LOCK(?) AS released',[$mutex]);
        }
        return redirect()->route('ra.trade.finance.rates')->with('message','Commission rule saved. No invoice or job charge was created.');
    }
}
