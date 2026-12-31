<?php

namespace App\Services;

use App\Models\{AuditLog, Client, Contact, OtherEmail, PosInstallation, PosLogin, PosLoginShop, PosMapping};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who has a login at each POS shop. The POS sends a shop's whole list whenever it changes, so changes and removed logins follow by themselves.
 * People are matched by email. Only what came from the POS is ever changed by the POS; anything a person typed here stays.
 * A shop chooses the emails on its own logins, so a login only ever says something about its own shop: it never changes or adds an address of a person
 * who is also at another customer.
 */
final class PosLogins
{
    public static function on(): bool { return (bool) config('crm_people.pos_logins'); }

    /** @param array{sent_at:int, shop:array, logins:array} $d checked by the controller */
    public static function receive(PosInstallation $inst, array $d): string
    {
        return DB::transaction(function () use ($inst, $d) {
            PosLoginShop::firstOrCreate(['pos_installation_id' => $inst->id, 'pos_shop_id' => $d['shop']['id']], ['name' => $d['shop']['name']]);
            $shop = PosLoginShop::where('pos_installation_id', $inst->id)->where('pos_shop_id', $d['shop']['id'])->lockForUpdate()->first();
            if ($d['sent_at'] < $shop->sent_at) return 'older';
            $shop->update(['name' => $d['shop']['name'], 'status' => $d['shop']['status'] ?? null, 'sent_at' => $d['sent_at']]);
            $client = $shop->client(); $had = $shop->logins()->get()->keyBy('pos_user_id'); $seen = [];
            foreach ($d['logins'] as $l) {
                $seen[] = (int) $l['id']; $row = $had->get((int) $l['id']) ?? new PosLogin(['pos_login_shop_id' => $shop->id, 'pos_user_id' => $l['id']]);
                $before = $row->exists ? $row->only(['name', 'email', 'level', 'active']) + ['removed' => (bool) $row->removed_at] : null;
                $row->fill(['name' => $l['name'], 'email' => OtherEmails::clean($l['email']), 'level' => $l['level'], 'active' => $l['active'], 'all_branches' => $l['all_branches'],
                    'branches' => array_values($l['branches'] ?? []), 'removed_at' => null])->save();
                self::keepEmails($row, array_diff(array_map([OtherEmails::class, 'clean'], $l['other_emails'] ?? []), [$row->email]));
                self::attach($row, $client, $before);
                self::note($client, $row, $before);
            }
            foreach ($had as $id => $row) if (!in_array($id, $seen, true) && !$row->removed_at) {
                $row->update(['removed_at' => now()]);
                if ($client) AuditLog::record('client.pos_login_removed', $client, ['login' => $row->name, 'level' => $row->level], null, 'POS');
            }
            self::tidy($shop);
            return 'saved';
        });
    }

    /** After a shop is linked to a customer: match or add its people now, not at the POS's next message. */
    public static function attachAll(PosLoginShop $shop): void
    {
        DB::transaction(function () use ($shop) {
            $client = $shop->client();
            foreach ($shop->logins()->whereNull('removed_at')->get() as $l) self::attach($l, $client, null);
        });
    }

    /** Find this login's contact, or add one. When it isn't clear, nothing is done and it waits for a person (see unsure()). */
    private static function attach(PosLogin $l, ?Client $client, ?array $before): void
    {
        $c = $l->contact_id ? Contact::find($l->contact_id) : null;
        if ($c && $c->client_id !== $client?->id) { self::detach($l, $c); $c = null; } // the shop now belongs to another customer here, or to none
        if (!$client) return;
        if ($c) { if ($before) self::follow($l, $c, $before); return; }
        if ($l->settled) return; // someone removed this contact here: it stays removed
        if (self::unsure($l, $client)->isNotEmpty()) return;
        $keys = OtherEmails::people(self::emails($l));
        if ($same = $client->contacts()->whereIn('person_key', $keys)->first() ?? self::blank($l, $client)) { self::join($l, $same); return; }
        if ($l->works()) self::make($l, $client, $keys->count() === 1 ? $keys->first() : null);
    }

    /** Is this person also a contact at another customer? */
    private static function elsewhere(Contact $c): bool { return Contact::where('person_key', $c->person_key)->where('client_id', '!=', $c->client_id)->exists(); }

    /** One contact at this customer, and at no other, with the same name and no email at all is this person. */
    private static function blank(PosLogin $l, Client $client): ?Contact
    {
        $named = self::named($l, $client);
        return $named->count() === 1 && !$named->first()->email && OtherEmails::of($named->first())->isEmpty() && !self::elsewhere($named->first()) ? $named->first() : null;
    }

    private static function named(PosLogin $l, Client $client): Collection
    {
        return $client->contacts()->get()->filter(fn ($c) => mb_strtolower(trim($c->name)) === mb_strtolower(trim($l->name)))->values();
    }

    /** Contacts this login may be, when a person has to choose: several with its email, or the same name with another email. */
    public static function unsure(PosLogin $l, ?Client $client): Collection
    {
        if (!$client || $l->contact_id || $l->settled || $l->removed_at) return collect();
        $hits = $client->contacts()->whereIn('person_key', OtherEmails::people(self::emails($l)))->get();
        if ($hits->count() === 1) return collect();
        if ($hits->count() > 1) return $hits;
        return self::blank($l, $client) ? collect() : self::named($l, $client);
    }

    /** This contact is that login. Only empty places are filled. */
    public static function join(PosLogin $l, Contact $c): void
    {
        $filled = [];
        if (!$c->role) { $c->update(['role' => $l->role()]); $filled[] = 'role'; }
        if (!$c->email && !self::elsewhere($c)) { $c->update(['email' => $l->email]); $filled[] = 'email'; }
        $l->update(['contact_id' => $c->id, 'settled' => true, 'made' => false, 'filled' => $filled]);
    }

    /** A new contact. When the CRM already knows this person at another customer, it is the same person here. */
    public static function make(PosLogin $l, Client $client, ?string $personKey = null): Contact
    {
        $from = $personKey ? Contact::where('person_key', $personKey)->first() : null;
        $c = $client->contacts()->create(($from ? $from->only(['name', 'email', 'phone', 'preferred_channel', 'person_key', 'suppressed']) : ['name' => $l->name, 'email' => $l->email])
            + ['role' => $l->role(), 'marketing_consent' => false, 'gets_small_details' => false]);
        $l->update(['contact_id' => $c->id, 'settled' => true, 'made' => true, 'filled' => $from ? ['role'] : ['name', 'email', 'role']]);
        return $c;
    }

    /** The POS changed something. It moves here only where the contact still says what the POS said before; otherwise a person typed over it and it is theirs from now on. */
    private static function follow(PosLogin $l, Contact $c, array $before): void
    {
        $filled = $l->filled ?? []; $shared = self::elsewhere($c);
        $was = ['name' => $before['name'], 'email' => $before['email'], 'role' => PosLogin::ROLES[$before['level']]]; $now = ['name' => $l->name, 'email' => $l->email, 'role' => $l->role()];
        foreach ($filled as $i => $f) {
            if ((string) $c->$f !== (string) $was[$f] || ($shared && $f !== 'role')) { unset($filled[$i]); continue; }
            if ($was[$f] === $now[$f]) continue;
            if ($f === 'role') {
                $c->update(['role' => $now['role']] + (in_array($now['role'], Contact::PAYMENT_ROLES, true) ? [] : ['payment_order' => null])); // payments never go to shop staff
            } else $c->update([$f => $now[$f]]);
        }
        if (count($filled) !== count($l->filled ?? [])) $l->update(['filled' => array_values($filled)]);
    }

    private static function detach(PosLogin $l, Contact $c): void
    {
        if (!self::dropUntouched($l, $c) && in_array('role', $l->filled ?? [], true)) $c->update(['role' => null, 'payment_order' => null]); // access that came from this login goes with it
        $l->update(['contact_id' => null, 'settled' => false, 'made' => false, 'filled' => null]);
    }

    /** Removes a contact that was added from the POS and that nobody here has added anything to. */
    private static function dropUntouched(PosLogin $l, Contact $c): bool
    {
        $same = $l->made && $c->name === $l->name && $c->email === $l->email && $c->role === $l->role() && !$c->phone && !$c->job_title && !$c->payment_order && !$c->client_branch_id
            && !$c->marketing_consent && !$c->gets_small_details && !$c->suppressed && !OtherEmail::where('owner_type', 'person')->where('owner_key', $c->person_key)->exists()
            && !PosLogin::where('contact_id', $c->id)->where('id', '!=', $l->id)->exists();
        if (!$same) return false;
        $c->delete(); OtherEmails::forget($c->person_key);
        return true;
    }

    /** Old removed logins are forgotten. One whose contact someone has worked on is kept, so that contact still shows the login has ended. */
    private static function tidy(PosLoginShop $shop): void
    {
        foreach ($shop->logins()->where('removed_at', '<', now()->subDays((int) config('crm_people.keep_removed_days', 90)))->get() as $l) {
            $c = $l->contact_id ? Contact::find($l->contact_id) : null;
            if ($c && !self::dropUntouched($l, $c)) continue;
            OtherEmail::where('owner_type', 'login')->where('owner_key', (string) $l->id)->delete(); $l->delete();
        }
    }

    public static function emails(PosLogin $l): array
    {
        return [$l->email, ...OtherEmail::where('owner_type', 'login')->where('owner_key', (string) $l->id)->pluck('email')->all()];
    }

    private static function keepEmails(PosLogin $l, array $emails): void
    {
        $emails = array_values(array_unique(array_filter($emails))); $mine = ['owner_type' => 'login', 'owner_key' => (string) $l->id];
        OtherEmail::where($mine)->whereNotIn('email', $emails)->delete();
        foreach ($emails as $e) OtherEmail::firstOrCreate($mine + ['email' => $e]);
    }

    private static function note(?Client $client, PosLogin $l, ?array $before): void
    {
        if (!$client) return;
        if (!$before || $before['removed']) AuditLog::record('client.pos_login_added', $client, ['login' => $l->name, 'level' => $l->level], null, 'POS');
        elseif ($before['level'] !== $l->level || $before['active'] !== $l->active || $before['name'] !== $l->name || $before['email'] !== $l->email)
            AuditLog::record('client.pos_login_changed', $client, ['login' => $l->name, 'level' => $l->level, 'level_before' => $before['level'], 'switched_on' => $l->active, 'email_changed' => $before['email'] !== $l->email], null, 'POS');
    }

    /** Office link between a POS shop and a customer. The shop's own services page stays shut. */
    public static function link(PosLoginShop $shop, Client $client): bool
    {
        if ($shop->client()) return false;
        PosMapping::create(['client_id' => $client->id, 'pos_installation_id' => $shop->pos_installation_id, 'pos_shop_id' => $shop->pos_shop_id, 'portal_enabled' => false]);
        AuditLog::record('client.pos_linked', $client, ['pos_shop_id' => $shop->pos_shop_id]);
        self::attachAll($shop);
        return true;
    }
}
