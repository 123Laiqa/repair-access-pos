<?php

namespace App\Services\Terminals;

/** The calls Repair Access makes to Dojo's Pay at Counter API. $s is the terminal's decrypted settings. */
interface DojoClient
{
    /** Terminals on the Dojo account: [['id' => ..., 'name' => ..., 'status' => ...], ...]. Throws when the key is refused. */
    public function terminals(array $s): array;

    /** Creates an auto-capture payment intent in pence (GBP) and returns its id. */
    public function createIntent(array $s, int $amount, string $reference): string;

    /** Starts a Sale session on the terminal and returns the session id. */
    public function createSession(array $s, string $intentId): string;

    /** The session's status, e.g. Initiated, SignatureVerificationRequired, Captured, Declined. Null when Dojo can't be reached. */
    public function sessionStatus(array $s, string $sessionId): ?string;

    /** ['status' => ..., 'amount' => pence, 'currency' => 'GBP'] or null when Dojo can't be reached. */
    public function intent(array $s, string $intentId): ?array;

    /** True when Dojo accepted the cancel (only possible before the card is presented). */
    public function cancel(array $s, string $sessionId): bool;

    /** Accepts or rejects the customer's signature. True when Dojo took the answer. */
    public function signature(array $s, string $sessionId, bool $accepted): bool;
}
