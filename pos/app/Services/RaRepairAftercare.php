<?php

namespace App\Services;

use Illuminate\Support\Facades\{Crypt, DB, Mail, Schema, URL};
use Illuminate\Validation\ValidationException;

/**
 * Competitor gaps batch 3: device passcodes at intake, intake waivers and Google review requests after collection.
 * Each part is behind its own switch in config/ra_aftercare.php, off by default.
 */
class RaRepairAftercare
{
    public const KINDS = ['pin' => 'PIN', 'password' => 'Password', 'pattern' => 'Pattern', 'none' => 'No lock', 'refused' => 'Customer kept it private'];
    public const CLOSED = ['collected', 'cancelled'];

    public static function passcodesOn(): bool { return (bool) config('ra_aftercare.passcodes_enabled') && Schema::hasTable('ra_repair_device_access'); }
    public static function waiversOn(): bool { return (bool) config('ra_aftercare.waivers_enabled') && Schema::hasTable('ra_repair_waivers'); }
    /** On for every shop with RA_REVIEW_REQUESTS, or for a shop whose Repair Agent plan includes the review job. No shop given: on for anyone. */
    public static function reviewsOn(?int $shop = null): bool
    {
        return Schema::hasTable('ra_review_requests') && (config('ra_aftercare.reviews_enabled') || ($shop === null ? ShopJobs\ShopJobs::live() : ShopJobs\ShopJobs::allows($shop, 'reviews')));
    }
    public static function trustpilotOn(): bool { return self::reviewsOn() && (bool) config('ra_aftercare.trustpilot_enabled') && Schema::hasColumn('ra_review_settings', 'trustpilot_bcc'); }
    public static function anyOn(?int $shop = null): bool { return self::passcodesOn() || self::waiversOn() || self::reviewsOn($shop); }

    private static function audit(int $shop, ?int $user, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    // ---- Device passcodes ------------------------------------------------------------------------

    /** Checks the secret's shape and returns it normalised, or null when the kind has no secret. */
    public static function normaliseSecret(string $kind, ?string $secret): ?string
    {
        abort_unless(isset(self::KINDS[$kind]), 422, 'Unknown lock type.');
        $secret = trim((string) $secret);
        if (in_array($kind, ['none', 'refused'], true)) return null;
        $fail = fn (string $m) => throw ValidationException::withMessages(['secret' => $m]);
        if ($kind === 'pin' && !preg_match('/^\d{4,16}$/', $secret)) $fail('A PIN is 4 to 16 digits.');
        if ($kind === 'password' && ($secret === '' || mb_strlen($secret) > 128)) $fail('Enter the password, up to 128 characters.');
        if ($kind === 'pattern') {
            $dots = array_values(array_filter(preg_split('/[\s,\-]+/', $secret), fn ($d) => $d !== ''));
            $valid = count($dots) >= 4 && count($dots) <= 9 && count(array_unique($dots)) === count($dots)
                && collect($dots)->every(fn ($d) => preg_match('/^[1-9]$/', $d));
            if (!$valid) $fail('Enter the pattern as 4 to 9 different dots, numbered 1 to 9 from the top left, for example 1-2-3-6-9.');
            $secret = implode('-', $dots);
        }
        return $secret;
    }

    public static function savePasscode(object $repair, string $kind, ?string $secret, int $userId): void
    {
        abort_unless(self::passcodesOn(), 403);
        abort_if(in_array($repair->status, self::CLOSED, true), 409, 'This repair is closed, so no passcode can be stored.');
        $clean = self::normaliseSecret($kind, $secret);
        DB::transaction(function () use ($repair, $kind, $clean, $userId) {
            $row = DB::table('ra_repair_device_access')->where('ra_repair_id', $repair->id)->lockForUpdate()->first();
            $values = ['kind' => $kind, 'secret_encrypted' => $clean === null ? null : Crypt::encryptString($clean),
                'recorded_by' => $userId, 'wiped_at' => null, 'wipe_reason' => null, 'updated_at' => now()];
            if ($row) DB::table('ra_repair_device_access')->where('id', $row->id)->update($values);
            else DB::table('ra_repair_device_access')->insert($values + ['ra_shop_id' => $repair->ra_shop_id, 'ra_repair_id' => $repair->id, 'created_at' => now()]);
            self::audit((int) $repair->ra_shop_id, $userId, 'repair.passcode_saved', ['repair_id' => $repair->id, 'kind' => $kind]);
        });
    }

    public static function access(object $repair): ?object
    {
        return self::passcodesOn() ? DB::table('ra_repair_device_access')->where('ra_repair_id', $repair->id)->first() : null;
    }

    /** Shows the passcode to one member of staff and records who looked. */
    public static function reveal(object $repair, int $userId): ?string
    {
        abort_unless(self::passcodesOn(), 403);
        return DB::transaction(function () use ($repair, $userId) {
            $row = DB::table('ra_repair_device_access')->where('ra_repair_id', $repair->id)->lockForUpdate()->first();
            abort_unless($row && $row->secret_encrypted && !$row->wiped_at, 404, 'There is no passcode stored for this repair.');
            DB::table('ra_repair_device_access')->where('id', $row->id)->update(['views' => $row->views + 1, 'last_viewed_by' => $userId,
                'last_viewed_at' => now(), 'updated_at' => now()]);
            self::audit((int) $repair->ra_shop_id, $userId, 'repair.passcode_viewed', ['repair_id' => $repair->id]);
            return Crypt::decryptString($row->secret_encrypted);
        });
    }

    /** Deletes stored passcodes once a repair is collected or cancelled. Runs even when the switch is off. */
    public static function wipeClosed(): int
    {
        if (!Schema::hasTable('ra_repair_device_access')) return 0;
        $ids = DB::table('ra_repair_device_access as a')->join('ra_repairs as r', 'r.id', '=', 'a.ra_repair_id')
            ->whereNull('a.wiped_at')->whereIn('r.status', self::CLOSED)->pluck('a.id');
        $n = 0;
        foreach ($ids->chunk(200) as $chunk) $n += DB::table('ra_repair_device_access')->whereIn('id', $chunk)->whereNull('wiped_at')
            ->update(['secret_encrypted' => null, 'wiped_at' => now(), 'wipe_reason' => 'repair_closed', 'updated_at' => now()]);
        return $n;
    }

    public static function wipeForCustomer(int $customerId, string $reason): void
    {
        if (Schema::hasTable('ra_repair_device_access')) DB::table('ra_repair_device_access')
            ->whereIn('ra_repair_id', DB::table('ra_repairs')->where('ra_customer_id', $customerId)->select('id'))
            ->update(['secret_encrypted' => null, 'wiped_at' => now(), 'wipe_reason' => $reason, 'updated_at' => now()]);
        if (Schema::hasTable('ra_repair_waivers')) DB::table('ra_repair_waivers')->where('ra_customer_id', $customerId)
            ->update(['signed_name' => 'Erased customer', 'ip_hash' => null, 'updated_at' => now()]);
        if (Schema::hasTable('ra_review_requests')) DB::table('ra_review_requests')->where('ra_customer_id', $customerId)->where('status', 'queued')
            ->update(['status' => 'skipped', 'skip_reason' => 'customer_erased', 'updated_at' => now()]);
    }

    // ---- Waivers ---------------------------------------------------------------------------------

    public static function templates(int $shop, bool $activeOnly = false)
    {
        return DB::table('ra_waiver_templates')->where('ra_shop_id', $shop)->when($activeOnly, fn ($q) => $q->where('active', true))->orderBy('title')->get();
    }

    /** Creating or editing a template. Changing the wording starts a new version; signed copies keep their own text. */
    public static function saveTemplate(int $shop, ?int $id, array $d, int $userId): int
    {
        abort_unless(self::waiversOn(), 403);
        $values = ['title' => trim($d['title']), 'body' => trim($d['body']), 'active' => (bool) ($d['active'] ?? false),
            'required' => (bool) ($d['required'] ?? false), 'updated_by' => $userId, 'updated_at' => now()];
        if (!$id) {
            $id = DB::table('ra_waiver_templates')->insertGetId($values + ['ra_shop_id' => $shop, 'version' => 1, 'created_at' => now()]);
            self::audit($shop, $userId, 'waiver.template_created', ['template_id' => $id]);
            return $id;
        }
        $row = DB::table('ra_waiver_templates')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($row, 404);
        $changed = $row->title !== $values['title'] || $row->body !== $values['body'];
        DB::table('ra_waiver_templates')->where('id', $id)->update($values + ['version' => $row->version + ($changed ? 1 : 0)]);
        self::audit($shop, $userId, 'waiver.template_updated', ['template_id' => $id, 'new_version' => $changed]);
        return $id;
    }

    public static function waivers(object $repair)
    {
        return self::waiversOn() ? DB::table('ra_repair_waivers')->where('ra_repair_id', $repair->id)->orderBy('id')->get() : collect();
    }

    /** The customer reads the wording on the shop's screen, ticks to agree and types their name. */
    public static function accept(object $repair, int $templateId, string $signedName, int $userId, ?string $ip): int
    {
        abort_unless(self::waiversOn(), 403);
        abort_if(in_array($repair->status, self::CLOSED, true), 409, 'This repair is closed.');
        $name = trim(preg_replace('/\s+/u', ' ', $signedName));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) throw ValidationException::withMessages(['signed_name' => 'The customer types their full name to agree.']);
        $t = DB::table('ra_waiver_templates')->where('ra_shop_id', $repair->ra_shop_id)->where('id', $templateId)->where('active', true)->first();
        abort_unless($t, 404, 'That form is not available.');
        abort_if(DB::table('ra_repair_waivers')->where('ra_repair_id', $repair->id)->where('ra_waiver_template_id', $t->id)
            ->where('template_version', $t->version)->exists(), 409, 'The customer has already agreed to this form for this repair.');
        $id = DB::table('ra_repair_waivers')->insertGetId(['ra_shop_id' => $repair->ra_shop_id, 'ra_repair_id' => $repair->id,
            'ra_customer_id' => $repair->ra_customer_id, 'ra_waiver_template_id' => $t->id, 'template_version' => $t->version,
            'title' => $t->title, 'body' => $t->body, 'body_sha256' => hash('sha256', $t->body), 'signed_name' => $name,
            'accepted_at' => now(), 'recorded_by' => $userId, 'ip_hash' => $ip ? hash('sha256', $ip.config('app.key')) : null,
            'created_at' => now(), 'updated_at' => now()]);
        self::audit((int) $repair->ra_shop_id, $userId, 'repair.waiver_accepted', ['repair_id' => $repair->id, 'waiver_id' => $id, 'template_id' => $t->id]);
        return $id;
    }

    /** Required forms the customer has not agreed to yet for this repair. */
    public static function missingRequired(object $repair)
    {
        if (!self::waiversOn()) return collect();
        $done = DB::table('ra_repair_waivers')->where('ra_repair_id', $repair->id)->get()->map(fn ($w) => $w->ra_waiver_template_id.':'.$w->template_version)->all();
        return self::templates((int) $repair->ra_shop_id, true)->where('required', true)->reject(fn ($t) => in_array($t->id.':'.$t->version, $done, true))->values();
    }

    // ---- Review requests -------------------------------------------------------------------------

    public static function reviewSettings(int $shop): object
    {
        return DB::table('ra_review_settings')->where('ra_shop_id', $shop)->first()
            ?? (object) ['ra_shop_id' => $shop, 'enabled' => false, 'channel' => 'email', 'delay_hours' => 2, 'review_url' => null, 'enabled_at' => null];
    }

    public static function saveReviewSettings(int $shop, array $d, int $userId): void
    {
        abort_unless(self::reviewsOn($shop), 403);
        $url = trim((string) ($d['review_url'] ?? '')) ?: null;
        if ($url && !preg_match('#^https://[^\s/]+\.[^\s]+$#i', $url)) throw ValidationException::withMessages(['review_url' => 'Use a full https:// link.']);
        $on = (bool) ($d['enabled'] ?? false);
        $old = DB::table('ra_review_settings')->where('ra_shop_id', $shop)->first();
        $tp = [];
        if (self::trustpilotOn()) {
            $bcc = strtolower(trim((string) ($d['trustpilot_bcc'] ?? ''))) ?: null;
            if ($bcc && (!filter_var($bcc, FILTER_VALIDATE_EMAIL) || !str_ends_with($bcc, '@invite.trustpilot.com'))) {
                throw ValidationException::withMessages(['trustpilot_bcc' => 'Paste the invitation address from Trustpilot Business (it ends in @invite.trustpilot.com).']);
            }
            $tp = ['trustpilot_bcc' => $bcc];
        }
        $values = ['enabled' => $on, 'channel' => in_array($d['channel'] ?? 'email', ['email', 'sms'], true) ? $d['channel'] : 'email',
            'delay_hours' => max(0, min(72, (int) ($d['delay_hours'] ?? 2))), 'review_url' => $url, 'updated_by' => $userId, 'updated_at' => now(),
            ...$tp,
            'enabled_at' => $on ? (($old && $old->enabled && $old->enabled_at) ? $old->enabled_at : now()) : null];
        if ($old) DB::table('ra_review_settings')->where('id', $old->id)->update($values);
        else DB::table('ra_review_settings')->insert($values + ['ra_shop_id' => $shop, 'created_at' => now()]);
        self::audit($shop, $userId, 'reviews.settings_saved', ['enabled' => (bool) ($d['enabled'] ?? false)]);
    }

    /** The shop's own review link first, then the branch's Google place, then the shop website setting. */
    public static function reviewUrl(int $shop, int $branch): ?string
    {
        $own = self::reviewSettings($shop)->review_url;
        if ($own) return $own;
        if (Schema::hasColumn('ra_gbp_profiles', 'place_id')) {
            $place = DB::table('ra_gbp_profiles')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->value('place_id');
            if ($place && preg_match('/^[A-Za-z0-9_-]{10,200}$/D', $place)) return 'https://search.google.com/local/writereview?placeid='.$place;
        }
        $site = Schema::hasColumn('ra_shops', 'review_url') ? DB::table('ra_shops')->where('id', $shop)->value('review_url') : null;
        return $site && str_starts_with($site, 'https://') ? $site : null;
    }

    public static function wantsReviews(int $shop, int $customerId): bool
    {
        $pref = DB::table('ra_customer_contact_prefs')->where('ra_customer_id', $customerId)->where('ra_shop_id', $shop)->first();
        return !$pref || (bool) $pref->review_requests;
    }

    public static function setReviewPreference(int $shop, int $customerId, bool $wants, string $via, ?int $userId = null): void
    {
        DB::table('ra_customer_contact_prefs')->updateOrInsert(['ra_customer_id' => $customerId], ['ra_shop_id' => $shop,
            'review_requests' => $wants, 'changed_via' => $via, 'updated_by' => $userId, 'updated_at' => now(), 'created_at' => now()]);
        if (!$wants) DB::table('ra_review_requests')->where('ra_customer_id', $customerId)->where('status', 'queued')
            ->update(['status' => 'skipped', 'skip_reason' => 'customer_opted_out', 'updated_at' => now()]);
        self::audit($shop, $userId, 'customer.review_requests_'.($wants ? 'on' : 'off'), ['customer_id' => $customerId, 'via' => $via]);
    }

    public static function optOutUrl(int $customerId): string
    {
        return URL::temporarySignedRoute('ra.public.reviews.opt-out', now()->addDays((int) config('ra_aftercare.opt_out_link_days', 180)), ['customer' => $customerId]);
    }

    /** Queue one review request for each repair collected recently at shops that turned requests on. */
    public static function queueReviews(): int
    {
        if (!self::reviewsOn()) return 0;
        $since = now()->subDays((int) config('ra_aftercare.review_window_days', 14));
        $n = 0;
        foreach (DB::table('ra_review_settings')->where('enabled', true)->whereNotNull('enabled_at')->get() as $s) {
            if (!self::reviewsOn((int) $s->ra_shop_id)) continue;
            $on = \Carbon\Carbon::parse($s->enabled_at);
            $from = $on->greaterThan($since) ? $on : $since;
            $rows = DB::table('ra_repairs as r')
                ->join('ra_repair_events as e', fn ($j) => $j->on('e.ra_repair_id', '=', 'r.id')->where('e.new_status', 'collected'))
                ->where('r.ra_shop_id', $s->ra_shop_id)->where('r.status', 'collected')->where('e.created_at', '>=', $from)
                ->whereNotExists(fn ($q) => $q->from('ra_review_requests as q')->whereColumn('q.ra_repair_id', 'r.id'))
                ->groupBy('r.id', 'r.ra_branch_id', 'r.ra_customer_id')
                ->selectRaw('r.id, r.ra_branch_id, r.ra_customer_id, max(e.created_at) as collected_at')->limit(500)->get();
            foreach ($rows as $r) $n += DB::table('ra_review_requests')->insertOrIgnore(['ra_shop_id' => $s->ra_shop_id, 'ra_branch_id' => $r->ra_branch_id,
                'ra_repair_id' => $r->id, 'ra_customer_id' => $r->ra_customer_id, 'channel' => $s->channel, 'status' => 'queued',
                'send_after' => \Carbon\Carbon::parse($r->collected_at)->addHours((int) $s->delay_hours), 'created_at' => now(), 'updated_at' => now()]);
        }
        return $n;
    }

    /** Send queued requests that are due. Every check is repeated at send time. */
    public static function sendDue(int $limit = 50): array
    {
        $counts = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        if (!self::reviewsOn()) return $counts;
        $ids = DB::table('ra_review_requests')->where('status', 'queued')->where('send_after', '<=', now())->whereNotIn('ra_shop_id', RaPrivacyLock::lockedShops())->orderBy('id')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            // Claim the row first so two runs can never send the same request.
            if (!DB::table('ra_review_requests')->where('id', $id)->where('status', 'queued')->update(['status' => 'sending', 'updated_at' => now()])) continue;
            $q = DB::table('ra_review_requests')->where('id', $id)->first();
            $skip = fn (string $why) => DB::table('ra_review_requests')->where('id', $id)->update(['status' => 'skipped', 'skip_reason' => $why, 'updated_at' => now()]);
            $settings = self::reviewSettings((int) $q->ra_shop_id);
            $shop = DB::table('ra_shops')->where('id', $q->ra_shop_id)->where('status', 'approved')->first();
            $repair = DB::table('ra_repairs')->where('id', $q->ra_repair_id)->where('ra_shop_id', $q->ra_shop_id)->first();
            $customer = DB::table('ra_customers')->where('id', $q->ra_customer_id)->where('ra_shop_id', $q->ra_shop_id)->first();
            $url = self::reviewUrl((int) $q->ra_shop_id, (int) $q->ra_branch_id);
            $why = match (true) {
                !$settings->enabled || !$shop || !self::reviewsOn((int) $q->ra_shop_id) => 'turned_off',
                !$repair || $repair->status !== 'collected' => 'repair_not_collected',
                !$customer || $customer->erased_at => 'customer_erased',
                !self::wantsReviews((int) $q->ra_shop_id, (int) $q->ra_customer_id) => 'customer_opted_out',
                !$url => 'no_review_link',
                default => null,
            };
            if ($why) { $skip($why); $counts['skipped']++; continue; }
            $first = trim(explode(' ', trim($customer->name))[0] ?? '') ?: 'there';
            $device = trim($repair->device_brand.' '.$repair->device_model) ?: 'device';
            $own = ShopJobs\ShopJobs::allows((int) $shop->id, 'reviews') ? ShopJobs\ShopJobs::ownAddress((int) $shop->id) : null; // a shop trying it out never writes to a customer
            if ($q->channel === 'sms' && $own === null) {
                $pref = Schema::hasTable('ra_sms_preferences') ? DB::table('ra_sms_preferences')->where('ra_repair_id', $repair->id)->where('enabled', true)->first() : null;
                $to = RaSms::e164($customer->phone);
                if (!RaSms::available() || !$pref || !$to || $pref->phone_e164 !== $to) { $skip('no_sms_consent'); $counts['skipped']++; continue; }
                $body = "{$shop->name}: thanks for choosing us for your {$device} repair. If you were happy, a quick Google review would help us a lot: {$url} Reply STOP to opt out.";
                $outbox = DB::table('ra_sms_outbox')->insertGetId(['ra_shop_id' => $shop->id, 'ra_branch_id' => $repair->ra_branch_id, 'ra_repair_id' => $repair->id,
                    'ra_customer_id' => $customer->id, 'to_e164' => $to, 'body' => $body, 'segments' => RaSms::segments($body), 'status' => 'pending',
                    'created_at' => now(), 'updated_at' => now()]);
                DB::table('ra_review_requests')->where('id', $id)->update(['status' => 'sent', 'sent_at' => now(), 'ra_sms_outbox_id' => $outbox, 'updated_at' => now()]);
                $counts['sent']++;
                continue;
            }
            $to = $own ?? (string) $customer->email;
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $skip('no_email'); $counts['skipped']++; continue; }
            $text = "Hi {$first},\n\nThanks for choosing {$shop->name} for your {$device} repair. If you were happy with it, would you leave us a quick Google review? It takes a minute and helps other people find us.\n\n{$url}\n\nThank you,\n{$shop->name}\n\nYou can stop review requests from us here: ".self::optOutUrl((int) $customer->id);
            $subject = "How was your repair at {$shop->name}?";
            // Shops with the Repair Agent job use their own email template. The links always go underneath.
            if (ShopJobs\ShopJobs::allows((int) $shop->id, 'reviews')) {
                $words = ShopJobs\ShopJobs::letter((int) $shop->id, 'reviews', $repair, $customer); $subject = $words['subject'];
                $text = $words['text']."\n\nLeave a review: {$url}\n\nStop review requests from us: ".self::optOutUrl((int) $customer->id);
            }
            if ($own !== null) { $subject = 'Test: '.$subject; $text = ShopJobs\ShopJobs::TRYING."\n\n".$text; }
            try {
                $bcc = $own === null && self::trustpilotOn() ? ($settings->trustpilot_bcc ?? null) : null;
                Mail::raw($text, function ($m) use ($to, $shop, $bcc, $repair, $subject) {
                    $m->to($to)->subject($subject)->from((string) config('mail.from.address'), $shop->name);
                    // Trustpilot reads the customer and the reference from the copy and sends its own invitation.
                    if ($bcc) { $m->bcc($bcc); $m->getHeaders()->addTextHeader('X-Ra-Reference', 'RA-R'.$repair->id); }
                });
                DB::table('ra_review_requests')->where('id', $id)->update(['status' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);
                $counts['sent']++;
            } catch (\Throwable $e) {
                DB::table('ra_review_requests')->where('id', $id)->update(['status' => 'failed', 'last_error' => mb_substr($e->getMessage(), 0, 300), 'updated_at' => now()]);
                $counts['failed']++;
            }
        }
        return $counts;
    }
}
