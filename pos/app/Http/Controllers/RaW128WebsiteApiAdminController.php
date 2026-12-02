<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RaW128WebsiteApiAdminController extends Controller
{
    private const SCOPES = ['branches:read', 'catalogue:read', 'bookings:write', 'bookings:read'];

    private function guard(Request $request): void
    {
        $u = $request->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
        abort_unless(Schema::hasTable('ra_api_clients') && Schema::hasTable('ra_shops'), 503, 'Install W122 API foundation first.');
    }

    public function index(Request $request)
    {
        $this->guard($request);
        $shops = DB::table('ra_shops')->where('status', 'approved')->orderBy('name')->get(['id','name']);
        $shopId = $request->filled('shop_id') ? (int) $request->query('shop_id') : null;
        $clients = DB::table('ra_api_clients')->when($shopId, fn ($q) => $q->where('ra_shop_id', $shopId))
            ->orderByDesc('id')->limit(150)->get(['id','ra_shop_id','ra_branch_id','name','scope','created_at','last_used_at','revoked_at']);
        return view('ra.w128-website-apis', compact('shops','clients','shopId'));
    }

    public function issue(Request $request)
    {
        $this->guard($request);
        $data = $request->validate([
            'ra_shop_id' => ['required','integer',Rule::exists('ra_shops','id')->where('status','approved')],
            'name' => ['required','string','max:120'],
            'scopes' => ['required','array','min:1','max:4'],
            'scopes.*' => ['required','string',Rule::in(self::SCOPES)],
        ]);
        $scopes = array_values(array_unique($data['scopes']));
        // W122-W126 authenticate against a SINGLE exact scope string.
        // Issue one independent key per scope instead of a nonfunctional comma-separated scope.
        $issued = [];
        DB::transaction(function () use ($request, $data, $scopes, &$issued) {
            foreach ($scopes as $scope) {
                $token = 'ra122_' . rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
                $id = DB::table('ra_api_clients')->insertGetId([
                    'ra_shop_id' => (int) $data['ra_shop_id'],
                    'ra_branch_id' => null,
                    'name' => trim($data['name']) . ' [' . $scope . ']',
                    'token_hash' => hash('sha256', $token),
                    'scope' => $scope,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $issued[] = ['id' => $id, 'scope' => $scope, 'token' => $token];
            }
            if (Schema::hasTable('ra_audit_logs')) {
                DB::table('ra_audit_logs')->insert([
                    'actor_id' => $request->user()->id,
                    'ra_shop_id' => (int) $data['ra_shop_id'],
                    'action' => 'website_api_keys_issued',
                    'details' => json_encode(['client_ids' => array_column($issued,'id'), 'scopes' => $scopes]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        // Do not store plaintext tokens in session, logs, database or query parameters.
        // Render once in this POST response, with no-store headers.
        return response()->view('ra.w128-issued-keys', ['issued' => $issued], 201)
            ->header('Cache-Control', 'no-store, private')->header('Pragma','no-cache')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function revoke(Request $request, int $clientId)
    {
        $this->guard($request);
        $request->validate(['confirm_revoke' => ['required','accepted']]);
        DB::transaction(function () use ($request, $clientId) {
            $client = DB::table('ra_api_clients')->where('id',$clientId)->lockForUpdate()->first();
            abort_unless($client, 404);
            abort_if($client->revoked_at !== null, 409, 'Key already revoked.');
            DB::table('ra_api_clients')->where('id',$clientId)->update(['revoked_at'=>now(),'updated_at'=>now()]);
            if (Schema::hasTable('ra_audit_logs')) {
                DB::table('ra_audit_logs')->insert([
                    'actor_id'=>$request->user()->id,'ra_shop_id'=>$client->ra_shop_id,
                    'action'=>'website_api_key_revoked',
                    'details'=>json_encode(['client_id'=>$clientId,'scope'=>$client->scope]),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
        });
        return redirect()->route('ra.w128.apis.index')->with('status','API key revoked.');
    }
}
