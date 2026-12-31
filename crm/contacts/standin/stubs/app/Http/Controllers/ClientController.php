<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ClientController extends Controller
{
    public function index(Request $r)
    {
        $q = Client::query()->visibleTo($r->user())->with('owner')->withCount(['branches', 'tickets as open_tickets_count' => fn ($t) => $t->whereIn('status', ['open', 'assigned', 'waiting', 'reopened'])]);
        if ($s = trim((string) $r->query('q'))) $q->where(fn ($w) => $w->where('legal_name', 'like', "%$s%")->orWhere('trading_name', 'like', "%$s%"));
        if ($st = $r->query('status')) $q->where('status', $st);
        return view('clients.index', ['clients' => $q->orderBy('legal_name')->paginate(25)->withQueryString()]);
    }

    public function show(Request $r, Client $client)
    {
        $this->authorizeView($r->user(), $client);
        $client->load(['owner', 'staff', 'branches', 'contacts.branch', 'services.branch', 'posMappings.installation', 'posMappings.branchMappings.branch']);
        $u = $r->user();
        $tickets = $client->tickets()->visibleTo($u)->with('assignee', 'branch')->latest('id')->limit(20)->get();
        $activities = $client->activities()->with('actor')->limit(40)->get();
        return view('clients.show', compact('client', 'tickets', 'activities') + ['staff' => User::where('status', 'active')->orderBy('name')->get()]);
    }

    public function create() { return view('clients.form', ['client' => new Client(), 'staff' => User::where('status', 'active')->orderBy('name')->get()]); }

    public function store(Request $r)
    {
        $data = $this->validated($r);
        $client = DB::transaction(function () use ($data, $r) {
            $client = Client::create($data);
            foreach (array_filter(array_map('trim', explode("\n", (string) $r->input('branches')))) as $b) {
                $client->branches()->create(['name' => mb_substr($b, 0, 120)]);
            }
            Activity::create(['client_id' => $client->id, 'type' => 'client.created', 'summary' => 'Client record created', 'actor_user_id' => $r->user()->id, 'actor_label' => $r->user()->name]);
            AuditLog::record('client.created', $client, $data);
            return $client;
        });
        return redirect()->route('clients.show', $client)->with('ok', 'Client created.');
    }

    public function edit(Client $client) { return view('clients.form', ['client' => $client, 'staff' => User::where('status', 'active')->orderBy('name')->get()]); }

    public function update(Request $r, Client $client)
    {
        $data = $this->validated($r);
        $before = $client->only(array_keys($data));
        $client->update($data);
        $changes = array_filter($data, fn ($v, $k) => ($before[$k] ?? null) != $v, ARRAY_FILTER_USE_BOTH);
        if ($changes) {
            AuditLog::record('client.updated', $client, ['before' => array_intersect_key($before, $changes), 'after' => $changes]);
            Activity::create(['client_id' => $client->id, 'type' => 'client.updated', 'summary' => 'Updated: ' . implode(', ', array_keys($changes)),
                'actor_user_id' => $r->user()->id, 'actor_label' => $r->user()->name]);
        }
        return redirect()->route('clients.show', $client)->with('ok', 'Client saved.');
    }

    public function addBranch(Request $r, Client $client)
    {
        $data = $r->validate(['name' => 'required|string|max:120', 'address' => 'nullable|string|max:255', 'postcode' => 'nullable|string|max:16']);
        $b = $client->branches()->create($data);
        AuditLog::record('client.branch_added', $client, ['branch' => $b->name]);
        return back()->with('ok', 'Branch added.');
    }

    public function addContact(Request $r, Client $client)
    {
        $data = $r->validate(['name' => 'required|string|max:120', 'job_title' => 'nullable|string|max:80', 'email' => 'nullable|email|max:190',
            'phone' => 'nullable|string|max:40', 'preferred_channel' => ['nullable', Rule::in(['phone', 'email', 'whatsapp'])],
            'client_branch_id' => ['nullable', Rule::exists('client_branches', 'id')->where('client_id', $client->id)],
            'marketing_consent' => 'nullable|boolean']);
        $data['marketing_consent'] = $r->boolean('marketing_consent');
        $c = $client->contacts()->create($data);
        AuditLog::record('client.contact_added', $client, ['contact' => $c->name]);
        return back()->with('ok', 'Contact added.');
    }

    public function addService(Request $r, Client $client)
    {
        $data = $r->validate(['type' => ['required', Rule::in(config('crm.service_types'))], 'name' => 'required|string|max:150',
            'status' => ['required', Rule::in(['pending', 'active', 'paused', 'ended'])], 'starts_on' => 'nullable|date', 'renews_on' => 'nullable|date',
            'billing_cycle' => ['nullable', Rule::in(['one_off', 'monthly', 'yearly'])], 'domain' => 'nullable|string|max:190',
            'client_branch_id' => ['nullable', Rule::exists('client_branches', 'id')->where('client_id', $client->id)]]);
        $data['client_visible'] = $r->boolean('client_visible', true);
        $s = $client->services()->create($data);
        Activity::create(['client_id' => $client->id, 'subject_type' => get_class($s), 'subject_id' => $s->id, 'type' => 'service.added', 'visibility' => 'client',
            'summary' => 'Service added: ' . $s->name, 'actor_user_id' => $r->user()->id, 'actor_label' => $r->user()->name]);
        AuditLog::record('client.service_added', $client, ['service' => $s->name, 'type' => $s->type]);
        return back()->with('ok', 'Service added.');
    }

    public function assignStaff(Request $r, Client $client)
    {
        $data = $r->validate(['user_id' => ['required', Rule::exists('users', 'id')], 'responsibility' => 'required|string|max:60']);
        $client->staff()->syncWithoutDetaching([$data['user_id'] => ['responsibility' => $data['responsibility']]]);
        AuditLog::record('client.staff_assigned', $client, $data);
        return back()->with('ok', 'Staff assigned.');
    }

    public function logActivity(Request $r, Client $client, \App\Services\ClientActivityService $activities)
    {
        $this->authorizeView($r->user(), $client);
        $data = $r->validate(['channel' => ['required', Rule::in(['call', 'email', 'whatsapp', 'meeting', 'note'])], 'summary' => 'required|string|max:5000',
            'next_action' => 'nullable|string|max:190', 'next_action_due_at' => 'nullable|date']);
        $activities->log($client, $r->user(), $data);
        return back()->with('ok', 'Logged.');
    }

    private function authorizeView(User $u, Client $client): void
    {
        abort_unless(Client::query()->visibleTo($u)->whereKey($client->id)->exists(), 404);
    }

    private function validated(Request $r): array
    {
        return $r->validate(['legal_name' => 'required|string|max:190', 'trading_name' => 'nullable|string|max:190',
            'status' => ['required', Rule::in(['prospect', 'onboarding', 'active', 'paused', 'ended'])],
            'account_owner_id' => ['nullable', Rule::exists('users', 'id')], 'timezone' => 'required|timezone', 'notes' => 'nullable|string|max:5000']);
    }
}
