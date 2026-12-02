<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Converts an optional pounds form field without changing the integer-pence API. */
final class RaRetailMoney
{
    public static function penceInput(Request $request, string $penceField, string $amountField): void
    {
        if (!$request->exists($amountField)) {
            return;
        }
        if ($request->exists($penceField)) {
            throw ValidationException::withMessages([
                $amountField => 'Send either the amount in pounds or the amount in pence, not both.',
            ]);
        }

        $value = $request->input($amountField);
        if (!is_string($value) && !is_int($value)) {
            self::invalid($amountField);
        }
        $value = trim((string) $value);
        if (!preg_match('/\A([0-9]+)(?:\.([0-9]{1,2}))?\z/', $value, $parts)) {
            self::invalid($amountField);
        }

        $pounds = ltrim($parts[1], '0');
        $pounds = $pounds === '' ? '0' : $pounds;
        // Bound the digits before casting or multiplying, including very long inputs.
        if (strlen($pounds) > 7) {
            self::invalid($amountField);
        }
        $pennies = str_pad($parts[2] ?? '', 2, '0', STR_PAD_RIGHT);
        $pence = ((int) $pounds * 100) + (int) $pennies;
        if ($pence > 999999999) {
            self::invalid($amountField);
        }

        $request->merge([$amountField => $pounds.'.'.$pennies, $penceField => $pence]);
    }

    private static function invalid(string $field): never
    {
        throw ValidationException::withMessages([
            $field => 'Enter a non-negative amount in pounds, such as 10.25, with at most two decimal places (maximum £9,999,999.99).',
        ]);
    }
}
