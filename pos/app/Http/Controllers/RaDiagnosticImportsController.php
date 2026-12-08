<?php

namespace App\Http\Controllers;

use App\Services\RaDiagnosticImports;
use App\Services\RaGiftCards;
use Illuminate\Http\Request;

/** Device diagnostics import: screen and JSON endpoints. */
class RaDiagnosticImportsController extends Controller
{
    private const ROLES = ['owner', 'manager', 'technician'];

    public function __construct(private RaDiagnosticImports $imports, private RaGiftCards $access) {}

    /** Upload screen; ?repair= shows reports already attached to that repair. */
    public function index(Request $r)
    {
        [$shop, $branches] = $this->access->actor($r->user(), self::ROLES);
        $this->imports->requireOn($shop);
        $repair = null; $attached = [];
        if ($r->filled('repair')) {
            $repair = \Illuminate\Support\Facades\DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', (int) $r->query('repair'))->whereIn('ra_branch_id', $branches)->first();
            abort_unless($repair, 404);
            $attached = $this->imports->forRepair($shop, (int) $repair->id);
        }
        return view('ra.extras.diagnostics', ['repair' => $repair, 'attached' => $attached,
            'branches' => \Illuminate\Support\Facades\DB::table('ra_branches')->whereIn('id', $branches->all())->orderBy('name')->get(['id', 'name'])]);
    }

    public function preview(Request $r)
    {
        [$shop, $branches] = $this->access->actor($r->user(), self::ROLES);
        $d = $r->validate(['branch_id' => 'required|integer', 'format' => 'nullable|in:json,csv', 'report' => 'required_without:file|nullable|string',
            'file' => 'required_without:report|nullable|file|max:500']);
        abort_unless($branches->contains((int) $d['branch_id']), 403, 'Branch access denied.');
        $raw = $r->hasFile('file') ? (string) file_get_contents($r->file('file')->getRealPath()) : (string) $d['report'];
        $format = $d['format'] ?? ($r->hasFile('file') && strtolower($r->file('file')->getClientOriginalExtension()) === 'csv' ? 'csv' : 'json');
        return response()->json($this->imports->preview($shop, (int) $d['branch_id'], $branches->all(), (int) $r->user()->id, $raw, $format));
    }

    public function attach(Request $r, int $id)
    {
        [$shop, $branches] = $this->access->actor($r->user(), self::ROLES);
        $d = $r->validate(['repair_id' => 'required|integer', 'identity_confirmed' => 'sometimes|boolean']);
        if ($r->user()->ra_role === 'technician') {
            abort_unless((int) \Illuminate\Support\Facades\DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', $d['repair_id'])->value('assigned_to') === (int) $r->user()->id,
                404, 'Repair not found at your branches.');
        }
        return response()->json($this->imports->attach($shop, $branches->all(), (int) $r->user()->id, $id, (int) $d['repair_id'], $r->boolean('identity_confirmed')));
    }

    public function discard(Request $r, int $id)
    {
        [$shop, $branches] = $this->access->actor($r->user(), self::ROLES);
        $this->imports->discard($shop, $branches->all(), $id);
        return response()->json(['import_id' => $id, 'status' => 'discarded']);
    }

    public function forRepair(Request $r, int $repair)
    {
        [$shop, $branches] = $this->access->actor($r->user(), self::ROLES);
        abort_unless(\Illuminate\Support\Facades\DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', $repair)->whereIn('ra_branch_id', $branches)->exists(), 404);
        return response()->json(['repair_id' => $repair, 'reports' => $this->imports->forRepair($shop, $repair)]);
    }
}
