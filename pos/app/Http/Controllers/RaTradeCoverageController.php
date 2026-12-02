<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RaTradeCoverageController extends Controller
{
    private function application(Request $request, int $id): object
    {
        $user = $request->user();
        abort_unless($user && $user->ra_status === 'active' && !$user->trashed(), 403);
        $application = DB::table('ra_trade_provider_applications')->where('id', $id)->first();
        abort_unless($application, 404);
        $admin = $user->ra_role === 'super_admin';
        if (!$admin) {
            abort_unless($user->ra_role === 'owner' && $user->ra_shop_id &&
                (int) $user->ra_shop_id === (int) $application->ra_shop_id, 403);
            abort_unless(DB::table('ra_shops')->where('id', $application->ra_shop_id)
                ->where('status', 'approved')->exists(), 403);
        }
        abort_unless($application->status === 'approved', 403);
        return $application;
    }

    public function index(Request $request, int $id)
    {
        $application = $this->application($request, $id);
        $coverage = DB::table('ra_trade_provider_coverage')->where('application_id', $id)->first();
        return view('ra.trade.coverage_terms', compact('application', 'coverage'));
    }

    public function save(Request $request, int $id)
    {
        $application = $this->application($request, $id);
        $data = $request->validate([
            'postcode_prefixes' => 'nullable|string|max:2000',
            'coverage_notes' => 'nullable|string|max:2000',
            'trade_terms' => 'nullable|string|max:5000',
        ]);
        $raw = strtoupper(trim($data['postcode_prefixes'] ?? ''));
        $parts = $raw === '' ? [] : preg_split('/[,;\r\n]+/', $raw);
        $codes = [];
        foreach ($parts as $part) {
            $prefix = strtoupper(preg_replace('/\s+/', '', trim($part)));
            if ($prefix === '') continue;
            if (!preg_match('/^[A-Z]{1,2}[0-9][0-9A-Z]?$/', $prefix)) {
                return back()->withErrors(['postcode_prefixes' => 'Use UK outward postcode prefixes such as BD1, HX1, TS10; separate with commas.'])->withInput();
            }
            $codes[$prefix] = true;
        }
        if (count($codes) > 100) {
            return back()->withErrors(['postcode_prefixes' => 'Maximum 100 unique prefixes allowed.'])->withInput();
        }
        DB::transaction(function () use ($application, $request, $codes, $data) {
            DB::table('ra_trade_provider_coverage')->updateOrInsert(
                ['application_id' => $application->id],
                [
                    'postcode_prefixes' => implode(',', array_keys($codes)),
                    'coverage_notes' => trim($data['coverage_notes'] ?? ''),
                    'trade_terms' => trim($data['trade_terms'] ?? ''),
                    'updated_at' => now(),
                ]
            );
            DB::table('ra_audit_logs')->insert([
                'actor_id' => $request->user()->id,
                'ra_shop_id' => $application->ra_shop_id,
                'action' => 'trade.coverage_terms_saved',
                'details' => json_encode(['application_id' => $application->id, 'prefix_count' => count($codes)]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        return redirect()->route('ra.trade.coverage.index', $application->id)
            ->with('message', 'Coverage and trade terms saved. Existing bookings unchanged.');
    }
}
