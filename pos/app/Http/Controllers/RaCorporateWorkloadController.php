<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Internal reporting only. Does not calculate contractual SLA breaches. */
class RaCorporateWorkloadController extends Controller
{
    private function shop(Request $request): int
    {
        $user = $request->user();
        abort_unless($user && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager'], true) && $user->ra_shop_id, 403);
        abort_unless(DB::table('ra_shops')->where('id', $user->ra_shop_id)->where('status', 'approved')->exists(), 403);
        abort_unless(Schema::hasTable('ra_corporate_devices') && Schema::hasTable('ra_corporate_batches'), 503);
        return (int) $user->ra_shop_id;
    }

    private function records(int $shop, ?string $status)
    {
        $query = DB::table('ra_corporate_devices as d')
            ->join('ra_corporate_batches as b', 'b.id', '=', 'd.batch_id')
            ->join('ra_corporate_accounts as a', function ($join) {
                $join->on('a.id', '=', 'b.account_id')->on('a.shop_id', '=', 'b.shop_id');
            })
            ->where('b.shop_id', $shop)
            ->select('d.id', 'd.batch_id', 'd.device_label', 'd.status', 'd.created_at', 'd.updated_at',
                'a.name as company_name', 'b.reference as batch_reference', 'b.po_reference')
            ->orderBy('d.created_at')->orderBy('d.id');
        if ($status !== null) $query->where('d.status', $status);
        return $query;
    }

    private function filter(Request $request): ?string
    {
        $data = $request->validate(['status' => 'nullable|in:awaiting_approval,approved,rejected,received,diagnosing,in_progress,ready_to_return,returned']);
        return $data['status'] ?? null;
    }

    public function index(Request $request)
    {
        $shop = $this->shop($request);
        $status = $this->filter($request);
        $summary = DB::table('ra_corporate_devices as d')
            ->join('ra_corporate_batches as b', 'b.id', '=', 'd.batch_id')
            ->where('b.shop_id', $shop)->select('d.status', DB::raw('COUNT(*) as total'))
            ->groupBy('d.status')->pluck('total', 'status');
        $devices = $this->records($shop, $status)->paginate(50)->withQueryString();
        return view('ra.corporate.workload', compact('summary', 'devices', 'status'));
    }

    public function export(Request $request)
    {
        $shop = $this->shop($request);
        $status = $this->filter($request);
        $query = $this->records($shop, $status);
        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Device ID','Batch ID','Company','Batch reference','PO reference','Device label','Status','Created UTC','Updated UTC','Age days']);
            foreach ($query->cursor() as $row) {
                // Protect against spreadsheet formula injection in untrusted labels and references.
                $safe = static function ($value): string {
                    $s = (string) ($value ?? '');
                    if (preg_match('/^[\s\x00-\x1F]*[=+@\-]/u', $s)) $s = "'" . $s;
                    return $s;
                };
                $age = \Carbon\Carbon::parse($row->created_at)->diffInDays(now());
                fputcsv($handle, [$row->id, $row->batch_id, $safe($row->company_name),
                    $safe($row->batch_reference), $safe($row->po_reference), $safe($row->device_label),
                    $safe($row->status), $row->created_at, $row->updated_at, max(0, (int) $age)]);
            }
            fclose($handle);
        }, 'corporate-workload-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
