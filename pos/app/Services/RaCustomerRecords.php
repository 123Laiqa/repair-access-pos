<?php

namespace App\Services;

use App\Support\RaCounterBookingAccess;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Explicit customer review and append-only contact choices; never merges identities or sends messages. */
final class RaCustomerRecords
{
    private const FIELDS = ['name', 'phone', 'email', 'notes', 'address'];
    public const CHANNELS = [
        'marketing_email' => ['label' => 'Marketing email', 'field' => 'email'],
        'marketing_sms' => ['label' => 'Marketing text messages (SMS)', 'field' => 'phone'],
    ];
    public const DECISIONS = ['granted' => 'Agreed', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn'];
    public const METHODS = ['in_person' => 'In person', 'telephone' => 'Telephone', 'written' => 'Written confirmation'];
    /** Sources staff may choose when they know how the customer first found the shop. */
    public const STAFF_SOURCES = ['walk_in' => 'Walk-in', 'phone' => 'Phone call', 'referral' => 'Referral',
        'social' => 'Social media', 'advert' => 'Advert', 'other' => 'Other'];
    /** Set only by code that has verified the channel, never from a form. */
    public const VERIFIED_SOURCES = ['website' => 'Website', 'app' => 'App'];

    public static function sourcesAvailable(): bool
    {
        return Schema::hasTable('ra_customers') && Schema::hasColumn('ra_customers', 'first_source');
    }

    public static function sourceLabel(?string $source): string
    {
        return self::STAFF_SOURCES[$source] ?? self::VERIFIED_SOURCES[$source] ?? 'Unknown';
    }

    /**
     * Record that a customer first came through the shop's website or app. Call this only after the
     * channel itself is verified (a signed-in storefront or app account). An existing first source,
     * staff-chosen or verified, is never replaced.
     */
    public function markVerifiedSource(int $shop, int $customerId, string $source): bool
    {
        if (!isset(self::VERIFIED_SOURCES[$source]) || !self::sourcesAvailable()) return false;
        return DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customerId)
            ->whereNull('first_source')->update(['first_source' => $source, 'first_source_recorded_at' => now()]) > 0;
    }

    public function canManage(Request $request): bool
    {
        $user = $request->user();
        if (!$user || !$user->ra_shop_id || $user->ra_status !== 'active' || $user->trashed()
            || !in_array($user->ra_role, ['owner', 'manager', 'cashier'], true)) return false;
        $shop = (int) $user->ra_shop_id;
        if (!DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists()) return false;
        if ($user->ra_role === 'owner') return true;
        return DB::table('ra_branches as b')->join('ra_branch_user as assignment', function ($join) {
            $join->on('assignment.ra_branch_id', '=', 'b.id')->on('assignment.ra_shop_id', '=', 'b.ra_shop_id');
        })->where('b.ra_shop_id', $shop)->where('b.is_active', true)
            ->where('assignment.user_id', $user->id)->exists();
    }

    private function scope(Request $request): int
    {
        abort_unless($this->canManage($request), 403, 'An active assigned shop role is required to manage customer records.');
        return (int) $request->user()->ra_shop_id;
    }

    public function normalizeContact(string $field, ?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') return null;
        if ($field === 'email') return mb_strtolower($value, 'UTF-8');
        // Formatting only: no country code, trunk prefix, extension or identity is inferred.
        $value = preg_replace('/[\s().\-]+/u', '', $value);
        return $value === '' ? null : mb_strtolower($value, 'UTF-8');
    }

    public function customerVersion(object $customer): string
    {
        $values = ['id' => (int) $customer->id, 'shop' => (int) $customer->ra_shop_id];
        foreach (self::FIELDS as $field) $values[$field] = $customer->{$field} ?? null;
        return $this->hash($values);
    }

    private function hash(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function validatedData(array $data): array
    {
        $data = array_intersect_key($data, array_flip(self::FIELDS));
        foreach (['name', 'phone', 'email'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) $data[$field] = trim($data[$field]);
            if (in_array($field, ['phone', 'email'], true) && ($data[$field] ?? null) === '') $data[$field] = null;
        }
        return Validator::make($data, [
            'name' => 'required|string|max:160', 'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email:rfc|max:255', 'notes' => 'nullable|string|max:2000',
            'address' => 'nullable|string|max:2000',
        ])->validate();
    }

    private function options(array $input): array
    {
        return Validator::make($input, [
            'customer_request_key' => 'nullable|uuid',
            'customer_version' => ['nullable', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'duplicate_review' => 'nullable|string|max:6000',
            'duplicate_confirmed' => 'nullable|boolean',
            'duplicate_reason' => 'nullable|string|max:1000',
            'customer_source' => ['nullable', Rule::in(array_keys(self::STAFF_SOURCES))],
        ])->validate();
    }

    private function customers(int $shop, bool $lock = false)
    {
        $query = DB::table('ra_customers')->where('ra_shop_id', $shop)->orderBy('id')
            ->select(array_merge(['id', 'ra_shop_id', 'name', 'phone', 'email', 'notes', 'address', 'created_at', 'updated_at'],
                self::sourcesAvailable() ? ['first_source', 'first_source_recorded_at'] : []));
        if ($lock) $query->lockForUpdate();
        return $query->get();
    }

    private function proposed(?object $customer, array $data): array
    {
        $proposed = [];
        foreach (self::FIELDS as $field) $proposed[$field] = array_key_exists($field, $data)
            ? $data[$field] : ($customer->{$field} ?? null);
        return $proposed;
    }

    private function contacts(array $data): array
    {
        return ['email' => $this->normalizeContact('email', $data['email'] ?? null),
            'phone' => $this->normalizeContact('phone', $data['phone'] ?? null)];
    }

    private function matches($customers, array $data, ?int $id): array
    {
        $contacts = $this->contacts($data);
        $matches = [];
        foreach ($customers as $customer) {
            if ((int) $customer->id === $id) continue;
            $fields = [];
            foreach ($contacts as $field => $value) {
                if ($value !== null && $value === $this->normalizeContact($field, $customer->{$field})) $fields[] = $field;
            }
            if ($fields) $matches[] = ['customer' => $customer, 'fields' => $fields];
        }
        return $matches;
    }

    private function matchFingerprint(array $matches): string
    {
        return $this->hash(array_map(fn ($match) => [
            (int) $match['customer']->id, $this->customerVersion($match['customer']), $match['fields'],
        ], $matches));
    }

    private function page(array $rows, Request $request, string $pageName): LengthAwarePaginator
    {
        $page = max(1, (int) $request->query($pageName, 1));
        return (new LengthAwarePaginator(array_slice($rows, ($page - 1) * 20, 20), count($rows), 20, $page, [
            'path' => $request->url(), 'pageName' => $pageName,
        ]))->withQueryString();
    }

    /** Read-only preview; the signed evidence is checked again against current rows when saving. */
    public function review(Request $request, array $input): array
    {
        $shop = $this->scope($request);
        $selection = Validator::make($input, ['customer_id' => 'nullable|integer|min:1'])->validate();
        $id = isset($selection['customer_id']) ? (int) $selection['customer_id'] : null;
        $data = $this->validatedData($input);
        $options = $this->options($input);
        $customers = $this->customers($shop);
        $customer = $id ? $customers->firstWhere('id', $id) : null;
        abort_if($id && !$customer, 404);
        if ($customer && !empty($options['customer_version'])
            && !hash_equals($this->customerVersion($customer), $options['customer_version'])) {
            throw ValidationException::withMessages(['customer_version' => 'This customer changed. Open the record again before reviewing your edit.']);
        }
        $proposed = $this->proposed($customer, $data);
        $matches = $this->matches($customers, $proposed, $id);
        $version = $customer ? $this->customerVersion($customer) : null;
        $review = Crypt::encryptString(json_encode([
            'shop' => $shop, 'actor' => (int) $request->user()->id, 'customer' => $id,
            'proposed' => $this->hash($proposed), 'customer_version' => $version,
            'matches' => $this->matchFingerprint($matches), 'expires' => now()->addMinutes(20)->timestamp,
        ], JSON_THROW_ON_ERROR));
        return ['customer' => $customer, 'proposed' => $proposed, 'matches' => $matches,
            'review' => $review, 'customerVersion' => $version,
            'customerSource' => $options['customer_source'] ?? null,
            'requestKey' => $options['customer_request_key'] ?? (string) Str::uuid()];
    }

    private function lockShop(int $shop): void
    {
        // This mutex is separate from the parent shop row; no FK shared-to-exclusive upgrade.
        DB::table('ra_customer_record_locks')->upsert([['ra_shop_id' => $shop]], ['ra_shop_id'], ['ra_shop_id']);
    }

    private function replay(int $shop, string $key, string $hash): ?object
    {
        $event = DB::table('ra_customer_record_events')->where('ra_shop_id', $shop)
            ->where('request_key', $key)->lockForUpdate()->first();
        if ($event && !hash_equals($event->request_hash, $hash)) {
            throw ValidationException::withMessages(['customer_request_key' => 'This submission was already used for a different change. Reload the customer record.']);
        }
        return $event;
    }

    private function verifyReview(Request $request, int $shop, ?object $customer, array $proposed, array $matches, array $options): void
    {
        $message = 'Matching contact details already exist. Use an existing customer or choose Review matching contacts before saving a separate record.';
        try {
            $review = json_decode(Crypt::decryptString($options['duplicate_review'] ?? ''), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException | \JsonException $exception) {
            throw ValidationException::withMessages(['duplicate_review' => $message]);
        }
        $expected = ['shop' => $shop, 'actor' => (int) $request->user()->id,
            'customer' => $customer ? (int) $customer->id : null, 'proposed' => $this->hash($proposed),
            'customer_version' => $customer ? $this->customerVersion($customer) : null,
            'matches' => $this->matchFingerprint($matches)];
        if (!is_array($review) || !is_int($review['expires'] ?? null) || $review['expires'] < now()->timestamp
            || array_intersect_key($review, $expected) !== $expected) {
            throw ValidationException::withMessages(['duplicate_review' => 'The details or matching records changed. Review the matching contacts again.']);
        }
        Validator::make($options, [
            'duplicate_confirmed' => 'required|accepted', 'duplicate_reason' => 'required|string|min:8|max:1000',
        ], ['duplicate_confirmed.accepted' => 'Confirm that you reviewed the matches and need a separate customer record.'])->validate();
    }

    public function matchingForBooking(Request $request, int $branchId, array $contact): array
    {
        $branch = RaCounterBookingAccess::branch($request, $branchId);
        $proposed = $this->proposed(null, $this->validatedData($contact));
        return $this->matches($this->customers((int) $branch->ra_shop_id), $proposed, null);
    }

    public function createForBooking(Request $request, int $branchId, array $contact): array
    {
        $branch = RaCounterBookingAccess::branch($request, $branchId);
        return $this->saveInShop($request, (int) $branch->ra_shop_id, null, $contact);
    }

    /** Called by customer CRUD and inline repair intake. No existing identity is auto-selected. */
    public function save(Request $request, ?int $id, array $input): array
    {
        return $this->saveInShop($request, $this->scope($request), $id, $input);
    }

    private function saveInShop(Request $request, int $shop, ?int $id, array $input): array
    {
        $data = $this->validatedData($input);
        $options = $this->options($request->all());
        $key = $options['customer_request_key'] ?? (string) Str::uuid();
        $hash = $this->hash(['event' => $id ? 'customer.updated' : 'customer.created',
            'actor' => (int) $request->user()->id, 'customer' => $id, 'data' => $data,
            'version' => $options['customer_version'] ?? null,
            'duplicate_confirmed' => (bool) ($options['duplicate_confirmed'] ?? false),
            'duplicate_reason' => $options['duplicate_reason'] ?? null,
            'source' => $options['customer_source'] ?? null]);

        return DB::transaction(function () use ($request, $shop, $id, $data, $options, $key, $hash) {
            $this->lockShop($shop);
            if ($existing = $this->replay($shop, $key, $hash)) {
                return ['customer_id' => (int) $existing->ra_customer_id, 'replayed' => true];
            }
            // Current reads also work when called inside a repair transaction with an older RR snapshot.
            $customers = $this->customers($shop, true);
            $customer = $id ? $customers->firstWhere('id', $id) : null;
            abort_if($id && !$customer, 404);
            if ($customer && Schema::hasTable('ra_counter_walk_in_customers')
                && DB::table('ra_counter_walk_in_customers')->where('ra_shop_id', $shop)
                    ->where('ra_customer_id', $id)->exists()) {
                throw ValidationException::withMessages(['customer_id' =>
                    'This Walk-in customer is shared across anonymous bookings. Create a named customer record to save personal details.']);
            }
            if ($customer && !empty($options['customer_version'])
                && !hash_equals($this->customerVersion($customer), $options['customer_version'])) {
                throw ValidationException::withMessages(['customer_version' => 'This customer changed. Reload the record before saving.']);
            }
            $proposed = $this->proposed($customer, $data);
            $before = $customer ? $this->proposed($customer, []) : null;
            $matches = $this->matches($customers, $proposed, $id);
            $needsReview = $matches && (!$customer || $this->contacts($before) !== $this->contacts($proposed));
            if ($needsReview) $this->verifyReview($request, $shop, $customer, $proposed, $matches, $options);

            // The first source is written once: on creation, or later only while it is still Unknown.
            $source = !empty($options['customer_source']) && self::sourcesAvailable()
                && (!$customer || empty($customer->first_source)) ? $options['customer_source'] : null;
            $sourceColumns = $source ? ['first_source' => $source, 'first_source_recorded_at' => now()] : [];
            if ($customer) {
                DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $id)
                    ->update($proposed + ['updated_at' => now()]);
                if ($source) DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $id)
                    ->whereNull('first_source')->update($sourceColumns);
            } else {
                $id = (int) DB::table('ra_customers')->insertGetId($proposed + $sourceColumns + [
                    'ra_shop_id' => $shop, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $event = $this->append($request, $shop, $id, $key, $hash, [
                'event' => $customer ? 'customer.updated' : 'customer.created',
                'reason' => $needsReview ? trim($options['duplicate_reason']) : null,
                'details' => ['before' => $before, 'after' => $proposed] + ($source ? ['first_source' => $source] : []) + [
                    'reviewed_duplicate_ids' => $needsReview ? array_map(fn ($match) => (int) $match['customer']->id, $matches) : []],
            ]);
            if ($customer) {
                foreach (self::CHANNELS as $channel => $definition) {
                    $field = $definition['field'];
                    $old = $this->normalizeContact($field, $before[$field]);
                    $new = $this->normalizeContact($field, $proposed[$field]);
                    if ($old === $new) continue;
                    $previous = $this->latestChoice($shop, $id, $channel, true);
                    if (!$previous) continue; // A legacy unknown choice stays unknown without invented evidence.
                    $this->append($request, $shop, $id, (string) Str::uuid(), $this->hash([$hash, $channel]), [
                        'event' => 'customer.contact_changed', 'channel' => $channel, 'decision' => 'unknown',
                        'contact_value' => $new, 'evidence_method' => 'contact_update',
                        'reason' => 'Contact details changed. A choice for the previous contact is not carried over.',
                        'details' => ['previous_event_id' => (int) $previous->id, 'customer_change_event_id' => $event],
                    ]);
                }
            }
            return ['customer_id' => $id, 'replayed' => false];
        }, 3);
    }

    private function append(Request $request, int $shop, int $customer, string $key, string $hash, array $data): int
    {
        $id = (int) DB::table('ra_customer_record_events')->insertGetId(array_merge([
            'ra_shop_id' => $shop, 'ra_customer_id' => $customer, 'actor_id' => $request->user()->id,
            'actor_name' => $request->user()->name, 'request_key' => $key, 'request_hash' => $hash,
            'channel' => null, 'decision' => null, 'contact_value' => null,
            'evidence_method' => null, 'purpose_statement' => null, 'reason' => null,
            'created_at' => now(),
        ], $data, ['details' => json_encode($data['details'], JSON_THROW_ON_ERROR)]));
        DB::table('ra_audit_logs')->insert([
            'actor_id' => $request->user()->id, 'ra_shop_id' => $shop, 'action' => $data['event'],
            'details' => json_encode(['customer_id' => $customer, 'customer_event_id' => $id,
                'channel' => $data['channel'] ?? null, 'decision' => $data['decision'] ?? null], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return $id;
    }

    private function latestChoice(int $shop, int $customer, string $channel, bool $lock = false): ?object
    {
        $query = DB::table('ra_customer_record_events')->where('ra_shop_id', $shop)
            ->where('ra_customer_id', $customer)->where('channel', $channel)->orderByDesc('id');
        if ($lock) $query->lockForUpdate();
        return $query->first();
    }

    private function choiceVersion(object $customer, string $channel, ?object $event): string
    {
        return $this->hash([(int) $customer->id, $channel,
            $this->normalizeContact(self::CHANNELS[$channel]['field'], $customer->{self::CHANNELS[$channel]['field']}),
            $event ? (int) $event->id : null]);
    }

    /** Correlated with the outer ra_customers row in both directory and customer detail. */
    public static function verifiedAccountForContact(): Builder
    {
        return DB::table('ra_storefront_accounts as account')
            ->select('account.id')
            ->whereColumn('account.ra_shop_id', 'ra_customers.ra_shop_id')
            ->whereNotNull('account.verified_at')
            ->whereRaw("TRIM(ra_customers.email) <> ''")
            ->whereRaw('HEX(account.email) = HEX(LOWER(TRIM(ra_customers.email)))')
            ->whereNotExists(function ($other) {
                $other->selectRaw('1')->from('ra_customers as other')
                    ->whereColumn('other.ra_shop_id', 'ra_customers.ra_shop_id')
                    ->whereColumn('other.id', '<>', 'ra_customers.id')
                    ->whereRaw('HEX(LOWER(TRIM(other.email))) = HEX(account.email)');
            })->limit(1);
    }

    public function detail(Request $request, int $id): array
    {
        $shop = $this->scope($request);
        $customers = $this->customers($shop);
        $customer = $customers->firstWhere('id', $id);
        abort_unless($customer, 404);
        $choices = [];
        foreach (self::CHANNELS as $channel => $definition) {
            $event = $this->latestChoice($shop, $id, $channel);
            $contact = $this->normalizeContact($definition['field'], $customer->{$definition['field']});
            $decision = $event && $event->contact_value === $contact ? $event->decision : 'unknown';
            $choices[$channel] = $definition + ['contact' => $contact, 'event' => $event,
                'decision' => $decision, 'label_status' => self::DECISIONS[$decision] ?? 'Not recorded / unknown',
                'version' => $this->choiceVersion($customer, $channel, $event), 'request_key' => (string) Str::uuid()];
        }
        $hasStorefrontHistoryLink = Schema::hasTable('ra_storefront_accounts')
            && Schema::hasTable('ra_storefront_account_claims') && Schema::hasTable('ra_storefront_requests')
            && DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $id)
                ->whereExists(self::verifiedAccountForContact())->exists();
        return ['customer' => $customer, 'customerVersion' => $this->customerVersion($customer),
            'hasStorefrontHistoryLink' => $hasStorefrontHistoryLink,
            'matches' => $this->page($this->matches($customers, $this->proposed($customer, []), $id), $request, 'matches_page'),
            'choices' => $choices, 'methods' => self::METHODS, 'decisions' => self::DECISIONS,
            'history' => DB::table('ra_customer_record_events')->where('ra_shop_id', $shop)
                ->where('ra_customer_id', $id)->orderByDesc('id')->paginate(20, ['*'], 'history_page')->withQueryString()];
    }

    public function recordChoice(Request $request, int $id): array
    {
        $shop = $this->scope($request);
        $data = $request->validate([
            'customer_request_key' => 'required|uuid', 'channel' => ['required', Rule::in(array_keys(self::CHANNELS))],
            'decision' => ['required', Rule::in(array_keys(self::DECISIONS))],
            'choice_version' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'evidence_method' => ['required', Rule::in(array_keys(self::METHODS))],
            'purpose_statement' => 'nullable|string|max:2000', 'reason' => 'required|string|min:8|max:2000',
            'customer_attestation' => 'required|accepted',
        ]);
        if ($data['decision'] === 'granted') {
            Validator::make($data, ['purpose_statement' => 'required|string|min:8|max:2000'], [
                'purpose_statement.required' => 'Record the specific marketing wording or purpose the customer agreed to.',
            ])->validate();
        }
        $hash = $this->hash(['event' => 'customer.marketing_choice_recorded', 'actor' => (int) $request->user()->id,
            'customer' => $id, 'data' => $data]);
        return DB::transaction(function () use ($request, $shop, $id, $data, $hash) {
            $this->lockShop($shop);
            $customer = DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first();
            abort_unless($customer, 404);
            if ($existing = $this->replay($shop, $data['customer_request_key'], $hash)) {
                return ['event_id' => (int) $existing->id, 'replayed' => true];
            }
            $previous = $this->latestChoice($shop, $id, $data['channel'], true);
            if (!hash_equals($this->choiceVersion($customer, $data['channel'], $previous), $data['choice_version'])) {
                throw ValidationException::withMessages(['choice_version' => 'The contact details or recorded choice changed. Reload the record before saving this choice.']);
            }
            $field = self::CHANNELS[$data['channel']]['field'];
            $contact = $this->normalizeContact($field, $customer->{$field});
            if ($data['decision'] === 'granted') {
                $rule = $field === 'email' ? 'required|email:rfc|max:255' : ['required', 'regex:/^\+?[0-9]{5,20}$/D'];
                Validator::make(['contact' => $contact], ['contact' => $rule], [
                    'contact.required' => 'Save a contact for this channel before recording agreement.',
                    'contact.regex' => 'Save a telephone number for this channel before recording agreement.',
                ])->validate();
            }
            $event = $this->append($request, $shop, $id, $data['customer_request_key'], $hash, [
                'event' => 'customer.marketing_choice_recorded', 'channel' => $data['channel'],
                'decision' => $data['decision'], 'contact_value' => $contact,
                'evidence_method' => $data['evidence_method'], 'purpose_statement' => $data['purpose_statement'] ?? null,
                'reason' => trim($data['reason']),
                'details' => ['customer_attested' => true, 'previous_event_id' => $previous ? (int) $previous->id : null],
            ]);
            return ['event_id' => $event, 'replayed' => false];
        }, 3);
    }
}
