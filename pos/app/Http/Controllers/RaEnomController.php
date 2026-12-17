<?php

namespace App\Http\Controllers;

use App\Services\Domains\RaEnom;
use App\Services\RaHostingAutoSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Super admin: eNom reseller connection. The token is write-only: it is stored encrypted and never shown again. */
final class RaEnomController extends Controller
{
    private function admin(Request $request): object
    {
        $u = $request->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
        abort_unless(RaEnom::installed(), 503, 'eNom settings are not installed yet.');
        return $u;
    }

    public function index(Request $request)
    {
        $this->admin($request);
        return view('ra.admin_enom', ['s' => RaEnom::settings(), 'enabled' => RaEnom::enabled(), 'signupOpen' => RaEnom::signupOpen(),
            'real' => RaEnom::realRegistrationsAllowed(), 'authoriseProblem' => RaEnom::authoriseProblem(),
            'orders' => DB::table('ra_domain_orders')->orderByDesc('id')->limit(50)->get()]);
    }

    public function save(Request $request)
    {
        $u = $this->admin($request);
        $d = $request->validate(['environment' => 'required|in:test,live', 'reseller_uid' => 'required|string|max:100', 'api_token' => 'nullable|string|max:255']);
        $s = RaEnom::settings();
        $changed = !$s || $s->environment !== $d['environment'] || $s->reseller_uid !== $d['reseller_uid'] || filled($d['api_token'] ?? null);
        abort_if(!$s && !filled($d['api_token'] ?? null), 422, 'Enter the API token.');
        $row = ['environment' => $d['environment'], 'reseller_uid' => $d['reseller_uid'], 'updated_by' => $u->id, 'updated_at' => now()];
        if (filled($d['api_token'] ?? null)) $row['api_token_encrypted'] = Crypt::encryptString($d['api_token']);
        // Any change of connection needs a fresh check and a fresh authorisation.
        if ($changed) $row += ['last_verified_at' => null, 'last_verified_environment' => null, 'real_registrations_authorised' => false, 'authorised_by' => null, 'authorised_at' => null];
        $s ? DB::table('ra_enom_settings')->where('id', $s->id)->update($row) : DB::table('ra_enom_settings')->insert($row + ['created_at' => now()]);
        RaHostingAutoSetup::audit($u->id, null, 'enom.settings_saved', ['environment' => $d['environment'], 'token_changed' => filled($d['api_token'] ?? null)]);
        return back()->with('message', 'eNom details saved. Verify the connection next.');
    }

    public function verify(Request $request, RaEnom $enom)
    {
        $u = $this->admin($request);
        abort_unless(RaEnom::enabled(), 409, 'eNom is switched off on the server, so no request is sent.');
        abort_unless(RaEnom::settings(), 409, 'Save the eNom details first.');
        return back()->with('message', $enom->verify($u->id)['message']);
    }

    public function authorise(Request $request)
    {
        $u = $this->admin($request);
        $d = $request->validate(['action' => 'required|in:authorise,revoke']);
        if ($d['action'] === 'authorise') {
            $problem = RaEnom::authoriseProblem();
            abort_if($problem !== null, 409, $problem ?? '');
            $request->validate(['confirm' => 'accepted']);
        }
        DB::table('ra_enom_settings')->update(['real_registrations_authorised' => $d['action'] === 'authorise',
            'authorised_by' => $d['action'] === 'authorise' ? $u->id : null, 'authorised_at' => $d['action'] === 'authorise' ? now() : null, 'updated_at' => now()]);
        RaHostingAutoSetup::audit($u->id, null, 'enom.'.$d['action'], []);
        return back()->with('message', $d['action'] === 'authorise' ? 'Real registrations authorised.' : 'Real registrations are off.');
    }
}
