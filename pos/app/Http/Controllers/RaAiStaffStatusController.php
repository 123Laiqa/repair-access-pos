<?php

namespace App\Http\Controllers;

use App\Services\RaAiStaffStatus as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Staff helper job status: the read-only API, and its Super Admin switch. */
final class RaAiStaffStatusController extends Controller
{
    private function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private')->header('X-Content-Type-Options', 'nosniff');
    }

    public function show(Request $r): JsonResponse
    {
        $s = S::settings();
        // Off is 503, not 404, so the helper never tells anyone that a job does not exist just because it is switched off.
        if (!$s || !$s->job_status_on || !$s->token_sha256) return $this->json(['error' => 'switched_off'], 503);
        $token = (string) $r->bearerToken();
        if ($token === '' || !hash_equals($s->token_sha256, hash('sha256', $token))) return $this->json(['error' => 'unauthorized'], 401);
        DB::table('ra_ai_staff_settings')->where('id', $s->id)->update(['last_used_at' => now()]);
        $ref = $r->query('ref');
        $job = is_string($ref) ? S::job($ref) : null;
        if ($job === null) return $this->json(['error' => 'job_not_found'], 404);
        return $job === false ? $this->json(['error' => 'status_not_supported'], 409) : $this->json($job);
    }

    private function admin(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        abort_unless(Schema::hasTable('ra_ai_staff_settings'), 404);
        return $u;
    }

    public function page(Request $r)
    {
        $this->admin($r);
        return view('ra.admin.ai-staff-status', ['s' => S::settings(), 'shop' => DB::table('ra_shops')->where('id', config('ra_ai_staff.shop_id'))->value('name')]);
    }

    public function token(Request $r)
    {
        $u = $this->admin($r);
        $d = $r->validate(['token_sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/iD', 'not_in:'.hash('sha256', '')]],
            ['token_sha256.*' => 'Paste the 64-character fingerprint the VPS printed, not the token itself.']);
        S::save(['token_sha256' => strtolower($d['token_sha256']), 'last_used_at' => null], (int) $u->id);
        $this->audit((int) $u->id, 'ai_staff.token_set', []);
        return back()->with('message', 'Fingerprint saved. Any older token has stopped working.');
    }

    public function toggle(Request $r)
    {
        $u = $this->admin($r);
        $on = (bool) $r->validate(['on' => 'required|boolean'])['on'];
        if ($on && !S::settings()?->token_sha256) return back()->withErrors(['on' => 'Save the token fingerprint first.']);
        S::save(['job_status_on' => $on], (int) $u->id);
        $this->audit((int) $u->id, 'ai_staff.job_status_switch', ['on' => $on]);
        return back()->with('message', $on ? 'Job status is on for the staff helper.' : 'Job status is off. The staff helper can no longer read jobs.');
    }

    private function audit(int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
