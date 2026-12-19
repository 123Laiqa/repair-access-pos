<?php

namespace App\Services;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\Trial\SimulatedTrialGateway;
use App\Services\Trial\StripeTrialGateway;
use App\Services\Trial\TrialPaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Free trial: details -> email verification -> saved test payment method -> exactly one
 * approved shop with its owner and a main branch, then the owner lands in POS on the
 * platform address. Every step can be resumed; repeated provider events and repeated
 * returns never create a second shop (the signup row is locked and ra_shop_id is unique).
 */
final class RaTrialSignup
{
    public const SLUG_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{1,38}[a-z0-9])$/';

    public static function enabled(): bool
    {
        return (bool) config('ra_trial.enabled') && Schema::hasTable('ra_trial_signups');
    }

    /** One month free, then monthly. Dates are calendar dates in the UK. */
    public static function firstChargeOn(?CarbonImmutable $from = null): CarbonImmutable
    {
        $from ??= CarbonImmutable::now('Europe/London');
        if (self::advance()) return RaSubscriptions::dates($from)['first_collect'];   // day 8, in advance for days 31–60
        return $from->startOfDay()->addMonthsNoOverflow((int) config('ra_trial.free_months', 1));
    }

    /** New direct shops use the 30-day trial with an advance payment (brief 14 Dec, 03:39). */
    public static function advance(): bool
    {
        return config('ra_trial.schedule') === RaSubscriptions::SCHEDULE && RaSubscriptions::available();
    }

    /** Dates shown before signup for a shop starting on $from (advance schedule). */
    public static function advanceDates(?CarbonImmutable $from = null): array
    {
        return RaSubscriptions::dates($from ?? CarbonImmutable::now('Europe/London'));
    }

    public static function normaliseSlug(string $value): string
    {
        return Str::lower(trim($value));
    }

    public static function slugProblem(string $slug): ?string
    {
        if (!preg_match(self::SLUG_PATTERN, $slug) || str_contains($slug, '--')) {
            return 'Use 3 to 40 lowercase letters, numbers and single hyphens, starting and ending with a letter or number.';
        }
        if (in_array($slug, config('ra_trial.reserved_slugs', []), true)) return 'That address is reserved. Please choose another.';
        $taken = DB::table('ra_shops')->where('slug', $slug)->exists()
            || DB::table('ra_trial_signups')->where('slug', $slug)->where('status', '!=', 'provisioned')
                ->where('created_at', '>', now()->subHours((int) config('ra_trial.token_ttl_hours', 48)))->exists();
        return $taken ? 'That address is already taken. Please choose another.' : null;
    }

    public function gateway(): TrialPaymentGateway
    {
        $billing = app(RaPlatformBilling::class);
        $choice = (string) config('ra_trial.gateway', 'auto');
        if (in_array($choice, ['stripe', 'stripe_test'], true) || ($choice === 'auto' && StripeTrialGateway::available($billing))) {
            return new StripeTrialGateway($billing);
        }
        return new SimulatedTrialGateway();
    }

    /**
     * Step 1. Creates (or refreshes, for the same email) a pending signup and sends the verification link.
     * @return array{signup:object,verify_url:string}
     */
    public function start(array $d): array
    {
        $email = Str::lower(trim($d['email']));
        if (User::whereRaw('lower(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => 'This email already has a Repair Access account. Please sign in instead.']);
        }
        $slug = self::normaliseSlug($d['slug']);
        $existing = DB::table('ra_trial_signups')->whereRaw('lower(email) = ?', [$email])->where('status', '!=', 'provisioned')->orderByDesc('id')->first();
        $slugTakenByOther = $existing && $existing->slug === $slug ? null : self::slugProblem($slug);
        if ($slugTakenByOther) throw ValidationException::withMessages(['slug' => $slugTakenByOther]);

        $token = Str::random(48);
        $row = [
            'email' => $email, 'owner_name' => trim($d['owner_name']), 'phone' => $d['phone'] ?? null,
            'shop_name' => trim($d['shop_name']), 'business_mode' => $d['business_mode'], 'slug' => $slug,
            'password_hash' => Hash::make($d['password']),
            'verify_token_hash' => hash('sha256', $token), 'verify_expires_at' => now()->addHours((int) config('ra_trial.token_ttl_hours', 48)),
            'terms_version' => (string) (self::advance() ? config('ra_trial.terms_version_advance', config('ra_trial.terms_version')) : config('ra_trial.terms_version')),
            'terms_accepted_at' => now(),
            'monthly_pence' => (int) config('ra_trial.monthly_pence', 2000), 'updated_at' => now(),
        ];
        if (Schema::hasColumn('ra_trial_signups', 'trade_focus')) {
            $row['trade_focus'] = $d['business_mode'] !== 'retail' && in_array($d['trade_focus'] ?? null, ['parts', 'devices'], true) ? $d['trade_focus'] : null;
        }
        if (Schema::hasColumn('ra_trial_signups', 'company_number')) {
            $row += ['company_number' => ($d['company_number'] ?? null) ?: null, 'business_postcode' => ($d['postcode'] ?? null) ?: null];
        }
        if (Schema::hasColumn('ra_trial_signups', 'domain')) {
            $row['domain'] = RaHostingAutoSetup::normaliseDomain($d['domain'] ?? null);
            // 17 Dec review: a domain an existing shop already uses must not create a second shop.
            if ($row['domain'] && \App\Support\RaShopDomains::shopFor($row['domain']) !== null) {
                throw ValidationException::withMessages(['domain' => 'This domain is already set up on Repair Access. Please sign in to that shop instead.']);
            }
        }
        if (Schema::hasColumn('ra_trial_signups', 'domain_choice')) {
            $row['domain_choice'] = ($d['domain_choice'] ?? null) === 'new' && \App\Services\Domains\RaEnom::signupOpen() ? 'new' : 'existing';
        }
        if ($existing) {
            // A restarted signup keeps its id but its earlier verification and payment steps no longer count.
            DB::table('ra_trial_signups')->where('id', $existing->id)->update($row + ['status' => 'pending_verification',
                'email_verified_at' => null, 'payment_ref' => null, 'payment_method_ref' => null, 'payment_method_label' => null,
                'payment_confirmed_at' => null, 'payment_gateway' => null]
                + (Schema::hasColumn('ra_trial_signups', 'accepted_terms') ? ['accepted_terms' => null] : []));
            $id = $existing->id;
        } else {
            $id = DB::table('ra_trial_signups')->insertGetId($row + ['public_id' => (string) Str::uuid(), 'status' => 'pending_verification', 'created_at' => now()]);
        }
        $signup = DB::table('ra_trial_signups')->find($id);
        $url = route('ra.trial.verify', ['token' => $token]);
        $this->mail($signup->email, 'Confirm your email to start your Repair Access trial',
            "Hello {$signup->owner_name},\n\nConfirm your email to continue setting up {$signup->shop_name} on Repair Access:\n{$url}\n\n"
            ."This link works for ".config('ra_trial.token_ttl_hours')." hours. If you did not ask for this, ignore this email.\n");
        $this->audit(null, null, 'trial.started', ['signup' => $signup->public_id]);
        return ['signup' => $signup, 'verify_url' => $url];
    }

    /** Step 2. The link proves the email; it can be opened again until the shop exists. */
    public function verify(string $token): ?object
    {
        $signup = DB::table('ra_trial_signups')->where('verify_token_hash', hash('sha256', $token))->first();
        if (!$signup || $signup->status === 'provisioned') return $signup ?: null;
        if ($signup->verify_expires_at && now()->greaterThan($signup->verify_expires_at)) return null;
        if ($signup->status === 'pending_verification') {
            DB::table('ra_trial_signups')->where('id', $signup->id)->update(['status' => 'verified', 'email_verified_at' => now(), 'updated_at' => now()]);
            $this->audit(null, null, 'trial.email_verified', ['signup' => $signup->public_id]);
        }
        return DB::table('ra_trial_signups')->find($signup->id);
    }

    /**
     * Step 3. Send the owner to the provider to add a payment method (no charge).
     * $quotedStart is the start date the payment page showed. If the day has moved on since, the owner is asked to look
     * at the new dates again instead of being held to dates they never saw. The accepted terms are stored as a snapshot.
     */
    public function startPayment(object $signup, string $returnUrl, string $cancelUrl, ?string $quotedStart = null): string
    {
        if (!in_array($signup->status, ['verified', 'payment_ready'], true)) {
            throw ValidationException::withMessages(['payment' => 'Confirm your email first.']);
        }
        $today = CarbonImmutable::now('Europe/London')->startOfDay();
        if (self::advance() && $quotedStart !== null && $quotedStart !== $today->toDateString()) {
            throw ValidationException::withMessages(['charge_terms' => 'The trial dates have moved on by a day since this page was opened. Please check the new dates and confirm again.']);
        }
        $set = ['first_charge_on' => self::firstChargeOn($today)->toDateString()];
        if (self::advance() && Schema::hasColumn('ra_trial_signups', 'accepted_terms')) {
            $set['accepted_terms'] = json_encode(RaSubscriptions::snapshot($today, (int) $signup->monthly_pence), JSON_UNESCAPED_UNICODE);
        }
        $gateway = $this->gateway();
        $out = $gateway->start($signup, $returnUrl, $cancelUrl);
        DB::table('ra_trial_signups')->where('id', $signup->id)->update($set + ['payment_gateway' => $gateway->name(), 'payment_ref' => $out['ref'], 'updated_at' => now()]);
        if (isset($set['accepted_terms'])) $this->audit(null, null, 'trial.terms_accepted', ['signup' => $signup->public_id, 'version' => RaSubscriptions::accepted((object) $set)['version'] ?? null]);
        return $out['url'];
    }

    /** Simulated card form: only the documented test number is accepted. */
    public function completeSimulatedCard(object $signup, string $ref, string $number): void
    {
        if ($signup->payment_gateway !== 'simulated' || $signup->payment_ref !== $ref) {
            throw ValidationException::withMessages(['card' => 'This payment step has expired. Please start it again.']);
        }
        if (preg_replace('/\D/', '', $number) !== SimulatedTrialGateway::TEST_CARD) {
            throw ValidationException::withMessages(['card' => 'Use the test card 4242 4242 4242 4242. Real cards are not accepted here.']);
        }
        DB::table('ra_trial_events')->insertOrIgnore(['ra_trial_signup_id' => $signup->id, 'event_key' => 'simcard:'.$ref, 'type' => 'simulated_card', 'created_at' => now()]);
    }

    /**
     * Step 4. Confirm with the provider, then create the shop. Safe to call any number of
     * times, from the return page or a webhook: the result is always the same single shop.
     */
    public function confirmAndProvision(string $publicId, string $ref): ?object
    {
        $signup = DB::table('ra_trial_signups')->where('public_id', $publicId)->first();
        if (!$signup) return null;
        if ($signup->status === 'provisioned') return $signup;
        if (!in_array($signup->status, ['verified', 'payment_ready'], true) || !$signup->payment_gateway) return null;

        if ($signup->status !== 'payment_ready') {
            $gateway = str_starts_with((string) $signup->payment_gateway, 'stripe_') ? new StripeTrialGateway(app(RaPlatformBilling::class)) : new SimulatedTrialGateway();
            $result = $gateway->confirm($signup, $ref);
            if (!$result) return null;
            DB::transaction(function () use ($signup, $result) {
                $first = DB::table('ra_trial_events')->insertOrIgnore(['ra_trial_signup_id' => $signup->id, 'event_key' => $result['event'], 'type' => 'payment_method_saved', 'created_at' => now()]);
                DB::table('ra_trial_signups')->where('id', $signup->id)->whereIn('status', ['verified'])->update([
                    'status' => 'payment_ready', 'payment_method_ref' => $result['method'], 'payment_method_label' => $result['label'],
                    'payment_customer_ref' => $result['customer'] ?? null,
                    'payment_confirmed_at' => now(), 'updated_at' => now()]);
                if ($first) $this->audit(null, null, 'trial.payment_method_saved', ['signup' => $signup->public_id, 'gateway' => $signup->payment_gateway]);
            });
        }
        return $this->provision($signup->id);
    }

    /**
     * A signup that Super Admin listed as Paid offline: no card step. The shop is created straight after email
     * verification, its plan is marked Paid offline (never charged automatically), and the list entry is used up.
     */
    public function provisionPaidOffline(object $signup): ?object
    {
        if ($signup->status === 'provisioned') return $signup;
        $entry = RaPaidOffline::matchFor($signup);
        if (!$entry || !in_array($signup->status, ['verified', 'payment_ready'], true)) return null;
        $today = CarbonImmutable::now('Europe/London')->startOfDay();
        DB::table('ra_trial_signups')->where('id', $signup->id)->whereIn('status', ['verified', 'payment_ready'])->update([
            'status' => 'payment_ready', 'payment_gateway' => 'offline', 'payment_ref' => null, 'payment_method_ref' => null,
            'payment_method_label' => 'Paid offline', 'payment_confirmed_at' => now(), 'paid_offline' => true,
            'first_charge_on' => $signup->first_charge_on ?: self::firstChargeOn($today)->toDateString(), 'updated_at' => now()]);
        $this->audit(null, null, 'trial.paid_offline', ['signup' => $signup->public_id, 'domain' => $entry->domain]);
        $done = $this->provision($signup->id);
        if ($done && $done->ra_shop_id) RaPaidOffline::claim($entry, (int) $done->ra_shop_id);
        return $done;
    }

    /** Keep it free: the shop is created without a card. Nothing is collected while Keep it free stays on. */
    public function provisionKeepFree(object $signup): ?object
    {
        if ($signup->status === 'provisioned') return $signup;
        if (!RaKeepFree::on() || !in_array($signup->status, ['verified', 'payment_ready'], true)) return null;
        $today = CarbonImmutable::now('Europe/London')->startOfDay();
        DB::table('ra_trial_signups')->where('id', $signup->id)->whereIn('status', ['verified', 'payment_ready'])->update([
            'status' => 'payment_ready', 'payment_gateway' => 'free', 'payment_ref' => null, 'payment_method_ref' => null,
            'payment_method_label' => RaKeepFree::LABEL, 'payment_confirmed_at' => now(),
            'first_charge_on' => $signup->first_charge_on ?: self::firstChargeOn($today)->toDateString(), 'updated_at' => now()]);
        $this->audit(null, null, 'trial.keep_free', ['signup' => $signup->public_id]);
        return $this->provision($signup->id);
    }

    public function provision(int $signupId): ?object
    {
        $created = false;
        $verify = RaShopVerification::enabled();
        DB::transaction(function () use ($signupId, &$created, $verify) {
            $s = DB::table('ra_trial_signups')->where('id', $signupId)->lockForUpdate()->first();
            if (!$s || $s->status !== 'payment_ready' || $s->ra_shop_id) return;
            if (User::whereRaw('lower(email) = ?', [$s->email])->exists()) {
                throw ValidationException::withMessages(['email' => 'This email already has a Repair Access account. Please sign in instead.']);
            }
            $slug = DB::table('ra_shops')->where('slug', $s->slug)->exists() ? $s->slug.'-'.Str::lower(Str::random(4)) : $s->slug;
            $shop = RaShop::create(['name' => $s->shop_name, 'slug' => $slug, 'contact_email' => $s->email, 'phone' => $s->phone,
                // With verification on, the shop waits as pending until the check below approves it (retail only).
                'status' => $verify ? 'pending' : 'approved', 'reviewed_at' => $verify ? null : now(), 'review_note' => 'Self-service free trial']
                + (Schema::hasColumn('ra_shops', 'business_mode') ? ['business_mode' => $s->business_mode] : []));
            // The stored value is already a hash; the "hashed" cast keeps an existing hash as it is.
            $user = User::create(['name' => $s->owner_name, 'email' => $s->email, 'password' => $s->password_hash, 'ra_role' => 'owner',
                'ra_shop_id' => $shop->id, 'ra_status' => 'active']);
            $branch = RaBranch::create(['ra_shop_id' => $shop->id, 'name' => 'Main branch', 'email' => $s->email, 'phone' => $s->phone, 'is_active' => true]);
            if (Schema::hasColumn('ra_shops', 'main_branch_id')) DB::table('ra_shops')->where('id', $shop->id)->update(['main_branch_id' => $branch->id]);
            if (Schema::hasColumn('ra_shops', 'trade_focus') && !empty($s->trade_focus)) DB::table('ra_shops')->where('id', $shop->id)->update(['trade_focus' => $s->trade_focus]);
            $first = CarbonImmutable::parse($s->first_charge_on ?: self::firstChargeOn()->toDateString());
            // Advance schedule: exactly the dates and numbers the owner accepted (snapshot), or, for a signup from before
            // snapshots, the dates counted from the day the collection date was set (day 8 = start + 7).
            $snap = RaSubscriptions::accepted($s);
            $v2 = [];
            if ($snap && ($snap['schedule_name'] ?? null) === RaSubscriptions::SCHEDULE && RaSubscriptions::available()) {
                $first = CarbonImmutable::parse($snap['dates']['first_collect']);
                $v2 = RaSubscriptions::planColumns(CarbonImmutable::parse($snap['dates']['start']), $s)
                    + (Schema::hasColumn('ra_shop_plans', 'accepted_terms') ? ['accepted_terms' => $s->accepted_terms] : []);
            } elseif (self::advance()) {
                $v2 = RaSubscriptions::planColumns($first->subDays((int) config('ra_trial.no_charge_days')));
            }
            DB::table('ra_shop_plans')->insert($v2 + ['ra_shop_id' => $shop->id, 'plan' => 'pos_monthly', 'status' => 'trialing',
                'monthly_pence' => $s->monthly_pence, 'trial_ends_on' => $first->subDay()->toDateString(), 'first_charge_on' => $first->toDateString(),
                'payment_gateway' => $s->payment_gateway, 'payment_mode' => self::modeOf((string) $s->payment_gateway),
                'payment_method_ref' => $s->payment_method_ref, 'payment_method_label' => $s->payment_method_label]
                + (Schema::hasColumn('ra_shop_plans', 'payment_customer_ref') ? ['payment_customer_ref' => $s->payment_customer_ref ?? null] : [])
                + (Schema::hasColumn('ra_shop_plans', 'paid_offline') ? ['paid_offline' => (bool) ($s->paid_offline ?? false)] : [])
                // Owner, 18 Dec 2026: no payment and no trial countdown until a Super Admin sets the delivered date.
                + (RaShopDelivery::enabled() ? ['awaiting_delivery' => true] : []) + [
                'terms_version' => $s->terms_version, 'created_at' => now(), 'updated_at' => now()]);
            if (!empty($s->billing_method) && Schema::hasTable('ra_billing_preferences')) {
                DB::table('ra_billing_preferences')->insertOrIgnore(['ra_shop_id' => $shop->id, 'method' => $s->billing_method, 'updated_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('ra_trial_signups')->where('id', $s->id)->update(['status' => 'provisioned', 'ra_shop_id' => $shop->id, 'user_id' => $user->id,
                'provisioned_at' => now(), 'verify_token_hash' => null, 'updated_at' => now()]);
            $this->audit(null, $shop->id, 'trial.shop_created', ['signup' => $s->public_id, 'branch_id' => $branch->id]);
            $created = true;
        });
        $signup = DB::table('ra_trial_signups')->find($signupId);
        if ($created && $verify && $signup?->ra_shop_id) {
            app(RaShopVerification::class)->check((int) $signup->ra_shop_id, $signup->company_number ?? null, $signup->business_postcode ?? null, 'trial');
        }
        if ($created && $signup?->ra_shop_id && ($signup->domain ?? null) && ($signup->domain_choice ?? 'existing') === 'new') {
            // A new domain: recorded, and registered only as config/ra_enom.php allows. Never blocks the signup.
            try {
                if (\App\Services\Domains\RaEnom::signupOpen()) app(\App\Services\Domains\RaEnom::class)->orderForSignup($signup);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Trial domain order was not recorded', ['signup' => $signup->public_id, 'error' => $e->getMessage()]);
            }
        } elseif ($created && $signup?->ra_shop_id && ($signup->domain ?? null) && RaHostingAutoSetup::enabled()) {
            // A domain already in our reseller account: queue the POS on pos.<domain>. Never blocks the signup.
            try {
                app(RaHostingAutoSetup::class)->queue((int) $signup->ra_shop_id, $signup->domain, (int) $signup->id);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Trial hosting auto-setup was not queued', ['signup' => $signup->public_id, 'error' => $e->getMessage()]);
            }
        }
        // Owner, 18 Dec 2026: pos@<main domain> is asked for at sign-up (RA_EMAIL_DEFAULT_POS_MAILBOX, off by default).
        if ($created && $signup?->ra_shop_id) RaPosMailbox::afterSignup((int) $signup->ra_shop_id);
        if ($signup && $signup->status === 'provisioned') $this->sendWelcomeOnce($signup);
        return $signup;
    }

    /** Exactly one welcome notice per shop, even when provisioning is retried. */
    public function sendWelcomeOnce(object $signup): void
    {
        $claimed = DB::table('ra_trial_signups')->where('id', $signup->id)->whereNull('welcome_sent_at')->update(['welcome_sent_at' => now()]);
        if (!$claimed) return;
        $first = CarbonImmutable::parse($signup->first_charge_on)->format('j F Y');
        $price = '£'.number_format($signup->monthly_pence / 100, 2);
        if ($signup->ra_shop_id && RaShopDelivery::shopAwaiting((int) $signup->ra_shop_id)) {
            // Dates are only known once the shop is delivered, so none are given here.
            $this->mail($signup->email, 'Welcome to Repair Access',
                "Hello {$signup->owner_name},\n\n{$signup->shop_name} has been created. Sign in at ".route('ra.login')." with this email.\n\n"
                ."Your free trial starts on the day Repair Access delivers your shop to you. Nothing is charged before then, "
                ."and your Plan and billing page will show your trial and payment dates from that day.\n");
            return;
        }
        if ((bool) ($signup->paid_offline ?? false)) {
            $this->mail($signup->email, 'Welcome to Repair Access',
                "Hello {$signup->owner_name},\n\n{$signup->shop_name} is ready. Sign in at ".route('ra.login')." with this email.\n\n"
                ."Your account is set up as paid offline, so no card is needed and nothing is charged automatically. "
                ."Repair Access will arrange payment with you directly.\n");
            return;
        }
        $snap = RaSubscriptions::accepted($signup);
        if ($snap || self::advance()) {
            $d = $snap ? RaSubscriptions::dates(CarbonImmutable::parse($snap['dates']['start']), $signup)
                : RaSubscriptions::dates(CarbonImmutable::parse($signup->first_charge_on)->subDays((int) config('ra_trial.no_charge_days')));
            $this->mail($signup->email, 'Welcome to Repair Access',
                "Hello {$signup->owner_name},\n\n{$signup->shop_name} is ready. Sign in at ".route('ra.login')." with this email.\n\n"
                ."Your 30-day free trial runs to {$d['trial_end']->format('j F Y')}. Cancel by {$d['no_charge_until']->format('j F Y')} and you pay nothing.\n"
                ."Otherwise on {$first} we collect {$price} in advance for {$d['first_period_start']->format('j F Y')} to {$d['first_period_end']->format('j F Y')}. "
                ."If you cancel by {$d['trial_end']->format('j F Y')} it is refunded.\n");
            return;
        }
        $this->mail($signup->email, 'Welcome to Repair Access',
            "Hello {$signup->owner_name},\n\n{$signup->shop_name} is ready. Sign in at ".route('ra.login')." with this email.\n\n"
            ."Your free month runs until the day before {$first}. From {$first} the POS plan is {$price} a month unless you cancel before then.\n"
            ."You do not need a domain to use POS. You can connect one later from Website settings.\n");
    }

    private function mail(string $to, string $subject, string $body): void
    {
        try {
            $mailer = config('ra_trial.mailer');
            ($mailer ? Mail::mailer($mailer) : Mail::mailer())->raw($body, fn ($m) => $m->to($to)->subject($subject));
        } catch (\Throwable $e) {
            Log::warning('ra_trial mail failed', ['error' => class_basename($e)]);
        }
    }

    /** stripe_test -> test, stripe_live -> live, offline -> offline (Paid offline), anything else -> simulated. */
    public static function modeOf(string $gateway): string
    {
        return ['stripe_test' => 'test', 'stripe_live' => 'live', 'offline' => 'offline'][$gateway] ?? 'simulated';
    }

    private function audit(?int $actor, ?int $shop, string $action, array $details): void
    {
        if (!Schema::hasTable('ra_audit_logs')) return;
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
