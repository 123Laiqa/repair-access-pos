<?php
namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Models\RaShop;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RaHardwareController extends Controller
{
    private const CHECKS = [
        'scanner_lookup' => 'Scanner: exact product lookup',
        'receipt_a4' => 'Receipt printer: A4 sample',
        'receipt_80mm' => 'Receipt printer: 80mm sample',
        'label_scan' => 'Product label: print and scan',
        'drawer_manual' => 'Cash drawer: manual opening only',
    ];

    private function access(Request $request, bool $manage = false): int
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, $manage ? ['owner', 'manager'] : ['owner', 'manager', 'cashier'], true), 403);
        abort_unless(RaShop::whereKey($user->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $user->ra_shop_id;
    }

    private function branch(Request $request, int $shop, int $id, bool $lock = false): RaBranch
    {
        $branch = RaBranch::where('ra_shop_id', $shop)->whereKey($id)->where('is_active', true)
            ->when($lock, fn ($query) => $query->sharedLock())->first();
        abort_unless($branch, 403, 'Branch not permitted.');
        if ($request->user()->ra_role !== 'owner') {
            abort_unless(DB::table('ra_branch_user')->where('ra_shop_id', $shop)->where('ra_branch_id', $id)
                ->where('user_id', $request->user()->id)->when($lock, fn ($query) => $query->sharedLock())->first(), 403,
                'Branch not permitted.');
        }
        return $branch;
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $shop = $this->access($request);
        $bq = RaBranch::where('ra_shop_id', $shop)->where('is_active', true);
        if ($user->ra_role !== 'owner') {
            $bq->whereHas('employees', function ($q) use ($user, $shop) {
                $q->where('users.id', $user->id)->where('ra_branch_user.ra_shop_id', $shop);
            });
        }
        $branches = $bq->orderBy('name')->get(['id','name']);
        $allowed = $branches->pluck('id')->map(function($id){return (int)$id;})->all();
        $input = $request->validate(['branch' => 'nullable|integer|min:1', 'scan' => 'nullable|string|max:128',
            'checks_page' => 'nullable|integer|min:1']);
        $chosen = (int)($input['branch'] ?? 0);
        abort_if($chosen && !in_array($chosen, $allowed, true), 403, 'Branch not permitted.');
        $branchId = $chosen ?: (count($allowed) ? $allowed[0] : 0);
        $products = collect();
        $match = null;
        $scanAmbiguous = false;
        $term = trim((string)($input['scan'] ?? ''));
        if ($branchId) {
            // Product list is strictly constrained by tenant and permitted branch stock rows.
            $products = DB::table('ra_products as p')
                ->join('ra_stocks as s', function ($j) use ($shop, $branchId) {
                    $j->on('s.ra_product_id','=','p.id')->where('s.ra_shop_id','=',$shop)->where('s.ra_branch_id','=',$branchId);
                })
                ->where('p.ra_shop_id', $shop)
                ->select('p.id','p.name','p.sku','s.quantity')
                ->orderBy('p.name')->limit(150)->get();
            if ($term !== '') {
                $matches = DB::table('ra_products as p')
                    ->join('ra_stocks as s', function ($j) use ($shop, $branchId) {
                        $j->on('s.ra_product_id','=','p.id')->where('s.ra_shop_id','=',$shop)->where('s.ra_branch_id','=',$branchId);
                    })
                    ->where('p.ra_shop_id',$shop)
                    ->where(fn($query)=>$query->where('p.sku',$term)->orWhere('p.barcode',$term))
                    ->select('p.id','p.name','p.sku','s.quantity')->limit(2)->get();
                $scanAmbiguous = $matches->count() > 1;
                $match = $scanAmbiguous ? null : $matches->first();
                // An exact scan must also be available to label when the normal
                // picker has reached its bounded initial list.
                if ($match && !$products->contains('id',$match->id)) $products->prepend($match);
            }
        }
        $checkTypes = self::CHECKS;
        $canRecordChecks = in_array($user->ra_role, ['owner', 'manager'], true) && $branchId;
        $checkKey = (string) Str::uuid();
        $checkQuery = DB::table('ra_hardware_checks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branchId);
        $latestIds = (clone $checkQuery)->selectRaw('MAX(id) AS id')->groupBy('check_type');
        $latestChecks = (clone $checkQuery)->whereIn('id', $latestIds)->get()->keyBy('check_type');
        $checks = (clone $checkQuery)->orderByDesc('id')->paginate(10, ['*'], 'checks_page')->withQueryString();
        // Read-only: no inventory, payment or device action and no automatic acceptance.
        return response()->view('ra.operations.hardware', compact('branches', 'branchId', 'products', 'match', 'term',
            'scanAmbiguous', 'checkTypes', 'canRecordChecks', 'checkKey', 'latestChecks', 'checks'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function sampleReceipt(Request $request)
    {
        $shopId = $this->access($request);
        $data = $request->validate(['branch' => 'required|integer|min:1', 'paper' => ['required', 'string', Rule::in(['a4', '80'])]]);
        $branch = $this->branch($request, $shopId, (int) $data['branch']);
        $shop = RaShop::findOrFail($shopId);
        return response()->view('ra.operations.hardware_sample_receipt', ['shop' => $shop, 'branch' => $branch, 'paper' => $data['paper']])
            ->header('Cache-Control', 'private, no-store');
    }

    public function recordCheck(Request $request)
    {
        $shop = $this->access($request, true);
        $data = $request->validate([
            'branch_id' => 'required|integer|min:1', 'check_key' => 'required|uuid',
            'check_type' => ['required', 'string', Rule::in(array_keys(self::CHECKS))],
            'device_model' => 'required|string|min:2|max:160', 'connection' => 'required|string|min:2|max:160',
            'result' => ['required', 'string', Rule::in(['passed', 'failed'])],
            'details' => 'required|string|min:10|max:1000', 'confirm_performed' => 'required|accepted',
        ]);
        foreach (['device_model', 'connection', 'details'] as $field) $data[$field] = trim($data[$field]);
        // TrimStrings normally runs first; retain the same boundary for direct callers.
        validator($data, ['device_model' => 'min:2', 'connection' => 'min:2', 'details' => 'min:10'])->validate();
        $data['check_key'] = strtolower($data['check_key']);
        $payload = ['branch_id' => (int) $data['branch_id'], 'check_type' => $data['check_type'],
            'device_model' => $data['device_model'], 'connection' => $data['connection'], 'result' => $data['result'],
            'details' => $data['details'], 'actor_id' => (int) $request->user()->id];
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        $this->branch($request, $shop, $payload['branch_id']);
        $replay = function () use ($shop, $data, $hash) {
            $prior = DB::table('ra_hardware_checks')->where('ra_shop_id', $shop)->where('check_key', $data['check_key'])->first();
            abort_unless($prior && hash_equals($prior->request_hash, $hash), 409,
                'This hardware check key was already used for different details. Record a new check after reviewing the result.');
            return ['id' => (int) $prior->id, 'idempotent_replay' => true];
        };
        try {
            $saved = DB::transaction(function () use ($request, $shop, $data, $payload, $hash, $replay) {
                $this->branch($request, $shop, $payload['branch_id'], true);
                if (DB::table('ra_hardware_checks')->where('ra_shop_id', $shop)->where('check_key', $data['check_key'])->exists()) return $replay();
                $id = DB::table('ra_hardware_checks')->insertGetId([
                    'ra_shop_id' => $shop, 'ra_branch_id' => $payload['branch_id'], 'created_by' => $request->user()->id,
                    'check_key' => $data['check_key'], 'request_hash' => $hash, 'check_type' => $data['check_type'],
                    'device_model' => $data['device_model'], 'connection' => $data['connection'], 'result' => $data['result'],
                    'details' => $data['details'], 'created_at' => now(),
                ]);
                DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $request->user()->id,
                    'action' => 'hardware.operator_check_recorded', 'details' => json_encode([
                        'hardware_check_id' => $id, 'branch_id' => $payload['branch_id'], 'check_type' => $data['check_type'],
                        'operator_reported_result' => $data['result'], 'software_verified_hardware' => false,
                        'physical_command_sent' => false,
                    ], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
                return ['id' => (int) $id, 'idempotent_replay' => false];
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            $saved = $replay();
        }
        if ($request->expectsJson()) return response()->json($saved + ['operator_attested' => true,
            'software_verified_hardware' => false, 'physical_command_sent' => false], $saved['idempotent_replay'] ? 200 : 201);
        return redirect()->to(route('ra.hardware', ['branch' => $payload['branch_id']]).'#hardware-checks')
            ->with('message', 'Your hardware check was recorded as operator-attested evidence. No device command was sent.');
    }
}
