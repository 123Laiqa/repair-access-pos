<?php

namespace App\Services\Verification;

/**
 * Staging stand-in for a business verification service. It never calls anyone. Fixed sample rules:
 * - a company number of 6–8 digits (optional SC/NI/OC prefix) and a UK-format postcode pass;
 * - 00000000 is "not found" and numbers starting 99 are "not active": both fail;
 * - anything missing needs a person to review it.
 */
class SandboxBusinessVerifier implements BusinessVerifier
{
    public function name(): string { return 'sandbox'; }

    public function verify(array $input): array
    {
        $number = strtoupper(preg_replace('/\s+/', '', (string) ($input['company_number'] ?? '')));
        $postcode = strtoupper(trim((string) ($input['postcode'] ?? '')));
        $checks = [];
        if ($number === '') return ['status' => 'needs_review', 'reference' => null, 'checks' => ['No company number given: a person needs to review this shop.']];
        if (!preg_match('/^(SC|NI|OC)?\d{6,8}$/', $number)) return ['status' => 'needs_review', 'reference' => null, 'checks' => ['Company number format not recognised.']];
        $digits = preg_replace('/\D/', '', $number);
        if ((int) $digits === 0) return ['status' => 'failed', 'reference' => 'sandbox-'.$number, 'checks' => ['Company register (sample): not found.']];
        if (str_starts_with($digits, '99')) return ['status' => 'failed', 'reference' => 'sandbox-'.$number, 'checks' => ['Company register (sample): company is not active.']];
        $checks[] = 'Company register (sample): active company.';
        if (!preg_match('/^[A-Z]{1,2}\d[A-Z\d]? ?\d[A-Z]{2}$/', $postcode)) {
            return ['status' => 'needs_review', 'reference' => 'sandbox-'.$number, 'checks' => array_merge($checks, ['Trading address: postcode missing or not a UK postcode.'])];
        }
        $checks[] = 'Trading address (sample): postcode matches.';
        return ['status' => 'verified', 'reference' => 'sandbox-'.$number, 'checks' => $checks];
    }
}
