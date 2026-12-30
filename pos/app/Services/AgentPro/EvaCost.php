<?php

namespace App\Services\AgentPro;

use App\Models\User;
use App\Services\{RaAppWeb, RaGoogleDrive};
use App\Services\AgentChat\{RaAgentChat, RaAgentShares};
use Illuminate\Support\Facades\Cache;

/**
 * When someone says Eva herself is expensive, she suggests easier ways (owner, 30 Dec 2026): the typed chat, and keeping
 * prices and stock in Google Drive. Each is offered only to a person who can really use it.
 */
final class EvaCost
{
    private const EXPLAIN = 'Connect your own Google account on the Google Drive and Sheets page, and the POS keeps sheets of your prices and stock in your Drive. Change them there and the POS updates from them within about five minutes. It is not instant. Very big price changes, deleted rows and rows changed in both places wait for your approval in the POS.';

    /** "You're too expensive", "Eva costs too much": about her, not about a repair. Takes lower-case words with single spaces. */
    private const ABOUT_HER = '/ (?:(?:you|u|eva|talking to (?:you|eva)|(?:your|the ai|ai|these|voice) (?:voice|calls?|minutes)) (?:(?:are|is|re|r|s|getting) )?(?:(?:too|so|very|really|quite|a|bit|getting) )*(?:expensive|pricey|costly|dear)|(?:you|eva|these calls|voice calls) costs? (?:me |us )?(?:too much|a lot)) /';

    /** May this person ask for things by typing, with messages left today? */
    private static function typed(User $u): bool
    {
        return RaAgentChat::for($u) && !RaAppWeb::looking($u) && RaAgentShares::left($u, 'messages') > 0;
    }

    /** Can this person connect Google Drive now? Only the owner can, and there is nothing to offer once it is connected. */
    private static function drive(User $u): bool
    {
        return $u->ra_role === 'owner' && !$u->ra_support_grant_id && !RaAppWeb::inside() && RaGoogleDrive::available() && RaGoogleDrive::configured()
            && RaAgentChat::opens($u, 'ra.google-drive') && !RaGoogleDrive::connection((int) $u->ra_shop_id)?->folder_id;
    }

    /** The call's or typed chat's settings with what to suggest. Unchanged when there is nothing this person can use. */
    public static function add(array $setup, User $u, bool $typing = false): array
    {
        $ways = [];
        if (!$typing && self::typed($u)) $ways[] = '- They can type to you in the Repair Agent chat and ask for things there instead of on a call. Never call it free or unlimited: it has its own limits.';
        if (self::drive($u)) $ways[] = '- They can connect Google Drive. Ask "Want me to explain how it works?" and explain only if they say yes: '.self::EXPLAIN;
        if ($ways) {
            $setup['systemInstruction']['parts'][0]['text'] .= "\n\n# If they say you are expensive\nOnly when they mean what you, Eva, cost them, not a repair price or a customer's complaint. Don't argue, quote a price or promise a saving. Say in a few words that you understand, then suggest:\n".implode("\n", $ways);
        }
        return $setup;
    }

    /** The typed chat without Google's AI: the reply, or null when the message is about something else. */
    public static function reply(User $u, string $low): ?string
    {
        $key = "eva-cost:{$u->id}";
        if (Cache::pull($key) && preg_match('/^ (?:(?:yes|yeah|yep|ok|okay|sure|please|go on|explain|tell me|how it works|how does it work) )+$/', $low)) return self::EXPLAIN."\nGoogle Drive and Sheets: ".route('ra.google-drive', [], false);
        if (preg_match('/ (customer|repair|screen|quote|battery|part|parts) /', $low) || !preg_match(self::ABOUT_HER, $low)) return null;
        $say = [];
        if (EvaVoice::on((int) $u->ra_shop_id) && self::typed($u)) $say[] = 'You can ask me for things here by typing, instead of on a call.';
        if (self::drive($u)) {
            Cache::put($key, true, now()->addMinutes(10));
            $say[] = 'You can also connect Google Drive. Want me to explain how it works?';
        }
        return $say ? 'I understand. '.implode(' ', $say) : null;
    }
}
