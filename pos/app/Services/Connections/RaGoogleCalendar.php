<?php

namespace App\Services\Connections;

use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Illuminate\Support\Str;

/**
 * Copies booked appointments (website, widget and booking API) into a branch's Google Calendar, or its Microsoft 365
 * calendar (RA_MICROSOFT_CALENDAR). Events carry the booking reference, device and the customer's first name; phone
 * numbers and emails stay in the POS. With RA_CALENDAR_TWO_WAY and the branch's "read back" ticked, the calendar is
 * read back too: other events block booking slots, and a booking moved in the calendar is flagged for staff (the
 * booking itself is never changed from the calendar).
 */
final class RaGoogleCalendar
{
    private const AUTH = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN = 'https://oauth2.googleapis.com/token';
    private const REVOKE = 'https://oauth2.googleapis.com/revoke';
    private const API = 'https://www.googleapis.com/calendar/v3/calendars/';
    private const GRAPH = 'https://graph.microsoft.com/v1.0/me/';

    public const PROVIDERS = ['google' => 'Google Calendar', 'microsoft' => 'Microsoft 365 / Outlook'];

    public static function providerOn(string $p): bool
    {
        return $p === 'microsoft' ? (bool) config('ra_google_calendar.microsoft.enabled') : (bool) config('ra_google_calendar.enabled');
    }

    public static function available(): bool
    {
        return (self::providerOn('google') || self::providerOn('microsoft')) && Schema::hasTable('ra_google_calendar_links');
    }

    public static function configured(string $p = 'google'): bool
    {
        return $p === 'microsoft'
            ? filled(config('ra_google_calendar.microsoft.client_id')) && filled(config('ra_google_calendar.microsoft.client_secret'))
            : filled(config('ra_google_calendar.client_id')) && filled(config('ra_google_calendar.client_secret'));
    }

    public static function twoWayOn(): bool
    {
        return (bool) config('ra_google_calendar.two_way') && Schema::hasTable('ra_calendar_busy');
    }

    private static function ms(string $key): mixed
    {
        return config('ra_google_calendar.microsoft.'.$key);
    }

    private static function msBase(): string
    {
        return 'https://login.microsoftonline.com/'.rawurlencode((string) (self::ms('tenant') ?: 'common')).'/oauth2/v2.0/';
    }

    /** OAuth client settings for a provider: [token url, client id, secret, extra token fields]. */
    private static function client(string $p): array
    {
        return $p === 'microsoft'
            ? [self::msBase().'token', self::ms('client_id'), self::ms('client_secret'), ['scope' => self::ms('scope')]]
            : [self::TOKEN, config('ra_google_calendar.client_id'), config('ra_google_calendar.client_secret'), []];
    }

    private static function provider(object $link): string
    {
        return ($link->provider ?? 'google') === 'microsoft' ? 'microsoft' : 'google';
    }

    /** Events collection for a link. */
    private static function eventsUrl(object $link): string
    {
        if (self::provider($link) === 'microsoft') return self::GRAPH.($link->calendar_id === 'primary' ? 'calendar' : 'calendars/'.rawurlencode($link->calendar_id)).'/events';
        return self::API.rawurlencode($link->calendar_id).'/events';
    }

    public static function redirectUri(): string
    {
        return route('ra.google-calendar.callback');
    }

    public static function authUrl(string $state, string $p = 'google'): string
    {
        if ($p === 'microsoft') {
            return self::msBase().'authorize?'.http_build_query(['client_id' => self::ms('client_id'), 'redirect_uri' => self::redirectUri(),
                'response_type' => 'code', 'response_mode' => 'query', 'scope' => self::ms('scope'), 'prompt' => 'select_account', 'state' => $state]);
        }
        return self::AUTH.'?'.http_build_query(['client_id' => config('ra_google_calendar.client_id'), 'redirect_uri' => self::redirectUri(),
            'response_type' => 'code', 'scope' => config('ra_google_calendar.scope'), 'access_type' => 'offline', 'prompt' => 'consent',
            'include_granted_scopes' => 'false', 'state' => $state]);
    }

    private static function http()
    {
        return Http::timeout((int) config('ra_google_calendar.timeout_seconds', 15))->acceptJson()->withOptions(['allow_redirects' => false]);
    }

    /** Swap the one-time code from Google for a refresh token and save it for the branch. */
    public static function connect(int $shopId, int $branchId, string $code, int $actor, string $p = 'google'): ?string
    {
        [$tokenUrl, $id, $secret, $extra] = self::client($p);
        $name = $p === 'microsoft' ? 'Microsoft' : 'Google';
        $res = self::http()->asForm()->post($tokenUrl, ['code' => $code, 'client_id' => $id,
            'client_secret' => $secret, 'redirect_uri' => self::redirectUri(), 'grant_type' => 'authorization_code'] + $extra);
        if (!$res->successful() || !$res->json('refresh_token')) return $name.' didn\'t give access. Please try Connect again.';
        $granted = array_map('strtolower', explode(' ', (string) $res->json('scope')));
        $needed = $p === 'microsoft' ? ['https://graph.microsoft.com/calendars.readwrite', 'calendars.readwrite'] : [strtolower((string) config('ra_google_calendar.scope'))];
        if (!array_intersect($needed, $granted)) return 'Calendar access wasn\'t ticked on '.$name.'\'s screen. Please try again and allow it.';
        $old = DB::table('ra_google_calendar_links')->where('ra_branch_id', $branchId)->first();
        $row = ['ra_shop_id' => $shopId,
            'refresh_token_encrypted' => Crypt::encryptString($res->json('refresh_token')), 'access_token_encrypted' => Crypt::encryptString((string) $res->json('access_token')),
            'access_expires_at' => now()->addSeconds(max(60, (int) $res->json('expires_in', 3600)) - 60), 'active' => true, 'last_error' => null,
            'connected_by' => $actor, 'updated_at' => now(), 'created_at' => now()];
        if (\Illuminate\Support\Facades\Schema::hasColumn('ra_google_calendar_links', 'provider')) {
            $row['provider'] = $p;
            if ($old && ($old->provider ?? 'google') !== $p) $row['calendar_id'] = 'primary'; // a calendar ID from the other provider means nothing here
        }
        DB::table('ra_google_calendar_links')->updateOrInsert(['ra_branch_id' => $branchId], $row);
        $link = DB::table('ra_google_calendar_links')->where('ra_branch_id', $branchId)->first();
        if (self::twoWayOn()) DB::table('ra_calendar_busy')->where('ra_google_calendar_link_id', $link->id)->delete();
        DB::table('ra_google_calendar_events')->where('ra_google_calendar_link_id', $link->id)->delete(); // new account: copy everything again
        self::audit($shopId, $actor, 'google_calendar.connected', ['branch_id' => $branchId, 'provider' => $p]);
        return null;
    }

    public static function setCalendar(int $shopId, int $branchId, string $calendarId, int $actor): ?string
    {
        $calendarId = trim($calendarId);
        $link = DB::table('ra_google_calendar_links')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)->first();
        abort_unless($link, 404);
        if (self::provider($link) === 'microsoft') {
            if ($calendarId !== 'primary' && !preg_match('/^[A-Za-z0-9_=+\/-]{20,250}$/', $calendarId)) return 'Use "primary" for the main Outlook calendar.';
        } elseif ($calendarId !== 'primary' && !preg_match('/^[A-Za-z0-9._%+\-]{1,200}@(group\.calendar\.google\.com|[A-Za-z0-9.\-]+\.[A-Za-z]{2,})$/', $calendarId)) {
            return 'Use "primary" or the Calendar ID from the calendar\'s settings in Google (it looks like an email address).';
        }
        if ($link->calendar_id !== $calendarId) {
            DB::table('ra_google_calendar_events')->where('ra_google_calendar_link_id', $link->id)->delete();
            DB::table('ra_google_calendar_links')->where('id', $link->id)->update(['calendar_id' => $calendarId, 'updated_at' => now()]);
            self::audit($shopId, $actor, 'google_calendar.calendar_changed', ['branch_id' => $branchId]);
        }
        return null;
    }

    public static function disconnect(int $shopId, int $branchId, int $actor): void
    {
        $link = DB::table('ra_google_calendar_links')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)->first();
        abort_unless($link, 404);
        if (self::provider($link) === 'google') {
            try {
                if (\App\Services\RaGoogleConnect::mayRevoke($shopId, 'calendar', $branchId)) self::http()->asForm()->post(self::REVOKE, ['token' => Crypt::decryptString($link->refresh_token_encrypted)]);
            } catch (\Throwable $e) {
                report($e); // the local copy is deleted either way
            }
        }
        DB::table('ra_google_calendar_events')->where('ra_google_calendar_link_id', $link->id)->delete();
        if (self::twoWayOn()) DB::table('ra_calendar_busy')->where('ra_google_calendar_link_id', $link->id)->delete();
        DB::table('ra_google_calendar_links')->where('id', $link->id)->delete();
        self::audit($shopId, $actor, 'google_calendar.disconnected', ['branch_id' => $branchId]);
    }

    private static function accessToken(object $link): ?string
    {
        if ($link->access_token_encrypted && $link->access_expires_at && now()->lt($link->access_expires_at)) return Crypt::decryptString($link->access_token_encrypted);
        [$tokenUrl, $id, $secret, $extra] = self::client(self::provider($link));
        $res = self::http()->asForm()->post($tokenUrl, ['client_id' => $id, 'client_secret' => $secret,
            'refresh_token' => Crypt::decryptString($link->refresh_token_encrypted), 'grant_type' => 'refresh_token'] + $extra);
        if ($res->status() === 400 && $res->json('error') === 'invalid_grant') {
            self::pause($link, (self::provider($link) === 'microsoft' ? 'Microsoft' : 'Google').' access was removed or has expired. Connect the calendar again.');
            return null;
        }
        if (!$res->successful() || !$res->json('access_token')) return null;
        // Microsoft rotates refresh tokens: keep the newest one.
        DB::table('ra_google_calendar_links')->where('id', $link->id)->update(['access_token_encrypted' => Crypt::encryptString($res->json('access_token')),
            'access_expires_at' => now()->addSeconds(max(60, (int) $res->json('expires_in', 3600)) - 60)]
            + ($res->json('refresh_token') ? ['refresh_token_encrypted' => Crypt::encryptString($res->json('refresh_token'))] : []));
        return $res->json('access_token');
    }

    private static function pause(object $link, string $why): void
    {
        DB::table('ra_google_calendar_links')->where('id', $link->id)->update(['active' => false, 'last_error' => $why, 'updated_at' => now()]);
        self::audit((int) $link->ra_shop_id, null, 'google_calendar.paused', ['branch_id' => $link->ra_branch_id]);
    }

    public static function event(object $req, int $minutes, string $p = 'google'): array
    {
        if ($p === 'microsoft') {
            $g = self::event($req, $minutes);
            $start = \Carbon\Carbon::parse($req->appointment_at)->utc();
            return ['subject' => $g['summary'], 'body' => ['contentType' => 'text', 'content' => $g['description']],
                'start' => ['dateTime' => $start->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
                'end' => ['dateTime' => $start->copy()->addMinutes($minutes)->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
                'isReminderOn' => true];
        }
        $first = trim(strtok((string) $req->customer_name, ' ') ?: '') ?: 'Customer';
        $start = \Carbon\Carbon::parse($req->appointment_at)->utc();
        return [
            'summary' => Str::limit($req->device_brand.' '.$req->device_model.' · '.$first, 120, '…'),
            'description' => 'Booking '.$req->reference.($req->status === 'pending' ? ' (not yet accepted)' : '')."\n".Str::limit(preg_replace('/\s+/', ' ', (string) $req->issue), 300, '…')
                ."\n\nCustomer contact details are in Repair Access.",
            'start' => ['dateTime' => $start->toIso8601String(), 'timeZone' => 'Europe/London'],
            'end' => ['dateTime' => $start->copy()->addMinutes($minutes)->toIso8601String(), 'timeZone' => 'Europe/London'],
            'extendedProperties' => ['private' => ['repairAccessBooking' => (string) $req->id]],
            'reminders' => ['useDefault' => true],
        ];
    }

    /** Copy new and changed bookings, and remove declined or cancelled ones. Returns counts. */
    public static function sync(?int $onlyShop = null): array
    {
        $n = ['added' => 0, 'updated' => 0, 'removed' => 0, 'unchanged' => 0, 'failed' => 0];
        if (!self::available()) return $n;
        $links = DB::table('ra_google_calendar_links as l')->join('ra_shops as s', 's.id', '=', 'l.ra_shop_id')->join('ra_branches as b', 'b.id', '=', 'l.ra_branch_id')
            ->where('s.status', 'approved')->where('b.is_active', 1)->where('l.active', true)->when($onlyShop, fn ($q) => $q->where('l.ra_shop_id', $onlyShop))
            ->get(['l.*', 'b.slot_minutes']);
        foreach ($links as $link) {
            $p = self::provider($link);
            if (!self::providerOn($p) || !self::configured($p)) continue;
            $token = self::accessToken($link);
            if (!$token) { $n['failed']++; continue; }
            $api = self::http()->withToken($token);
            $base = self::eventsUrl($link);
            $minutes = max(15, (int) ($link->slot_minutes ?: 30));
            $events = DB::table('ra_google_calendar_events')->where('ra_google_calendar_link_id', $link->id)->get()->keyBy('ra_public_repair_request_id');
            $wanted = DB::table('ra_public_repair_requests')->where('ra_shop_id', $link->ra_shop_id)->where('ra_branch_id', $link->ra_branch_id)
                ->whereIn('status', ['pending', 'accepted'])->whereNotNull('appointment_at')
                ->whereBetween('appointment_at', [now()->subDay(), now()->addDays((int) config('ra_google_calendar.days_ahead', 60))])
                ->orderBy('appointment_at')->limit((int) config('ra_google_calendar.batch', 100))->get()->keyBy('id');
            $stop = null;
            foreach ($wanted as $id => $req) {
                $body = self::event($req, $minutes, $p);
                $hash = sha1(json_encode($body));
                $have = $events[$id] ?? null;
                if ($have && $have->synced_hash === $hash) { $n['unchanged']++; continue; }
                $res = $have ? $api->patch($base.'/'.rawurlencode($have->google_event_id), $body) : $api->post($base, $body);
                if ($have && in_array($res->status(), [404, 410], true)) $res = $api->post($base, $body); // deleted in Google: add it back
                if ($res->status() === 401) DB::table('ra_google_calendar_links')->where('id', $link->id)->update(['access_expires_at' => null]); // refresh next time
                if (in_array($res->status(), [401, 403], true)) { $stop = $res->status() === 403 ? 'Google refused access to this calendar. Check the Calendar ID and that the connected account can edit it.' : null; break; }
                if (!$res->successful() || !$res->json('id')) { $n['failed']++; continue; }
                DB::table('ra_google_calendar_events')->updateOrInsert(['ra_google_calendar_link_id' => $link->id, 'ra_public_repair_request_id' => $id],
                    ['google_event_id' => $res->json('id'), 'synced_hash' => $hash, 'updated_at' => now(), 'created_at' => now()]
                    + (self::twoWayOn() ? ['calendar_start' => \Carbon\Carbon::parse($req->appointment_at)->utc(), 'moved_in_calendar_at' => null] : []));
                $have ? $n['updated']++ : $n['added']++;
            }
            if (!$stop) {
                // Declined, cancelled or moved out of the window: take it off the calendar.
                foreach ($events->keys()->diff($wanted->keys()) as $gone) {
                    $req = DB::table('ra_public_repair_requests')->where('id', $gone)->first(['status', 'appointment_at']);
                    if ($req && in_array($req->status, ['pending', 'accepted'], true) && $req->appointment_at && \Carbon\Carbon::parse($req->appointment_at)->lt(now()->subDay())) {
                        DB::table('ra_google_calendar_events')->where('id', $events[$gone]->id)->delete(); // past: leave it in the calendar as a record
                        continue;
                    }
                    $res = $api->delete($base.'/'.rawurlencode($events[$gone]->google_event_id));
                    if ($res->successful() || in_array($res->status(), [404, 410], true)) {
                        DB::table('ra_google_calendar_events')->where('id', $events[$gone]->id)->delete();
                        $n['removed']++;
                    } else $n['failed']++;
                }
            }
            if (!$stop && self::twoWayOn() && ($link->read_back ?? false)) {
                $read = self::readBack($link, $api, $base);
                $n['busy'] = ($n['busy'] ?? 0) + $read['busy'];
                $n['moved'] = ($n['moved'] ?? 0) + $read['moved'];
            }
            DB::table('ra_google_calendar_links')->where('id', $link->id)->update(['last_run_at' => now(), 'last_error' => $stop, 'updated_at' => now()]);
            if ($stop) self::pause($link, $stop);
        }
        return $n;
    }

    /** Busy times that block booking slots for a branch between two UTC times. */
    public static function busy(int $branchId, \Carbon\Carbon $from, \Carbon\Carbon $to)
    {
        if (!self::twoWayOn()) return collect();
        return DB::table('ra_calendar_busy as b')->join('ra_google_calendar_links as l', 'l.id', '=', 'b.ra_google_calendar_link_id')
            ->where('b.ra_branch_id', $branchId)->where('l.active', true)->where('l.read_back', true)
            ->where('b.starts_at', '<', $to->copy()->utc())->where('b.ends_at', '>', $from->copy()->utc())->get(['b.starts_at', 'b.ends_at']);
    }

    /** Parse a provider's event into [id, start UTC, end UTC, blocks time?]. All-day events block the whole day. */
    private static function parse(string $p, array $e): ?array
    {
        if ($p === 'microsoft') {
            if (!empty($e['isCancelled']) || in_array($e['showAs'] ?? 'busy', ['free', 'workingElsewhere'], true)) return [$e['id'] ?? '', null, null, false];
            $tz = ($e['start']['timeZone'] ?? 'UTC') === 'UTC' ? 'UTC' : ($e['start']['timeZone'] ?? 'UTC');
            try { $s = \Carbon\Carbon::parse($e['start']['dateTime'], $tz)->utc(); $en = \Carbon\Carbon::parse($e['end']['dateTime'], $tz)->utc(); } catch (\Throwable) { return null; }
            return [$e['id'] ?? '', $s, $en, true];
        }
        if (($e['status'] ?? '') === 'cancelled' || ($e['transparency'] ?? 'opaque') === 'transparent') return [$e['id'] ?? '', null, null, false];
        try {
            if (isset($e['start']['dateTime'])) { $s = \Carbon\Carbon::parse($e['start']['dateTime'])->utc(); $en = \Carbon\Carbon::parse($e['end']['dateTime'])->utc(); }
            else { $s = \Carbon\Carbon::parse($e['start']['date'], 'Europe/London')->startOfDay()->utc(); $en = \Carbon\Carbon::parse($e['end']['date'], 'Europe/London')->startOfDay()->utc(); }
        } catch (\Throwable) { return null; }
        return [$e['id'] ?? '', $s, $en, true];
    }

    /** Read the calendar back: store other events as busy blocks, and flag our bookings that were moved there. */
    private static function readBack(object $link, $api, string $base): array
    {
        $p = self::provider($link);
        $from = now()->startOfDay()->utc();
        $to = now()->addDays((int) config('ra_google_calendar.days_ahead', 60))->utc();
        $res = $p === 'microsoft'
            ? $api->withHeaders(['Prefer' => 'outlook.timezone="UTC"'])->get(self::GRAPH.($link->calendar_id === 'primary' ? 'calendar' : 'calendars/'.rawurlencode($link->calendar_id)).'/calendarView',
                ['startDateTime' => $from->format('Y-m-d\TH:i:s\Z'), 'endDateTime' => $to->format('Y-m-d\TH:i:s\Z'), '$top' => 250, '$select' => 'id,start,end,showAs,isCancelled'])
            : $api->get($base, ['timeMin' => $from->toIso8601ZuluString(), 'timeMax' => $to->toIso8601ZuluString(), 'singleEvents' => 'true', 'maxResults' => 250,
                'fields' => 'items(id,status,start,end,transparency)']);
        if (!$res->successful()) return ['busy' => 0, 'moved' => 0];
        $ours = DB::table('ra_google_calendar_events as e')->join('ra_public_repair_requests as r', 'r.id', '=', 'e.ra_public_repair_request_id')
            ->where('e.ra_google_calendar_link_id', $link->id)->get(['e.id', 'e.google_event_id', 'r.appointment_at'])->keyBy('google_event_id');
        $seen = [];
        $moved = 0;
        foreach ((array) ($p === 'microsoft' ? $res->json('value') : $res->json('items')) as $e) {
            $parsed = is_array($e) ? self::parse($p, $e) : null;
            if (!$parsed || $parsed[0] === '') continue;
            [$id, $start, $end, $blocks] = $parsed;
            if (isset($ours[$id])) {
                if ($start && !$start->equalTo(\Carbon\Carbon::parse($ours[$id]->appointment_at, 'UTC'))) {
                    $moved += DB::table('ra_google_calendar_events')->where('id', $ours[$id]->id)->whereNull('moved_in_calendar_at')
                        ->update(['calendar_start' => $start, 'moved_in_calendar_at' => now()]);
                }
                continue;
            }
            if (!$blocks || !$start || !$end || $end->lte($start)) continue;
            $seen[] = mb_substr($id, 0, 255);
            DB::table('ra_calendar_busy')->updateOrInsert(['ra_google_calendar_link_id' => $link->id, 'external_id' => mb_substr($id, 0, 255)],
                ['ra_shop_id' => $link->ra_shop_id, 'ra_branch_id' => $link->ra_branch_id, 'starts_at' => $start, 'ends_at' => $end, 'updated_at' => now(), 'created_at' => now()]);
        }
        DB::table('ra_calendar_busy')->where('ra_google_calendar_link_id', $link->id)->whereNotIn('external_id', $seen ?: [''])->delete();
        DB::table('ra_google_calendar_links')->where('id', $link->id)->update(['read_at' => now()]);
        return ['busy' => count($seen), 'moved' => $moved];
    }

    private static function audit(int $shopId, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $actor, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
