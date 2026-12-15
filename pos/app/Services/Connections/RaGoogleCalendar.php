<?php

namespace App\Services\Connections;

use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Illuminate\Support\Str;

/**
 * Copies booked appointments (website, widget and booking API) into a branch's Google Calendar.
 * One way only: changes made in Google are not read back. Events carry the booking reference, device and the
 * customer's first name; phone numbers and emails stay in the POS.
 */
final class RaGoogleCalendar
{
    private const AUTH = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN = 'https://oauth2.googleapis.com/token';
    private const REVOKE = 'https://oauth2.googleapis.com/revoke';
    private const API = 'https://www.googleapis.com/calendar/v3/calendars/';

    public static function available(): bool
    {
        return (bool) config('ra_google_calendar.enabled') && Schema::hasTable('ra_google_calendar_links');
    }

    public static function configured(): bool
    {
        return filled(config('ra_google_calendar.client_id')) && filled(config('ra_google_calendar.client_secret'));
    }

    public static function redirectUri(): string
    {
        return route('ra.google-calendar.callback');
    }

    public static function authUrl(string $state): string
    {
        return self::AUTH.'?'.http_build_query(['client_id' => config('ra_google_calendar.client_id'), 'redirect_uri' => self::redirectUri(),
            'response_type' => 'code', 'scope' => config('ra_google_calendar.scope'), 'access_type' => 'offline', 'prompt' => 'consent',
            'include_granted_scopes' => 'false', 'state' => $state]);
    }

    private static function http()
    {
        return Http::timeout((int) config('ra_google_calendar.timeout_seconds', 15))->acceptJson()->withOptions(['allow_redirects' => false]);
    }

    /** Swap the one-time code from Google for a refresh token and save it for the branch. */
    public static function connect(int $shopId, int $branchId, string $code, int $actor): ?string
    {
        $res = self::http()->asForm()->post(self::TOKEN, ['code' => $code, 'client_id' => config('ra_google_calendar.client_id'),
            'client_secret' => config('ra_google_calendar.client_secret'), 'redirect_uri' => self::redirectUri(), 'grant_type' => 'authorization_code']);
        if (!$res->successful() || !$res->json('refresh_token')) return 'Google didn\'t give access. Please try Connect again.';
        if (!in_array(config('ra_google_calendar.scope'), explode(' ', (string) $res->json('scope')), true)) return 'Calendar access wasn\'t ticked on Google\'s screen. Please try again and allow it.';
        DB::table('ra_google_calendar_links')->updateOrInsert(['ra_branch_id' => $branchId], ['ra_shop_id' => $shopId,
            'refresh_token_encrypted' => Crypt::encryptString($res->json('refresh_token')), 'access_token_encrypted' => Crypt::encryptString((string) $res->json('access_token')),
            'access_expires_at' => now()->addSeconds(max(60, (int) $res->json('expires_in', 3600)) - 60), 'active' => true, 'last_error' => null,
            'connected_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        $link = DB::table('ra_google_calendar_links')->where('ra_branch_id', $branchId)->first();
        DB::table('ra_google_calendar_events')->where('ra_google_calendar_link_id', $link->id)->delete(); // new account: copy everything again
        self::audit($shopId, $actor, 'google_calendar.connected', ['branch_id' => $branchId]);
        return null;
    }

    public static function setCalendar(int $shopId, int $branchId, string $calendarId, int $actor): ?string
    {
        $calendarId = trim($calendarId);
        if ($calendarId !== 'primary' && !preg_match('/^[A-Za-z0-9._%+\-]{1,200}@(group\.calendar\.google\.com|[A-Za-z0-9.\-]+\.[A-Za-z]{2,})$/', $calendarId)) {
            return 'Use "primary" or the Calendar ID from the calendar\'s settings in Google (it looks like an email address).';
        }
        $link = DB::table('ra_google_calendar_links')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)->first();
        abort_unless($link, 404);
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
        try {
            self::http()->asForm()->post(self::REVOKE, ['token' => Crypt::decryptString($link->refresh_token_encrypted)]);
        } catch (\Throwable $e) {
            report($e); // the local copy is deleted either way
        }
        DB::table('ra_google_calendar_events')->where('ra_google_calendar_link_id', $link->id)->delete();
        DB::table('ra_google_calendar_links')->where('id', $link->id)->delete();
        self::audit($shopId, $actor, 'google_calendar.disconnected', ['branch_id' => $branchId]);
    }

    private static function accessToken(object $link): ?string
    {
        if ($link->access_token_encrypted && $link->access_expires_at && now()->lt($link->access_expires_at)) return Crypt::decryptString($link->access_token_encrypted);
        $res = self::http()->asForm()->post(self::TOKEN, ['client_id' => config('ra_google_calendar.client_id'), 'client_secret' => config('ra_google_calendar.client_secret'),
            'refresh_token' => Crypt::decryptString($link->refresh_token_encrypted), 'grant_type' => 'refresh_token']);
        if ($res->status() === 400 && $res->json('error') === 'invalid_grant') {
            self::pause($link, 'Google access was removed or has expired. Connect the calendar again.');
            return null;
        }
        if (!$res->successful() || !$res->json('access_token')) return null;
        DB::table('ra_google_calendar_links')->where('id', $link->id)->update(['access_token_encrypted' => Crypt::encryptString($res->json('access_token')),
            'access_expires_at' => now()->addSeconds(max(60, (int) $res->json('expires_in', 3600)) - 60)]);
        return $res->json('access_token');
    }

    private static function pause(object $link, string $why): void
    {
        DB::table('ra_google_calendar_links')->where('id', $link->id)->update(['active' => false, 'last_error' => $why, 'updated_at' => now()]);
        self::audit((int) $link->ra_shop_id, null, 'google_calendar.paused', ['branch_id' => $link->ra_branch_id]);
    }

    public static function event(object $req, int $minutes): array
    {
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
        if (!self::available() || !self::configured()) return $n;
        $links = DB::table('ra_google_calendar_links as l')->join('ra_shops as s', 's.id', '=', 'l.ra_shop_id')->join('ra_branches as b', 'b.id', '=', 'l.ra_branch_id')
            ->where('s.status', 'approved')->where('b.is_active', 1)->where('l.active', true)->when($onlyShop, fn ($q) => $q->where('l.ra_shop_id', $onlyShop))
            ->get(['l.*', 'b.slot_minutes']);
        foreach ($links as $link) {
            $token = self::accessToken($link);
            if (!$token) { $n['failed']++; continue; }
            $api = self::http()->withToken($token);
            $base = self::API.rawurlencode($link->calendar_id).'/events';
            $minutes = max(15, (int) ($link->slot_minutes ?: 30));
            $events = DB::table('ra_google_calendar_events')->where('ra_google_calendar_link_id', $link->id)->get()->keyBy('ra_public_repair_request_id');
            $wanted = DB::table('ra_public_repair_requests')->where('ra_shop_id', $link->ra_shop_id)->where('ra_branch_id', $link->ra_branch_id)
                ->whereIn('status', ['pending', 'accepted'])->whereNotNull('appointment_at')
                ->whereBetween('appointment_at', [now()->subDay(), now()->addDays((int) config('ra_google_calendar.days_ahead', 60))])
                ->orderBy('appointment_at')->limit((int) config('ra_google_calendar.batch', 100))->get()->keyBy('id');
            $stop = null;
            foreach ($wanted as $id => $req) {
                $body = self::event($req, $minutes);
                $hash = sha1(json_encode($body));
                $have = $events[$id] ?? null;
                if ($have && $have->synced_hash === $hash) { $n['unchanged']++; continue; }
                $res = $have ? $api->patch($base.'/'.rawurlencode($have->google_event_id), $body) : $api->post($base, $body);
                if ($have && in_array($res->status(), [404, 410], true)) $res = $api->post($base, $body); // deleted in Google: add it back
                if ($res->status() === 401) DB::table('ra_google_calendar_links')->where('id', $link->id)->update(['access_expires_at' => null]); // refresh next time
                if (in_array($res->status(), [401, 403], true)) { $stop = $res->status() === 403 ? 'Google refused access to this calendar. Check the Calendar ID and that the connected account can edit it.' : null; break; }
                if (!$res->successful() || !$res->json('id')) { $n['failed']++; continue; }
                DB::table('ra_google_calendar_events')->updateOrInsert(['ra_google_calendar_link_id' => $link->id, 'ra_public_repair_request_id' => $id],
                    ['google_event_id' => $res->json('id'), 'synced_hash' => $hash, 'updated_at' => now(), 'created_at' => now()]);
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
            DB::table('ra_google_calendar_links')->where('id', $link->id)->update(['last_run_at' => now(), 'last_error' => $stop, 'updated_at' => now()]);
            if ($stop) self::pause($link, $stop);
        }
        return $n;
    }

    private static function audit(int $shopId, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $actor, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
