<?php

namespace App\Services\MyEmail;

/** Which emails need the person first, by plain rules. Nothing is sent anywhere to decide it. */
final class MailSort
{
    private const RULES = [
        'Could be a trick' => '/\b(verify|confirm|unlock|suspended|reactivate)\b.{0,80}\b(account|password|bank|card|log ?in)\b|\bgift cards?\b|\b(send|give|tell)\b.{0,30}\b(password|sign-?in code|passcode)\b/is',
        'Unhappy customer' => '/\b(complain|complaint|refund|unhappy|disappointed|not happy|still (?:not|broken)|stopped working|faulty|trading standards)\b/i',
        'Money to pay' => '/\b(overdue|final notice|payment (?:is )?due|due (?:on|by|today|tomorrow)|late fee|direct debit (?:failed|returned))\b/i',
        'Booking to answer' => '/\b(book|booking|appointment|drop (?:it|my)|bring (?:it|my)|come in|collect)\b.*\?/is',
        'Delivery problem' => '/\b(out of stock|back ?order|delay(?:ed)?|could not deliver|missed delivery|short delivered)\b/i',
        'Asks you something' => '/\b(can|could|do|would|will|how much|when|are) (?:you|i|it|we)\b[^.]{0,200}\?|how much\b[^.]{0,200}\?/i',
    ];
    private const BULK = '/\b(unsubscribe|newsletter|view (?:this )?(?:email )?in (?:your )?browser|you are receiving this)\b/i';

    /** Why it matters, or null when it can wait. */
    public static function why(string $subject, string $body): ?string
    {
        $t = $subject."\n".$body;
        foreach (self::RULES as $why => $rule) {
            if ($why !== 'Could be a trick' && preg_match(self::BULK, $t)) return null;
            if (preg_match($rule, $t)) return $why;
        }
        return null;
    }
}
