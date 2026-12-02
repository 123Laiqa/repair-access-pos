<?php
namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** C10: read-only operational watchlist. No contractual SLA enforcement. */
class RaCorporateAgeingController extends Controller
{
    private const OPEN_STATUSES = ['awaiting_approval', 'approved', 'received', 'diagnosing', 'in_progress', 'ready_to_return'];

    private function shop(Request $request): int
    {
        $user = $request->user();
        abort_unless($user && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager'], true) && $user->ra_shop_id, 403);
        abort_unless(DB::table('ra_shops')->where('id', $user->ra_shop_id)->where('status', 'approved')->exists(), 403);
        foreach (['ra_corporate_devices', 'ra_corporate_batches', 'ra_corporate_accounts'] as $table) {
            abort_unless(Schema::hasTable($table), 503, 'Corporate pilot not installed');
        }
        return (int) $user->ra_shop_id;
    }

    private function options(Request $request): array
    {
        $validated = $request->validate([
            'days' => 'nullable|integer|in:3,5,7,10,14,21,30',
            'account_id' => 'nullable|integer|min:1',
        ]);
        return [(int) ($validated['days'] ?? 7), isset($validated['account_id']) ? (int) $validated['account_id'] : null];
    }

    private function query(int $shop, int $days, ?int $accountId)
    {
        $cutoff = now()->subDays($days);
        $query = DB::table('ra_corporate_devices as d')
            ->join('ra_corporate_batches as b', 'b.id', '=', 'd.batch_id')
            ->join('ra_corporate_accounts as a', function ($join) {
                $join->on('a.id', '=', 'b.account_id')->on('a.shop_id', '=', 'b.shop_id');
            })
            ->where('b.shop_id', $shop)
            ->whereIn('d.status', self::OPEN_STATUSES)
            ->where('d.created_at', '<=', $cutoff)
            ->select('d.id', 'd.batch_id', 'd.device_label', 'd.status', 'd.created_at',
                'd.updated_at', 'a.name as company_name', 'a.id as account_id',
                'b.reference as batch_reference')
            ->orderBy('d.created_at')->orderBy('d.id');
        if ($accountId !== null) $query->where('a.id', $accountId);
        return $query;
    }

    public function index(Request $request)
    {
        $shop = $this->shop($request);
        [$days, $accountId] = $this->options($request);
        $accounts = DB::table('ra_corporate_accounts')->where('shop_id', $shop)
            ->orderBy('name')->get(['id', 'name']);
        if ($accountId !== null) abort_unless($accounts->contains('id', $accountId), 404);
        $query = $this->query($shop, $days, $accountId);
        $total = (clone $query)->count();
        $devices = $query->paginate(50)->withQueryString();
        return view('ra.corporate.ageing', compact('days', 'accountId', 'accounts', 'devices', 'total'));
    }

    public function export(Request $request)
    {
        $shop = $this->shop($request);
        [$days, $accountId] = $this->options($request);
        if ($accountId !== null) abort_unless(DB::table('ra_corporate_accounts')
            ->where('shop_id', $shop)->where('id', $accountId)->exists(), 404);
        $query = $this->query($shop, $days, $accountId);
        return response()->streamDownload(function () use ($query, $days) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Device ID', 'Batch ID', 'Company', 'Batch reference', 'Device label',
                'Current status', 'Intake UTC', 'Last update UTC', 'Age days', 'Watch threshold days', 'Classification']);
            $safe = static function ($value): string {
                $value = (string) ($value ?? '');
                return preg_match('/^[\s\x00-\x1F]*[=+@\-]/u', $value) ? "'" . $value : $value;
            };
            foreach ($query->cursor() as $device) {
                $age = max(0, (int) Carbon::parse($device->created_at)->diffInDays(now()));
                fputcsv($handle, [$device->id, $device->batch_id, $safe($device->company_name),
                    $safe($device->batch_reference), $safe($device->device_label), $safe($device->status),
                    $device->created_at, $device->updated_at, $age, $days, 'Internal ageing watchlist - not SLA breach']);
            }
            fclose($handle);
        }, 'corporate-ageing-' . now()->format('Ymd-His') . '.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
