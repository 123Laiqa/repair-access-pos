<?php

namespace App\Http\Controllers;

use App\Services\Accounting\AccountingSync;
use App\Support\RaShopFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            'organisations' => config('ra_accounting.simulated') ? config('ra_accounting.simulated_organisations') : [],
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
        $org = collect($sync->provider((object) ['provider' => $data['provider']])->organisations())->firstWhere('id', $data['organisation_id']);
        if (! $org) throw ValidationException::withMessages(['organisation_id' => 'That organisation is not available to this login.']);
        if (trim($data['confirm_name']) !== $org['name']) throw ValidationException::withMessages(['confirm_name' => 'Type the organisation name exactly as shown to confirm it.']);
        $row = ['provider' => $data['provider'], 'status' => 'connected', 'organisation_id' => $org['id'], 'organisation_name' => $org['name'], 'organisation_confirmed_at' => now(),
            'credentials' => Crypt::encryptString(json_encode(['simulated' => true])), 'sync_from' => CarbonImmutable::today(config('app.timezone'))->toDateString(),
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
        DB::table('ra_accounting_connections')->where('id', $conn->id)->update($row + ['updated_at' => now()]);
        AccountingSync::audit((int) $u->ra_shop_id, $u->id, 'accounting.' . $data['action'], ['connection' => $conn->id]);

        return back()->with('message', ['pause' => 'Accounting export paused.', 'resume' => 'Accounting export resumed.', 'disconnect' => 'Disconnected. No new days will be sent; your history is kept.'][$data['action']]);
    }
}
