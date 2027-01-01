<?php
declare(strict_types=1);

namespace RepairAccess\CallerImport;

use DateTimeImmutable;
use InvalidArgumentException;

/** All fields come from the trusted binding registry. Version changes invalidate grants. */
final readonly class Scope
{
    public function __construct(
        public DailyBinding $binding,
        public string $shop,
        public string $advertiser,
        public string $report,
    ) {
        foreach ([$shop, $advertiser, $report, $binding->tenant, $binding->branch,
                  $binding->policyId, $binding->version] as $id) {
            if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $id)) {
                throw new InvalidArgumentException('missing_scope');
            }
        }
        if (!preg_match('/^[0-9]{10}$/D', $binding->cid)) {
            throw new InvalidArgumentException('invalid_cid');
        }
    }

    public function matches(self $other): bool
    {
        return $this->binding === $other->binding && $this->shop === $other->shop
            && $this->advertiser === $other->advertiser && $this->report === $other->report;
    }

    /** Validate independently scoped call metadata before returning it from DailyStore::exactCalls. */
    public function exactCalls(array $records): array
    {
        $calls = [];
        foreach ($records as $record) {
            $scope = $record['scope'] ?? null;
            $id = $record['resource_id'] ?? null;
            if (!$scope instanceof self || !$this->matches($scope)
                || ($record['account_id'] ?? null) !== $this->binding->cid
                || !is_string($id) || !preg_match('#^customers/'.$this->binding->cid.'/callViews/[A-Za-z0-9_.~-]+$#D', $id)
                || isset($calls[$id]) || !is_int($record['start_epoch'] ?? null)
                || !is_int($record['duration'] ?? null) || $record['duration'] < 0
                || !array_key_exists('phone', $record)
                || ($record['phone'] !== null && !is_string($record['phone']))) {
                throw new InvalidArgumentException('invalid_call_metadata');
            }
            $calls[$id] = array_intersect_key($record, array_flip([
                'account_id', 'resource_id', 'start_epoch', 'duration', 'phone',
            ]));
        }
        return array_values($calls);
    }
}

/** Re-resolve current authority at use time. Never construct these records from form fields. */
interface Authority
{
    // Null unless active, uniquely assigned, owner approved and independently verified.
    public function current(DailyBinding $binding): ?Scope;
    // Authenticated principal with explicit upload permission for exactly this scope.
    public function operator(Scope $scope): ?string;
    // Server ledger lookup after independent source verification and approval.
    public function receipt(string $uploadId): ?Receipt;
}

final readonly class Receipt
{
    public function __construct(
        public Scope $scope,
        public string $operator,
        public string $reviewer,
        public string $day,
        public string $digest,
        public DateTimeImmutable $expires,
    ) {}
}

/** One independently checked, single-day upload per invocation. No link or mailbox transport. */
final class ManualIntake implements DailyIntake
{
    public function __construct(
        private readonly Authority $authority,
        private readonly string $uploadId,
        #[\SensitiveParameter] private ?string $bytes,
        private readonly DateTimeImmutable $now,
    ) {}

    public function __serialize(): array
    {
        throw new \LogicException('ephemeral_upload');
    }

    public function __debugInfo(): array
    {
        return [];
    }

    public function verifiedReports(DailyBinding $binding, string $from, string $to): iterable
    {
        $bytes = $this->bytes;
        $this->bytes = null;
        $scope = $this->authority->current($binding);
        if (!$binding->automaticApproved || !$scope || $scope->binding !== $binding
            || !preg_match('/^[a-f0-9]{32}$/D', $this->uploadId)
            || !$bytes || strlen($bytes) > 10_000_000) {
            throw new InvalidArgumentException('unapproved_intake');
        }
        $actor = $this->authority->operator($scope);
        if (!$actor) {
            throw new InvalidArgumentException('denied');
        }
        $receipt = $this->authority->receipt($this->uploadId);
        if (!$receipt || !$scope->matches($receipt->scope) || $receipt->operator !== $actor
            || !$receipt->reviewer || $receipt->reviewer === $actor
            || $receipt->expires <= $this->now || $receipt->day < $from || $receipt->day > $to
            || !hash_equals($receipt->digest, hash('sha256', $bytes))) {
            throw new InvalidArgumentException('unverified_upload');
        }
        // The private runner validates calendar dates, row dates and any CID column before matching.
        yield new VerifiedReport($binding->tenant, $binding->branch, $binding->cid, $binding->version,
            $this->uploadId, $binding->policyId, $receipt->day, $receipt->day, $bytes);
    }
}
