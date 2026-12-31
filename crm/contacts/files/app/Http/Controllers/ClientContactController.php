<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** People at a client: their role, what to contact them about, and the same person at several shops. */
class ClientContactController extends Controller
{
    public function store(Request $r, Client $client)
    {
        $d = $this->read($r, $client);
        $from = null;
        if ($r->filled('same_as')) {
            // Someone already at another shop. Their name, email and phone come with them.
            $from = Contact::whereIn('client_id', Client::query()->visibleTo($r->user())->select('id'))->findOrFail((int) $r->input('same_as'));
            if ($client->contacts()->where('person_key', $from->person_key)->exists()) throw ValidationException::withMessages(['same_as' => $from->name.' is already a contact here.']);
        }
        $c = DB::transaction(function () use ($client, $d, $from) {
            $this->makeRoom($client, $d['payment_order']);
            return $client->contacts()->create(($from ? $from->only(['name', 'email', 'phone', 'preferred_channel', 'person_key', 'suppressed']) : []) + $d);
        });
        AuditLog::record('client.contact_added', $client, ['contact' => $c->name, 'role' => $c->role, 'payment_order' => $c->payment_order]);
        return back()->with('ok', $c->name.' added.');
    }

    public function update(Request $r, Client $client, Contact $contact)
    {
        abort_unless($contact->client_id === $client->id, 404);
        $d = $this->read($r, $client);
        DB::transaction(function () use ($client, $contact, $d) {
            $this->makeRoom($client, $d['payment_order'], $contact->id);
            $contact->update($d);
            // Their own details are the same at every shop; role, payments and tips are set shop by shop.
            Contact::where('person_key', $contact->person_key)->where('id', '!=', $contact->id)->update(collect($d)->only(['name', 'email', 'phone', 'preferred_channel'])->all());
        });
        AuditLog::record('client.contact_changed', $client, ['contact' => $contact->name, 'role' => $contact->role, 'payment_order' => $contact->payment_order]);
        return back()->with('ok', $contact->name.' saved.');
    }

    public function destroy(Client $client, Contact $contact)
    {
        abort_unless($contact->client_id === $client->id, 404);
        AuditLog::record('client.contact_removed', $client, ['contact' => $contact->name]);
        $contact->delete(); \App\Services\OtherEmails::forget((string) $contact->person_key);
        return back()->with('ok', $contact->name.' is no longer a contact for this client.');
    }

    /** Only one person can be first, second or third. The one who had the place loses it. */
    private function makeRoom(Client $client, ?int $place, ?int $except = null): void
    {
        if ($place) $client->contacts()->where('payment_order', $place)->when($except, fn ($q) => $q->where('id', '!=', $except))->update(['payment_order' => null]);
    }

    private function read(Request $r, Client $client): array
    {
        $d = $r->validate(['name' => [$r->filled('same_as') ? 'nullable' : 'required', 'string', 'max:120'], 'role' => ['nullable', Rule::in(array_keys(Contact::ROLES))],
            'email' => 'nullable|email|max:190', 'phone' => 'nullable|string|max:40', 'preferred_channel' => ['nullable', Rule::in(['phone', 'email', 'whatsapp'])],
            'client_branch_id' => ['nullable', Rule::exists('client_branches', 'id')->where('client_id', $client->id)], 'payment_order' => 'nullable|integer|between:1,3']);
        $d += ['role' => null, 'email' => null, 'phone' => null, 'preferred_channel' => null, 'client_branch_id' => null, 'payment_order' => null];
        $d['payment_order'] = $d['payment_order'] === null ? null : (int) $d['payment_order'];
        if ($d['payment_order'] && !in_array($d['role'], Contact::PAYMENT_ROLES, true)) throw ValidationException::withMessages(['payment_order' => 'Payments go to an owner, director or manager only.']);
        $d['marketing_consent'] = $r->boolean('marketing_consent'); $d['gets_small_details'] = $r->boolean('gets_small_details');
        return $d;
    }
}
