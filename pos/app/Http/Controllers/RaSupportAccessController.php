<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Shop-approved support access. A named Soft Access staff member requests access from a CRM case; the shop owner or a
 * manager approves a duration of up to 7 calendar days and the branches; the staff member then opens the POS under
 * their own support identity. Expiry and revocation are enforced on every request (RaSupportGrantGuard).
 */
class RaSupportAccessController extends Controller
{
    private function audit(?int $actor, int $shop, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function effectiveStatus(object $g): string
    {
        return $g->status === 'approved' && $g->expires_at && Carbon::parse($g->expires_at, 'UTC')->isPast() ? 'expired' : $g->status;
    }

    // ---------- shop side ----------

    private function approver(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, ['owner', 'manager'], true) && !$u->ra_support_grant_id, 403);
        return $u;
    }

    public function index(Request $r)
    {
        $u = $this->approver($r);
        $grants = DB::table('ra_support_access_grants')->where('ra_shop_id', $u->ra_shop_id)->orderByDesc('id')->limit(100)->get();
        $branches = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->whereNull('deleted_at')->pluck('name', 'id');
        return response()->view('ra.support_access.index', ['grants' => $grants, 'branches' => $branches, 'max' => (int) config('ra_identity.support_max_days', 7)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function decide(Request $r, int $grant)
    {
        $u = $this->approver($r);
        $max = (int) config('ra_identity.support_max_days', 7);
        $d = $r->validate(['decision' => 'required|in:approve,decline', 'days' => "required_if:decision,approve|nullable|integer|min:1|max:{$max}", 'branch_ids' => 'nullable|array', 'branch_ids.*' => 'integer']);
        DB::transaction(function () use ($u, $grant, $d) {
            $g = DB::table('ra_support_access_grants')->where('id', $grant)->where('ra_shop_id', $u->ra_shop_id)->lockForUpdate()->first();
            abort_unless($g, 404);
            if ($g->status !== 'pending') throw ValidationException::withMessages(['decision' => 'This request has already been decided.']);
            if ($d['decision'] === 'decline') {
                DB::table('ra_support_access_grants')->where('id', $g->id)->update(['status' => 'declined', 'decided_by' => $u->id, 'decided_at' => now(), 'updated_at' => now()]);
                $this->audit($u->id, $g->ra_shop_id, 'support_access.declined', ['grant' => $g->id, 'staff' => $g->staff_name, 'case' => $g->crm_case_ref]);
                return;
            }
            $requested = json_decode($g->branch_ids, true) ?: [];
            $branches = array_values(array_intersect($requested, array_map('intval', $d['branch_ids'] ?? $requested))); // can narrow, never widen
            if (!$branches) throw ValidationException::withMessages(['branch_ids' => 'Choose at least one of the requested branches.']);
            // Seven calendar days from approval at most, counted in UK time, stored in UTC.
            $expires = now('Europe/London')->addDays((int) $d['days'])->utc();
            DB::table('ra_support_access_grants')->where('id', $g->id)->update(['status' => 'approved', 'branch_ids' => json_encode($branches), 'decided_by' => $u->id,
                'decided_at' => now(), 'expires_at' => $expires, 'updated_at' => now()]);
            $this->audit($u->id, $g->ra_shop_id, 'support_access.approved', ['grant' => $g->id, 'staff' => $g->staff_name, 'case' => $g->crm_case_ref, 'days' => (int) $d['days'], 'branches' => $branches]);
        });
        return back()->with('message', $d['decision'] === 'approve' ? 'Support access approved.' : 'Request declined.');
    }

    public function revoke(Request $r, int $grant)
    {
        $u = $this->approver($r);
        $g = DB::table('ra_support_access_grants')->where('id', $grant)->where('ra_shop_id', $u->ra_shop_id)->first();
        abort_unless($g, 404);
        abort_unless(in_array(self::effectiveStatus($g), ['approved', 'pending'], true), 409);
        DB::table('ra_support_access_grants')->where('id', $g->id)->update(['status' => 'revoked', 'revoked_by' => $u->id, 'revoked_at' => now(), 'updated_at' => now()]);
        if ($g->support_user_id) { try { DB::table('sessions')->where('user_id', $g->support_user_id)->delete(); } catch (\Throwable) {} }
        $this->audit($u->id, $g->ra_shop_id, 'support_access.revoked', ['grant' => $g->id, 'staff' => $g->staff_name, 'case' => $g->crm_case_ref]);
        return back()->with('message', 'Support access ended.');
    }

    // ---------- CRM side (signed server calls) ----------

    /** HMAC over timestamp, method, path and body hash with the shared installation secret; 5-minute freshness. */
    public static function verifySignature(Request $r): void
    {
        $secret = (string) config('services.crm.secret');
        $ts = (string) $r->header('X-RA-Timestamp');
        $sig = (string) $r->header('X-RA-Signature');
        abort_unless($secret !== '' && hash_equals((string) config('services.crm.installation'), (string) $r->header('X-RA-Installation')), 401);
        abort_unless(ctype_digit($ts) && abs(time() - (int) $ts) <= 300, 401);
        $base = $ts . "\n" . $r->method() . "\n" . '/' . ltrim($r->path(), '/') . "\n" . hash('sha256', $r->getContent());
        abort_unless(hash_equals(hash_hmac('sha256', $base, $secret), $sig), 401);
    }

    public function apiRequest(Request $r)
    {
        self::verifySignature($r);
        $max = (int) config('ra_identity.support_max_days', 7);
        $d = $r->validate(['request_key' => 'required|string|max:80', 'shop_id' => 'required|integer', 'case_ref' => 'required|string|max:40',
            'staff.id' => 'required|integer', 'staff.name' => 'required|string|max:120', 'staff.email' => 'required|email|max:190',
            'branch_ids' => 'required|array|min:1', 'branch_ids.*' => 'integer', 'access_level' => 'required|in:support,read',
            'reason' => 'required|string|max:500', 'requested_days' => "required|integer|min:1|max:{$max}"]);
        abort_unless(DB::table('ra_shops')->where('id', $d['shop_id'])->where('status', 'approved')->exists(), 404);
        $valid = DB::table('ra_branches')->where('ra_shop_id', $d['shop_id'])->whereIn('id', $d['branch_ids'])->whereNull('deleted_at')->pluck('id')->all();
        if (count($valid) !== count(array_unique($d['branch_ids']))) return response()->json(['error' => 'branch_not_in_shop'], 422);
        $existing = DB::table('ra_support_access_grants')->where('request_key', $d['request_key'])->first();
        if ($existing) {
            abort_unless((int) $existing->ra_shop_id === (int) $d['shop_id'], 409);
            return response()->json(['data' => self::present($existing)], 200);
        }
        $id = DB::table('ra_support_access_grants')->insertGetId(['ra_shop_id' => $d['shop_id'], 'crm_installation' => (string) config('services.crm.installation'),
            'crm_case_ref' => $d['case_ref'], 'request_key' => $d['request_key'], 'staff_crm_id' => $d['staff']['id'], 'staff_name' => $d['staff']['name'],
            'staff_email' => strtolower($d['staff']['email']), 'branch_ids' => json_encode(array_values(array_unique(array_map('intval', $d['branch_ids'])))),
            'access_level' => $d['access_level'], 'reason' => $d['reason'], 'requested_days' => $d['requested_days'], 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $g = DB::table('ra_support_access_grants')->find($id);
        $this->audit(null, (int) $d['shop_id'], 'support_access.requested', ['grant' => $id, 'staff' => $g->staff_name, 'case' => $g->crm_case_ref]);
        return response()->json(['data' => self::present($g)], 201);
    }

    public function apiStatus(Request $r, string $key)
    {
        self::verifySignature($r);
        $g = DB::table('ra_support_access_grants')->where('request_key', $key)->first();
        abort_unless($g, 404);
        return response()->json(['data' => self::present($g)]);
    }

    private static function present(object $g): array
    {
        return ['request_key' => $g->request_key, 'status' => self::effectiveStatus($g), 'expires_at' => $g->expires_at ? Carbon::parse($g->expires_at, 'UTC')->toIso8601String() : null,
            'branch_ids' => json_decode($g->branch_ids, true), 'access_level' => $g->access_level, 'case_ref' => $g->crm_case_ref];
    }

    // ---------- staff handoff ----------

    public function enter(Request $r)
    {
        $token = (string) $r->query('token');
        $parts = explode('.', $token);
        abort_unless(count($parts) === 2, 401);
        [$body, $sig] = $parts;
        $secret = (string) config('services.crm.secret');
        $expect = rtrim(strtr(base64_encode(hash_hmac('sha256', $body, $secret, true)), '+/', '-_'), '=');
        abort_unless($secret !== '' && hash_equals($expect, $sig), 401);
        $p = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        abort_unless(is_array($p) && ($p['aud'] ?? null) === 'repair-access-support' && ($p['iss'] ?? null) === config('services.crm.installation'), 401);
        $ttl = (int) config('ra_identity.support_handoff_ttl', 120);
        abort_unless(isset($p['exp'], $p['iat'], $p['jti'], $p['grant'], $p['staff_id']) && $p['exp'] >= time() && $p['exp'] - $p['iat'] <= $ttl, 401);
        // Single use.
        try { DB::table('ra_support_handoff_uses')->insert(['jti' => (string) $p['jti'], 'expires_at' => Carbon::createFromTimestamp($p['exp'])]); }
        catch (\Illuminate\Database\QueryException) { abort(401); }
        $g = DB::table('ra_support_access_grants')->where('request_key', (string) $p['grant'])->first();
        abort_unless($g && self::effectiveStatus($g) === 'approved', 403, 'This support access is not active.');
        abort_unless((int) $g->staff_crm_id === (int) $p['staff_id'], 403, 'This access was approved for a different person.');
        $user = DB::transaction(function () use ($g) {
            $email = 'support-' . Str::slug($g->crm_installation) . '-' . $g->staff_crm_id . '-s' . $g->ra_shop_id . '@support.invalid';
            $u = User::withTrashed()->where('email', $email)->first() ?? new User();
            $u->forceFill(['name' => $g->staff_name . ' (Soft Access support)', 'email' => $email, 'password' => Hash::make(Str::random(48)),
                'ra_shop_id' => $g->ra_shop_id, 'ra_role' => $g->access_level === 'read' ? 'technician' : 'manager', 'ra_status' => 'active', 'ra_support_grant_id' => $g->id])->save();
            if ($u->trashed()) $u->restore();
            DB::table('ra_branch_user')->where('user_id', $u->id)->delete();
            foreach (json_decode($g->branch_ids, true) as $b) DB::table('ra_branch_user')->insert(['ra_shop_id' => $g->ra_shop_id, 'ra_branch_id' => $b, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_support_access_grants')->where('id', $g->id)->update(['support_user_id' => $u->id, 'updated_at' => now()]);
            return $u;
        });
        Auth::login($user);
        $r->session()->regenerate();
        $r->session()->put('ra_support_grant_id', $g->id);
        $this->audit($user->id, (int) $g->ra_shop_id, 'support_access.signed_in', ['grant' => $g->id, 'staff' => $g->staff_name, 'case' => $g->crm_case_ref]);
        return redirect()->route('ra.pos');
    }
}
