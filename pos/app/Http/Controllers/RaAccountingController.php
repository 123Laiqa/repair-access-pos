<?php

namespace App\Http\Controllers;

use App\Services\Accounting\AccountingSync;
use App\Services\Accounting\SageProvider;
use App\Support\RaShopFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Throwable;

/** POS Admin → Settings → Connected accounts → Accounting. Shop owner only; the feature is in no plan yet. */
class RaAccountingController extends Controller
{
    private function owner(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_role === 'owner' && $u->ra_status === 'active', 403);
        abort_unless(RaShopFeatures::allows((int) $u->ra_shop_id, 'accounting-sync'), 404);

        return $u;
    }

    private function connection(int $shop): ?object
    {
        return DB::table('ra_accounting_connections')->where('ra_shop_id', $shop)->first();
    }

    private function providers(): array
    {
        $list = config('ra_accounting.providers');
        if (config('ra_accounting.simulated')) $list = ['simulated' => ['name' => 'Simulated provider (staging only)', 'available' => true, 'note' => 'Test organisations, no real accounts.']] + $list;
        $list['sage'] = ['name' => 'Sage Accounting', 'available' => SageProvider::available(),
            'note' => SageProvider::available() ? 'Sign in to your own Sage business on Sage\'s page, then confirm it here.' : 'Available once Repair Access has a Sage developer app.'];

        return $list;
    }

    public function index(Request $r, AccountingSync $sync)
    {
        $u = $this->owner($r);
        $conn = $this->connection((int) $u->ra_shop_id);
        $live = $conn && $conn->status !== 'disconnected';
        $today = CarbonImmutable::today(config('app.timezone'));
        $from = (string) $r->query('from', $today->subDay()->toDateString());
        $to = (string) $r->query('to', $today->subDay()->toDateString());
        $preview = $live && $r->has('from') ? $sync->preview($conn, $from, $to) : null;
        // Mapping keys seen in the last 31 days, plus the usual ones, so the owner can map before the first sync.
        $keys = ['sales', 'refunds', 'vat:2000', 'vat:500', 'vat:0', 'payment:cash', 'payment:card'];
        if ($live) foreach ($sync->preview($conn, $today->subDays(30)->toDateString(), $today->toDateString()) as $s) $keys = array_merge($keys, $sync->requiredKeys($s));
        $keys = array_values(array_unique(array_filter($keys, fn ($k) => $k !== 'vat:-1')));

        return view('ra.accounting.index', [
            'conn' => $conn, 'live' => $live, 'providers' => $this->providers(),
            'organisations' => $this->sagePending($r)['businesses'] ?? (config('ra_accounting.simulated') ? config('ra_accounting.simulated_organisations') : []),
            'sagePending' => (bool) $this->sagePending($r), 'sageAvailable' => SageProvider::available(), 'sageCodes' => $this->sageCodes($r, $conn, $sync),
            'keys' => $keys, 'map' => $conn ? $sync->mappings($conn) : [], 'preview' => $preview, 'from' => $from, 'to' => $to,
            'history' => $conn ? DB::table('ra_accounting_sync_items')->where('ra_accounting_connection_id', $conn->id)->orderByDesc('business_date')->orderBy('ra_branch_id')->limit(60)->get() : collect(),
            'branches' => DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->pluck('name', 'id'),
        ]);
    }

    public function connect(Request $r, AccountingSync $sync)
    {
        $u = $this->owner($r);
        $providers = array_keys(array_filter($this->providers(), fn ($p) => $p['available']));
        $data = $r->validate(['provider' => ['required', Rule::in($providers)], 'organisation_id' => 'required|string|max:120', 'confirm_name' => 'required|string|max:190']);
        $existing = $this->connection((int) $u->ra_shop_id);
        if ($existing && $existing->status !== 'disconnected') throw ValidationException::withMessages(['provider' => 'Disconnect the current accounting connection first. Only one provider can be connected at a time.']);
        $pending = $data['provider'] === 'sage' ? $this->sagePending($r) : null;
        if ($data['provider'] === 'sage' && ! $pending) throw ValidationException::withMessages(['provider' => 'Sign in to Sage first, then choose your business.']);
        $orgs = $pending ? $pending['businesses'] : $sync->provider((object) ['provider' => $data['provider']])->organisations();
        $org = collect($orgs)->firstWhere('id', $data['organisation_id']);
        if (! $org) throw ValidationException::withMessages(['organisation_id' => 'That organisation is not available to this login.']);
        if (trim($data['confirm_name']) !== $org['name']) throw ValidationException::withMessages(['confirm_name' => 'Type the organisation name exactly as shown to confirm it.']);
        $row = ['provider' => $data['provider'], 'status' => 'connected', 'organisation_id' => $org['id'], 'organisation_name' => $org['name'], 'organisation_confirmed_at' => now(),
            'credentials' => Crypt::encryptString(json_encode($pending ? $pending['tokens'] : ['simulated' => true])), 'sync_from' => CarbonImmutable::today(config('app.timezone'))->toDateString(),
            'connected_by' => $u->id, 'disconnected_at' => null, 'updated_at' => now()];
        DB::transaction(function () use ($existing, $row, $u) {
            if ($existing) {
                if ($existing->organisation_id !== $row['organisation_id'] || $existing->provider !== $row['provider']) {
                    DB::table('ra_accounting_mappings')->where('ra_accounting_connection_id', $existing->id)->delete(); // codes belong to the old organisation
                }
                DB::table('ra_accounting_connections')->where('id', $existing->id)->update($row);
            } else {
                DB::table('ra_accounting_connections')->insert($row + ['ra_shop_id' => $u->ra_shop_id, 'created_at' => now()]);
            }
        });
        $r->session()->forget('ra_sage_pending');
        AccountingSync::audit((int) $u->ra_shop_id, $u->id, 'accounting.connected', ['provider' => $row['provider'], 'organisation' => $row['organisation_name']]);

        return redirect()->route('ra.accounting.index')->with('message', 'Connected to ' . $org['name'] . '. Map your accounts next. Nothing before today will be sent.');
    }

    public function mappings(Request $r)
    {
        $u = $this->owner($r);
        $conn = $this->connection((int) $u->ra_shop_id);
        abort_unless($conn && $conn->status !== 'disconnected', 404);
        $data = $r->validate(['map' => 'array', 'map.*' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9 ._:\/-]*$/']]);
        DB::transaction(function () use ($conn, $data) {
            foreach ($data['map'] ?? [] as $key => $code) {
                if (! preg_match('/^(sales|refunds|vat:\d{1,5}|payment:[a-z0-9_]{1,40})$/', (string) $key)) continue;
                if ($code === null || trim($code) === '') DB::table('ra_accounting_mappings')->where('ra_accounting_connection_id', $conn->id)->where('local_key', $key)->delete();
                else DB::table('ra_accounting_mappings')->updateOrInsert(['ra_accounting_connection_id' => $conn->id, 'local_key' => $key], ['remote_code' => trim($code), 'updated_at' => now(), 'created_at' => now()]);
            }
        });
        AccountingSync::audit((int) $u->ra_shop_id, $u->id, 'accounting.mappings_saved', ['connection' => $conn->id]);

        return back()->with('message', 'Account mapping saved.');
    }

    public function sync(Request $r, AccountingSync $sync)
    {
        $u = $this->owner($r);
        $conn = $this->connection((int) $u->ra_shop_id);
        abort_unless($conn, 404);
        $data = $r->validate(['from' => 'required|date', 'to' => 'required|date']);
        $c = $sync->sync($conn, $data['from'], $data['to'], $u->id);

        return redirect()->route('ra.accounting.index', ['from' => $data['from'], 'to' => $data['to']])
            ->with('message', "Sent {$c['sent']}, failed {$c['failed']}, not sent {$c['skipped']}. Failed days can be retried safely.");
    }

    public function status(Request $r)
    {
        $u = $this->owner($r);
        $conn = $this->connection((int) $u->ra_shop_id);
        abort_unless($conn && $conn->status !== 'disconnected', 404);
        $data = $r->validate(['action' => ['required', Rule::in(['pause', 'resume', 'disconnect'])]]);
        $row = match ($data['action']) {
            'pause' => ['status' => 'paused'],
            'resume' => ['status' => 'connected'],
            'disconnect' => ['status' => 'disconnected', 'credentials' => null, 'disconnected_at' => now()],
        };
        if ($data['action'] === 'disconnect' && $conn->provider === 'sage' && $conn->credentials) {
            SageProvider::revoke(json_decode(Crypt::decryptString($conn->credentials), true) ?: []);
        }
        DB::table('ra_accounting_connections')->where('id', $conn->id)->update($row + ['updated_at' => now()]);
        AccountingSync::audit((int) $u->ra_shop_id, $u->id, 'accounting.' . $data['action'], ['connection' => $conn->id]);

        return back()->with('message', ['pause' => 'Accounting export paused.', 'resume' => 'Accounting export resumed.', 'disconnect' => 'Disconnected. No new days will be sent; your history is kept.'][$data['action']]);
    }

    /** Sends the owner to Sage's own sign-in page. */
    public function sageStart(Request $r)
    {
        $this->owner($r);
        abort_unless(SageProvider::available(), 404);
        $state = Str::random(40);
        $r->session()->put('ra_sage_state', ['value' => $state, 'at' => now()->getTimestamp()]);

        return redirect()->away(SageProvider::authUrl($state, route('ra.accounting.sage.callback')));
    }

    /** Sage sends the owner back here. The tokens wait in the session until the owner confirms the business. */
    public function sageCallback(Request $r)
    {
        $u = $this->owner($r);
        abort_unless(SageProvider::available(), 404);
        $saved = $r->session()->pull('ra_sage_state');
        abort_unless(is_array($saved) && is_string($r->query('state')) && hash_equals($saved['value'], $r->query('state'))
            && now()->getTimestamp() - $saved['at'] <= 900, 403);
        if ($r->query('error') || ! is_string($r->query('code'))) {
            return redirect()->route('ra.accounting.index')->withErrors(['provider' => 'Sage sign-in was cancelled. Nothing was connected.']);
        }
        try {
            $tokens = SageProvider::exchange($r->query('code'), route('ra.accounting.sage.callback'));
            $businesses = SageProvider::businessesFor($tokens['access_token']);
        } catch (Throwable $e) {
            return redirect()->route('ra.accounting.index')->withErrors(['provider' => 'Sage sign-in did not finish. Please try again.']);
        }
        if (! $businesses) return redirect()->route('ra.accounting.index')->withErrors(['provider' => 'This Sage login has no businesses to connect.']);
        $existing = $this->connection((int) $u->ra_shop_id);
        if ($existing && $existing->status !== 'disconnected') {
            // Signing in again for the business already connected: replace the tokens, keep everything else.
            if ($existing->provider !== 'sage' || ! collect($businesses)->contains('id', $existing->organisation_id)) {
                SageProvider::revoke($tokens);
                return redirect()->route('ra.accounting.index')->withErrors(['provider' => 'That Sage login can\'t see ' . $existing->organisation_name . '. Nothing was changed.']);
            }
            DB::table('ra_accounting_connections')->where('id', $existing->id)->update(['credentials' => Crypt::encryptString(json_encode($tokens)), 'updated_at' => now()]);
            AccountingSync::audit((int) $u->ra_shop_id, $u->id, 'accounting.sage_signed_in_again', ['connection' => $existing->id]);

            return redirect()->route('ra.accounting.index')->with('message', 'Signed in to Sage again.' . ($existing->status === 'paused' ? ' Press Resume to carry on sending.' : ''));
        }
        $r->session()->put('ra_sage_pending', Crypt::encryptString(json_encode(['tokens' => $tokens, 'businesses' => $businesses, 'at' => now()->getTimestamp(), 'user' => $u->id])));
        AccountingSync::audit((int) $u->ra_shop_id, $u->id, 'accounting.sage_signed_in', ['businesses' => count($businesses)]);

        return redirect()->route('ra.accounting.index')->with('message', 'Signed in to Sage. Choose the business and type its name to confirm.');
    }

    private function sagePending(Request $r): ?array
    {
        $raw = $r->session()->get('ra_sage_pending');
        if (! is_string($raw)) return null;
        try {
            $p = json_decode(Crypt::decryptString($raw), true);
        } catch (Throwable) {
            return null;
        }
        if (! is_array($p) || ($p['user'] ?? null) !== $r->user()?->id || now()->getTimestamp() - ($p['at'] ?? 0) > 1800) return null;

        return $p;
    }

    /** The owner's Sage ledger, tax and bank IDs, fetched only when asked for. */
    private function sageCodes(Request $r, ?object $conn, AccountingSync $sync): ?array
    {
        if (! $r->boolean('sage_codes') || ! $conn || $conn->provider !== 'sage' || $conn->status === 'disconnected' || ! SageProvider::available()) return null;
        try {
            return $sync->provider($conn)->codes($conn->organisation_id);
        } catch (Throwable $e) {
            return ['error' => mb_substr($e->getMessage(), 0, 300)];
        }
    }
}
