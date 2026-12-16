<?php

namespace App\Http\Controllers;

use App\Services\Accounting\AccountingSync;
use App\Services\Accounting\SageProvider;
use App\Services\Accounting\QuickBooksProvider;
use App\Services\Accounting\XeroProvider;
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
    /** Providers the owner signs in to on the provider's own page. */
    private const OAUTH = ['sage' => ['class' => SageProvider::class, 'label' => 'Sage'], 'xero' => ['class' => XeroProvider::class, 'label' => 'Xero'],
        'quickbooks' => ['class' => QuickBooksProvider::class, 'label' => 'QuickBooks']];

    private static function oauthAvailable(string $provider): bool
    {
        return isset(self::OAUTH[$provider]) && (self::OAUTH[$provider]['class'])::available();
    }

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
        if (XeroProvider::available()) {
            $list['xero'] = ['name' => 'Xero', 'available' => true, 'note' => 'Sign in to your own Xero organisation on Xero\'s page, then confirm it here.'];
        }
        if (QuickBooksProvider::available()) {
            $list['quickbooks'] = ['name' => 'QuickBooks Online', 'available' => true, 'note' => 'Sign in to your own UK QuickBooks company on Intuit\'s page, then confirm it here.'];
        }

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

        $pending = $this->pending($r);
        $oauth = array_filter(array_map(fn ($p) => $p['label'], self::OAUTH), fn ($label, $key) => self::oauthAvailable($key), ARRAY_FILTER_USE_BOTH);

        return view('ra.accounting.index', [
            'conn' => $conn, 'live' => $live, 'providers' => $this->providers(),
            'organisations' => $pending['businesses'] ?? (config('ra_accounting.simulated') ? config('ra_accounting.simulated_organisations') : []),
            'pendingProvider' => $pending['provider'] ?? null, 'oauth' => $oauth, 'codes' => $this->codes($r, $conn, $sync),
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
        $pending = null;
        if (isset(self::OAUTH[$data['provider']])) {
            $pending = $this->pending($r);
            if (! $pending || $pending['provider'] !== $data['provider']) {
                throw ValidationException::withMessages(['provider' => 'Sign in to ' . self::OAUTH[$data['provider']]['label'] . ' first, then choose your organisation.']);
            }
        }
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
        foreach (array_keys(self::OAUTH) as $p) $r->session()->forget('ra_' . $p . '_pending');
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
        if ($data['action'] === 'disconnect' && isset(self::OAUTH[$conn->provider]) && $conn->credentials) {
            (self::OAUTH[$conn->provider]['class'])::revoke(json_decode(Crypt::decryptString($conn->credentials), true) ?: []);
        }
        DB::table('ra_accounting_connections')->where('id', $conn->id)->update($row + ['updated_at' => now()]);
        AccountingSync::audit((int) $u->ra_shop_id, $u->id, 'accounting.' . $data['action'], ['connection' => $conn->id]);

        return back()->with('message', ['pause' => 'Accounting export paused.', 'resume' => 'Accounting export resumed.', 'disconnect' => 'Disconnected. No new days will be sent; your history is kept.'][$data['action']]);
    }

    /** Sends the owner to the provider's own sign-in page (Sage or Xero). */
    public function oauthStart(Request $r, string $provider)
    {
        $this->owner($r);
        abort_unless(self::oauthAvailable($provider), 404);
        $state = Str::random(40);
        $r->session()->put('ra_' . $provider . '_state', ['value' => $state, 'at' => now()->getTimestamp()]);

        return redirect()->away((self::OAUTH[$provider]['class'])::authUrl($state, route('ra.accounting.' . $provider . '.callback')));
    }

    /** The provider sends the owner back here. The tokens wait in the session until the owner confirms the organisation. */
    public function oauthCallback(Request $r, string $provider)
    {
        $u = $this->owner($r);
        abort_unless(self::oauthAvailable($provider), 404);
        $class = self::OAUTH[$provider]['class'];
        $label = self::OAUTH[$provider]['label'];
        $saved = $r->session()->pull('ra_' . $provider . '_state');
        abort_unless(is_array($saved) && is_string($r->query('state')) && hash_equals($saved['value'], $r->query('state'))
            && now()->getTimestamp() - $saved['at'] <= 900, 403);
        if ($r->query('error') || ! is_string($r->query('code'))) {
            return redirect()->route('ra.accounting.index')->withErrors(['provider' => $label . ' sign-in was cancelled. Nothing was connected.']);
        }
        try {
            $tokens = $class::exchange($r->query('code'), route('ra.accounting.' . $provider . '.callback'));
            $businesses = $class::businessesFor($tokens['access_token'], $tokens);
        } catch (Throwable $e) {
            return redirect()->route('ra.accounting.index')->withErrors(['provider' => $label . ' sign-in did not finish. Please try again.']);
        }
        if (! $businesses) {
            $class::revoke($tokens);
            return redirect()->route('ra.accounting.index')->withErrors(['provider' => 'This ' . $label . ' login has no organisations to connect.']);
        }
        $existing = $this->connection((int) $u->ra_shop_id);
        if ($existing && $existing->status !== 'disconnected') {
            // Signing in again for the organisation already connected: replace the tokens, keep everything else.
            if ($existing->provider !== $provider || ! collect($businesses)->contains('id', $existing->organisation_id)) {
                $class::revoke($tokens);
                return redirect()->route('ra.accounting.index')->withErrors(['provider' => 'That ' . $label . ' login can\'t see ' . $existing->organisation_name . '. Nothing was changed.']);
            }
            DB::table('ra_accounting_connections')->where('id', $existing->id)->update(['credentials' => Crypt::encryptString(json_encode($tokens)), 'updated_at' => now()]);
            AccountingSync::audit((int) $u->ra_shop_id, $u->id, 'accounting.' . $provider . '_signed_in_again', ['connection' => $existing->id]);

            return redirect()->route('ra.accounting.index')->with('message', 'Signed in to ' . $label . ' again.' . ($existing->status === 'paused' ? ' Press Resume to carry on sending.' : ''));
        }
        foreach (array_keys(self::OAUTH) as $p) $r->session()->forget('ra_' . $p . '_pending');
        $r->session()->put('ra_' . $provider . '_pending', Crypt::encryptString(json_encode(['provider' => $provider, 'tokens' => $tokens,
            'businesses' => $businesses, 'at' => now()->getTimestamp(), 'user' => $u->id])));
        AccountingSync::audit((int) $u->ra_shop_id, $u->id, 'accounting.' . $provider . '_signed_in', ['businesses' => count($businesses)]);

        return redirect()->route('ra.accounting.index')->with('message', 'Signed in to ' . $label . '. Choose the organisation and type its name to confirm.');
    }

    /** A sign-in waiting for the owner to confirm the organisation, if any. */
    private function pending(Request $r): ?array
    {
        foreach (array_keys(self::OAUTH) as $provider) {
            $raw = $r->session()->get('ra_' . $provider . '_pending');
            if (! is_string($raw)) continue;
            try {
                $p = json_decode(Crypt::decryptString($raw), true);
            } catch (Throwable) {
                continue;
            }
            if (! is_array($p) || ($p['user'] ?? null) !== $r->user()?->id || now()->getTimestamp() - ($p['at'] ?? 0) > 1800 || ! self::oauthAvailable($provider)) continue;

            return $p + ['provider' => $provider];
        }

        return null;
    }

    /** The owner's account, tax and bank codes from Sage or Xero, fetched only when asked for. */
    private function codes(Request $r, ?object $conn, AccountingSync $sync): ?array
    {
        if (! ($r->boolean('codes') || $r->boolean('sage_codes')) || ! $conn || $conn->status === 'disconnected' || ! self::oauthAvailable($conn->provider)) return null;
        try {
            return $sync->provider($conn)->codes($conn->organisation_id);
        } catch (Throwable $e) {
            return ['error' => mb_substr($e->getMessage(), 0, 300)];
        }
    }
}
