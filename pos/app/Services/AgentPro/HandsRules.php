<?php

namespace App\Services\AgentPro;

/**
 * Which saves need no question, a yes in the chat, or a tap (owner, 25, 26 and 31 Dec 2026). The rules themselves are in
 * config/ra_eva_hands.php and nowhere else: Eva's browser part reads that file, and the server side of the Claude and ChatGPT
 * connectors reads it here, in the same order as hold() in public/js/ra-eva-hands.js. So the assistants can't drift apart.
 */
final class HandsRules
{
    /** Goes ahead without a question. */
    public const NONE = 'none';
    /** The assistant says what will be saved, and the person's yes in the chat is enough. */
    public const CHAT = 'chat';
    /** Waits for the person's own tap on Yes. Anything the file does not list is here, new pages too. */
    public const TAP = 'tap';
    /** Never by an assistant, even with a yes. */
    public const PERSON = 'person';

    public static function group(string $method, string $path, array $fields = [], ?object $u = null): string
    {
        if (self::match([...config('ra_eva_hands.person_only'), ...EvaPhones::waits($u)], $path)) return self::PERSON;
        if (self::match(config('ra_eva_hands.routine'), $path)) return self::NONE;
        if (strtoupper($method) === 'DELETE') return self::TAP;
        if (self::match(config('ra_eva_hands.spoken'), $path)) return self::CHAT;
        return self::match(config('ra_eva_hands.everyday'), $path) && !self::tells($fields) ? self::CHAT : self::TAP;
    }

    /** A single price in a price sheet: no tap for Eva, who hears the price said. An assistant that types asks first. */
    public static function onePrice(string $path): bool
    {
        return self::match(config('ra_eva_hands.one_price'), $path);
    }

    /** @param list<string> $patterns each one is matched against the whole address */
    public static function match(array $patterns, string $path): bool
    {
        foreach ($patterns as $p) if (preg_match('~^(?:'.$p.')$~D', $path) === 1) return true;
        return false;
    }

    /** Does this save send the customer something, or say they agreed to it? */
    private static function tells(array $fields): bool
    {
        $yes = false;
        array_walk_recursive($fields, function ($v, $k) use (&$yes) {
            if (in_array($k, config('ra_eva_hands.tells_customer'), true) && preg_match('/^(0|false|off|no|null|undefined)?$/iD', trim(is_bool($v) ? ($v ? '1' : '') : (string) $v)) !== 1) $yes = true;
        });
        $list = function (array $a) use (&$list, &$yes) { foreach ($a as $k => $v) if (is_array($v)) { if ($v && in_array($k, config('ra_eva_hands.tells_customer'), true)) $yes = true; $list($v); } };
        $list($fields); // ticked as a list still counts
        return $yes;
    }
}
