<?php

namespace App\Services;

use App\Models\{Client, Contact, OtherEmail};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Further email addresses of a person (the same at every shop they belong to) or a business. The main one stays on the contact or client itself. */
final class OtherEmails
{
    public static function on(): bool { return (bool) config('crm_people.emails'); }

    public static function clean(?string $email): string { return mb_strtolower(trim((string) $email)); }

    /** @return array{0:string,1:string} */
    public static function owner(Contact|Client $who): array { return $who instanceof Contact ? ['person', (string) $who->person_key] : ['client', (string) $who->id]; }

    public static function of(Contact|Client $who): Collection
    {
        [$type, $key] = self::owner($who);
        return OtherEmail::where('owner_type', $type)->where('owner_key', $key)->orderBy('id')->get()->reject(fn ($o) => $o->email === self::clean($who->email))->values();
    }

    /** Every contact of the same person, or the one client. */
    private static function rows(Contact|Client $who) { return $who instanceof Contact ? Contact::where('person_key', $who->person_key) : Client::whereKey($who->id); }

    public static function add(Contact|Client $who, string $email): void
    {
        $email = self::clean($email); [$type, $key] = self::owner($who);
        if ($email === self::clean($who->email)) return;
        if (!$who->email) { self::rows($who)->update(['email' => $email]); return; } // the first address is the main one
        OtherEmail::firstOrCreate(['owner_type' => $type, 'owner_key' => $key, 'email' => $email]);
    }

    /** The main address and this one change places. */
    public static function makeMain(Contact|Client $who, OtherEmail $o): void
    {
        DB::transaction(function () use ($who, $o) {
            $old = self::clean($who->email); [$type, $key] = self::owner($who);
            self::rows($who)->update(['email' => $o->email]);
            $o->delete();
            if ($old !== '' && $old !== $o->email) OtherEmail::firstOrCreate(['owner_type' => $type, 'owner_key' => $key, 'email' => $old]);
        });
    }

    /** person_keys of everyone who has this address, as main or further. */
    public static function people(array $emails): Collection
    {
        $emails = array_values(array_filter(array_unique(array_map([self::class, 'clean'], $emails))));
        if (!$emails) return collect();
        return Contact::whereIn(DB::raw('lower(email)'), $emails)->whereNotNull('person_key')->pluck('person_key')
            ->merge(OtherEmail::where('owner_type', 'person')->whereIn('email', $emails)->pluck('owner_key'))->unique()->values();
    }

    /** When a person is no longer a contact anywhere, their further addresses go too. */
    public static function forget(string $personKey): void
    {
        if (!Contact::where('person_key', $personKey)->exists()) OtherEmail::where('owner_type', 'person')->where('owner_key', $personKey)->delete();
    }
}
