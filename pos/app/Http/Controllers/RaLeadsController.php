<?php

namespace App\Http\Controllers;

use App\Services\RaEstimates as S;
use App\Services\RaGiftCards;
use App\Services\RaStaffHours as H;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** People who asked about something and have not booked yet. */
class RaLeadsController extends Controller
{
    public function __construct(private RaGiftCards $access) {}

    private function find(int $shop, array $branches, int $id): object
    {
        $l = DB::table('ra_leads')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->where('id', $id)->first();
        abort_unless($l, 404);
        return $l;
    }

    private static function staff(int $shop): array
    {
        return DB::table('users')->where('ra_shop_id', $shop)->where('ra_status', 'active')->whereNull('deleted_at')->whereIn('ra_role', ['owner', 'manager', 'cashier'])->orderBy('name')->pluck('name', 'id')->all();
    }

    public function index(Request $r)
    {
        [$shop, $branches] = RaEstimatesController::actor($r, $this->access);
        $f = $r->validate(['q' => 'nullable|string|max:100', 'status' => ['nullable', Rule::in([...array_keys(S::LEADS), 'open', 'due'])], 'source' => ['nullable', Rule::in(array_keys(S::sources()))], 'branch' => 'nullable|integer']);
        $base = DB::table('ra_leads')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->when($f['branch'] ?? null, fn ($q, $b) => $q->where('ra_branch_id', $b))
            ->when(trim($f['q'] ?? ''), function ($q, $s) {
                $like = '%'.strtr($s, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $q->where(function ($w) use ($like) { foreach (['name', 'phone', 'email', 'device_model', 'problem'] as $c) $w->orWhereRaw("$c LIKE ? ESCAPE '!'", [$like]); });
            });
        $open = ['new', 'contacted', 'quoted'];
        $tonight = H::range($t = S::today(), $t)[1];
        $counts = (clone $base)->groupBy('status')->selectRaw('status, COUNT(*) as n, SUM(value_pence) as v')->get()->keyBy('status')->all();
        $sources = (clone $base)->groupBy('source')->selectRaw("source, COUNT(*) as n, SUM(value_pence) as v, SUM(CASE WHEN status = 'won' THEN 1 ELSE 0 END) as won")->orderByDesc('n')->get();
        $due = (clone $base)->whereIn('status', $open)->where('follow_up_at', '<', $tonight)->count();
        $s = $f['status'] ?? 'open';
        $rows = $base->when($f['source'] ?? null, fn ($q, $x) => $q->where('source', $x))->when($s === 'open', fn ($q) => $q->whereIn('status', $open))->when($s === 'due', fn ($q) => $q->whereIn('status', $open)->where('follow_up_at', '<', $tonight))->when(isset(S::LEADS[$s]), fn ($q) => $q->where('status', $s))
            ->orderByRaw('CASE WHEN follow_up_at IS NULL THEN 1 ELSE 0 END')->orderBy('follow_up_at')->orderByDesc('id')->paginate(25)->withQueryString();
        return view('ra.estimates.leads', compact('rows', 'counts', 'sources', 'due', 'branches', 'f', 's') + ['staff' => self::staff($shop)]);
    }

    public function form(Request $r, ?int $id = null)
    {
        [$shop, $branches] = RaEstimatesController::actor($r, $this->access);
        $l = $id ? $this->find($shop, $branches, $id) : null;
        return view('ra.estimates.lead', ['l' => $l, 'branches' => $branches, 'staff' => self::staff($shop), 'estimates' => $l ? DB::table('ra_estimates')->where('ra_shop_id', $shop)->where('ra_lead_id', $id)->orderByDesc('id')->get() : collect(),
            'notes' => $l ? DB::table('ra_lead_notes as n')->leftJoin('users as u', 'u.id', '=', 'n.user_id')->where('n.ra_lead_id', $id)->orderByDesc('n.id')->limit(100)->get(['n.*', 'u.name as by_name']) : collect()]);
    }

    public function save(Request $r, ?int $id = null)
    {
        [$shop, $branches] = RaEstimatesController::actor($r, $this->access);
        $was = $id ? $this->find($shop, $branches, $id) : null;
        $d = $r->validate(RaEstimatesController::PERSON + ['problem' => 'nullable|string|max:1000', 'source' => ['required', Rule::in(array_keys(S::sources()))], 'value' => ['nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/'], 'follow_up' => 'nullable|date_format:Y-m-d\TH:i',
            'status' => ['required', Rule::in(array_keys(S::LEADS))], 'lost_reason' => 'nullable|string|max:300', 'assigned_to' => ['nullable', Rule::in(array_keys(self::staff($shop)))]], ['value.regex' => 'Enter the value as an amount, such as 80.00.']);
        if (empty($d['phone']) && empty($d['email']) && empty($d['customer_id'])) throw ValidationException::withMessages(['phone' => 'Add a phone number or an email, so you can get back to them.']);
        $closed = in_array($d['status'], ['won', 'lost'], true);
        $row = RaEstimatesController::person($d, $shop, $branches) + ['problem' => $d['problem'] ?? null, 'source' => $d['source'], 'value_pence' => S::pence($d['value'] ?? '0'), 'follow_up_at' => !empty($d['follow_up']) ? CarbonImmutable::parse($d['follow_up'], H::TZ)->utc() : null,
            'status' => $d['status'], 'lost_reason' => $d['status'] === 'lost' ? ($d['lost_reason'] ?? null) : null, 'closed_at' => $closed ? ($was->closed_at ?? now()) : null, 'assigned_to' => $d['assigned_to'] ?? null, 'updated_at' => now()];
        if ($id) DB::table('ra_leads')->where('id', $id)->update($row);
        else $id = DB::table('ra_leads')->insertGetId($row + ['ra_shop_id' => $shop, 'created_by' => $r->user()->id, 'created_at' => now()]);
        if (!$was || $was->status !== $d['status']) S::log($shop, (int) $r->user()->id, 'lead.status', ['lead_id' => $id, 'from' => $was?->status, 'to' => $d['status']]);
        return redirect()->route('ra.leads.show', $id)->with('message', 'Lead saved.');
    }

    public function note(Request $r, int $id)
    {
        [$shop, $branches] = RaEstimatesController::actor($r, $this->access);
        $this->find($shop, $branches, $id);
        DB::table('ra_lead_notes')->insert(['ra_lead_id' => $id, 'user_id' => $r->user()->id, 'note' => trim($r->validate(['note' => 'required|string|max:1000'])['note']), 'created_at' => now()]);
        DB::table('ra_leads')->where('id', $id)->where('status', 'new')->update(['status' => 'contacted', 'updated_at' => now()]);
        return back()->with('message', 'Note added.');
    }
}
