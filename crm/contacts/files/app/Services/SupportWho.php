<?php

namespace App\Services;

use App\Models\{Client, Contact, OtherEmail, PosLogin, User};
use Illuminate\Support\Collection;

/**
 * Who is contacting support, at which shops, and what may be discussed. When two records disagree the lower access counts, and
 * someone we don't know, or whose login was removed, is told nothing about the account.
 */
final class SupportWho
{
    private const RANK = ['none' => 0, 'staff' => 1, 'manager' => 2, 'owner' => 3];
    public const LABEL = ['owner' => 'Owner', 'manager' => 'Manager', 'staff' => 'Staff', 'none' => 'No access now'];
    public const SHORT = ['owner' => 'everything about this shop', 'manager' => 'limited help only', 'staff' => 'limited help only', 'none' => 'nothing about the account'];

    public static function on(): bool { return (bool) config('crm_people.who'); }

    private static function managersFull(): bool { return config('crm_people.managers') === 'full'; }

    public static function short(string $level): string { return $level === 'manager' && self::managersFull() ? self::SHORT['owner'] : self::SHORT[$level]; }

    /** What the CRM's own role means here. */
    private static function typed(?string $role): ?string
    {
        if (!$role) return null;
        return in_array($role, (array) config('crm_people.full_roles'), true) ? 'owner' : ($role === 'manager' ? 'manager' : 'staff');
    }

    /** The words the person on support sees. */
    private static function say(string $level, string $shop, ?int $payment): string
    {
        if ($level === 'none') return "Say nothing about the account of $shop. Ask them to speak to the shop's owner.";
        if ($level === 'owner' || ($level === 'manager' && self::managersFull())) return "You may discuss everything about $shop: errors, settings, logins, the plan and payments. Nothing about anyone else's shop.";
        return "Limited help only: errors and how to use the POS at $shop. Don't discuss payments, the plan, sales figures, other people's logins or the owner's details. For those, the owner must contact us."
            .($payment ? " They are payment contact $payment here, so what is due may be discussed." : '');
    }

    /** One line for each shop this contact belongs to. */
    private static function rows(Contact $c, ?Collection $logins = null): Collection
    {
        $client = $c->client; $typed = self::typed($c->role);
        $logins ??= PosLogins::on() ? PosLogin::with('shop')->where('contact_id', $c->id)->get() : collect();
        if ($logins->isEmpty()) {
            $level = $typed ?? 'staff';
            return collect([self::row($client, $client->displayName(), $level, $c, null, $typed ? 'From the contact\'s role here.' : 'Their role isn\'t known yet, so they are treated as staff.')]);
        }
        $several = $logins->pluck('pos_login_shop_id')->unique()->count() > 1;
        return $logins->groupBy('pos_login_shop_id')->map(function ($at) use ($client, $c, $typed, $several) {
            $l = $at->sortByDesc(fn ($l) => $l->works() ? self::RANK[$l->level] : -1)->first();
            $name = $client->displayName().($several ? ' ('.$l->shop->name.')' : '');
            if (!$l->works()) return self::row($client, $name, 'none', $c, $l, $l->removed_at ? 'Their POS login was removed on '.$l->removed_at->format('j M Y').'.' : 'Their POS login is switched off.');
            if ($typed && $typed !== $l->level) {
                $low = self::RANK[$typed] < self::RANK[$l->level] ? $typed : $l->level;
                return self::row($client, $name, $low, $c, $l, 'The contact here says '.strtolower($c->roleName()).', their POS login says '.strtolower(self::LABEL[$l->level]).'. The lower one counts until someone corrects it.');
            }
            return self::row($client, $name, $l->level, $c, $l, 'From their POS login.');
        })->values();
    }

    private static function row(?Client $client, string $shop, string $level, ?Contact $c, ?PosLogin $l, string $why): array
    {
        if ($l && $l->shop->updated_at->lt(now()->subDays(2))) $why .= ' The POS last confirmed this on '.$l->shop->updated_at->format('j M Y').', so check before relying on it.'; // it normally does every day
        return ['client' => $client, 'shop' => $shop, 'level' => $level, 'where' => $l && $level !== 'none' ? $l->where_() : null, 'why' => $why,
            'say' => self::say($level, $shop, $level !== 'none' && $level !== 'owner' ? $c?->payment_order : null)];
    }

    /** For the client page: the lowest access this contact has at any of the customer's shops, by contact id. */
    public static function forClient(Client $client, Collection $people): array
    {
        if (!self::on()) return [];
        $logins = PosLogins::on() ? PosLogin::with('shop')->whereIn('contact_id', $people->pluck('id'))->get()->groupBy('contact_id') : collect();
        $out = [];
        foreach ($people as $c) { $c->setRelation('client', $client); $out[$c->id] = self::rows($c, $logins->get($c->id, collect()))->sortBy(fn ($r) => self::RANK[$r['level']])->first(); }
        return $out;
    }

    /**
     * @return array{state:string, people:array, hidden:bool, shops:Collection, elsewhere:bool} state: known, shared (several people use it), shop (a business's own address or
     * number), hidden (at a customer this staff member can't open) or unknown
     */
    public static function find(User $staff, string $typed, ?Client $about = null): array
    {
        $typed = trim($typed); $mail = str_contains($typed, '@'); $all = $staff->can_('clients.view_all') || $staff->can_('clients.open_all');
        [$contacts, $logins, $clients] = $mail ? self::byEmail(OtherEmails::clean($typed)) : self::byPhone($typed);
        $sees = Client::query()->visibleTo($staff)->whereIn('id', $contacts->pluck('client_id')->merge($clients->pluck('id')))->pluck('id')->flip();
        $people = []; $hidden = false;
        foreach ($contacts->groupBy('person_key') as $rows) {
            $open = $rows->filter(fn ($c) => $sees->has($c->client_id)); $some = $open->count() < $rows->count(); $hidden = $hidden || $some;
            if ($open->isNotEmpty()) $people[] = ['name' => $open->first()->name, 'rows' => $open->flatMap(fn ($c) => self::rows($c))->all(), 'more' => $some];
        }
        foreach ($logins->groupBy(fn ($l) => mb_strtolower($l->name)) as $rows) { // logins that are not a contact here: shops nobody has linked yet, or a contact someone removed
            if (!$all) { $hidden = true; continue; }
            $people[] = ['name' => $rows->first()->name, 'more' => false, 'rows' => $rows->map(function ($l) {
                $client = $l->shop->client(); $name = $client?->displayName() ?? $l->shop->name;
                return $l->works() ? self::row($client, $name, $l->level, null, $l, $client ? 'From their POS login. They are not a contact here.' : 'From their POS login. This shop is not linked to a customer here yet.')
                    : self::row($client, $name, 'none', null, $l, $l->removed_at ? 'Their POS login was removed.' : 'Their POS login is switched off.');
            })->all()];
        }
        $shops = $clients->filter(fn ($c) => $sees->has($c->id))->values(); $hidden = $hidden || $shops->count() < $clients->count();
        $state = count($people) > 1 ? 'shared' : ($people ? 'known' : ($shops->isNotEmpty() ? 'shop' : ($hidden ? 'hidden' : 'unknown')));
        $here = $about && collect($people)->flatMap(fn ($p) => $p['rows'])->contains(fn ($r) => $r['client']?->id === $about->id);
        return ['state' => $state, 'people' => $people, 'hidden' => $hidden, 'shops' => $shops, 'elsewhere' => $about && $people && !$here];
    }

    /** A POS login's address counts for that login's own shop only; an address typed here counts for the person everywhere. */
    private static function byEmail(string $e): array
    {
        $contacts = Contact::with('client')->whereIn('person_key', OtherEmails::people([$e]))->get();
        $logins = !PosLogins::on() ? collect() : PosLogin::with('shop')->where(fn ($q) => $q->where('email', $e)
            ->orWhereIn('id', OtherEmail::where('owner_type', 'login')->where('email', $e)->pluck('owner_key')->map(fn ($k) => (int) $k)))->get();
        $own = Contact::with('client')->whereIn('id', $logins->pluck('contact_id')->filter())->get();
        $clients = Client::whereRaw('lower(email) = ?', [$e])->orWhereIn('id', OtherEmail::where('owner_type', 'client')->where('email', $e)->pluck('owner_key')->map(fn ($k) => (int) $k))->get();
        return [$contacts->merge($own)->unique('id')->values(), $logins->reject(fn ($l) => $own->contains('id', $l->contact_id))->values(), $clients];
    }

    private static function byPhone(string $typed): array
    {
        $end = fn ($s) => strlen($d = preg_replace('/\D/', '', (string) $s)) >= 9 ? substr($d, -9) : null; // 07… and +447… are the same number
        if (!$want = $end($typed)) return [collect(), collect(), collect()];
        return [Contact::with('client')->whereNotNull('phone')->whereNotNull('person_key')->get()->filter(fn ($c) => $end($c->phone) === $want)->values(), collect(),
            Client::whereNotNull('phone')->get()->filter(fn ($c) => $end($c->phone) === $want)->values()];
    }
}
