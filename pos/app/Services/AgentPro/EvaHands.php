<?php

namespace App\Services\AgentPro;

use App\Services\AgentChat\{RaAgentChat, RaAgentTrial};
use Illuminate\Support\Facades\Cache;

/**
 * Eva works the POS during a call (owner, 25 Dec 2026): she opens pages, fills them in and presses buttons inside the
 * person's own sign-in, so every role, branch and feature rule applies as if they had clicked. The browser part
 * (public/js/ra-eva-hands.js) holds anything that saves until the person taps Yes, except the routine list in
 * config/ra_eva_hands.php, and prices, products and everyday records such as a booking, where the person's spoken go-ahead is enough (owner, 26 Dec 2026). Google hears page, field and
 * button names from our own screens and the shop's own selling prices, so she can say them (owner, 26 Dec 2026). Never costs, stock, sales or customers.
 */
final class EvaHands
{
    /** True only while a typed message is worked on: the typed trial uses her tools without switching them on for the shop's calls. */
    public static bool $typing = false;

    public static function on(object $u): bool
    {
        if (!RaAgentChat::for($u)) return false;
        return (EvaVoice::on((int) $u->ra_shop_id) && EvaVoice::named((string) config('ra_eva_hands.shops'), (int) $u->ra_shop_id)) || (self::$typing && RaAgentTrial::named((int) $u->ra_shop_id) && AgentProSettings::ready());
    }

    /** What the browser needs: the address of the name check and the two lists. */
    public static function browser(?object $u = null): array
    {
        return ['labels' => route('ra.eva.labels', [], false), 'routine' => config('ra_eva_hands.routine'), 'spoken' => config('ra_eva_hands.spoken'), 'everyday' => config('ra_eva_hands.everyday'), 'tells' => config('ra_eva_hands.tells_customer'), 'handsOff' => [...config('ra_eva_hands.person_only'), ...EvaPhones::waits($u)], 'which' => $u ? EvaPhones::which($u) : null, 'reminders' => route('ra.eva.reminders', [], false), 'notes' => route('ra.eva.notes.change', [], false), 'emails' => route('ra.my_email.eva', [], false), 'facebook' => route('ra.social.sell.eva', [], false), 'help' => route('ra.computer.help.eva', [], false)];
    }

    /** Of these texts, the ones written in our own screens. Anything else could be a customer, a product or a note, so it is held back. */
    public static function known(array $texts): array
    {
        $ours = Cache::remember('eva-hands-names:2', 3600, fn () => self::names());
        return array_values(array_filter($texts, fn ($t) => isset($ours[self::key($t)])));
    }

    private static function key(string $t): string
    {
        return trim(mb_strtolower((string) preg_replace('/[^\p{L}\p{N}£%]+/u', ' ', html_entity_decode($t, ENT_QUOTES | ENT_HTML5))));
    }

    /** Every fixed text in the POS screens and their messages. */
    private static function names(): array
    {
        $out = [];
        $dirs = [resource_path('views/ra') => true, app_path('Http/Controllers') => false, app_path('Services') => false, config_path() => false];
        foreach ($dirs as $dir => $view) foreach (\Illuminate\Support\Facades\File::allFiles($dir) as $f) {
            if ($f->getExtension() !== 'php' || $f->getSize() > 600000) continue;
            $s = (string) $f->getContents();
            preg_match_all("/'((?:[^'\\\\\n]|\\\\.){2,80})'|\"([^\"\\\\\n\$<>]{2,80})\"/", $s, $q);
            $all = array_merge(array_map('stripslashes', $q[1]), $q[2]);
            if ($view) {
                preg_match_all('/(?<=>)[^<>{}@]{2,90}(?=[<{@])/', (string) preg_replace('/\s+/', ' ', $s), $m);
                $all = array_merge($all, $m[0]);
            }
            foreach ($all as $t) if (preg_match('/\p{L}{2}/u', $t) && !str_contains($t, '@') && ($k = self::key($t)) !== '') $out[$k] = 1;
        }
        return $out;
    }

    /** Her instructions for a call where she can work the POS. */
    public static function guide(): string
    {
        return trim((string) file_get_contents(resource_path('eva/hands.md')));
    }

    public static function tools(bool $reminders = false, bool $notes = false, bool $emails = false, bool $facebook = false, bool $help = false): array
    {
        $s = fn (string $d) => ['type' => 'STRING', 'description' => $d];
        $f = fn (string $n, string $d, array $p = [], array $need = []) => ['name' => $n, 'behavior' => 'BLOCKING', 'description' => $d] + ($p ? ['parameters' => ['type' => 'OBJECT', 'properties' => $p] + ($need ? ['required' => $need] : [])] : []);
        return array_merge($help ? [$f('screen_help', 'Asks Repair Access to look at the screen of this computer, or stops them seeing it. It can never allow it.', ['action' => $s('ask or stop.')], ['action'])] : [], $facebook ? [$f('facebook_listing', 'Writes a Facebook Marketplace listing for a phone the shop has in stock and opens it on their screen. The person posts it themselves.', ['phone' => $s('The phone as the person said it, such as iPhone 13 128GB blue.'), 'extra' => $s('Only what the person told you about this phone that buyers want to know, such as battery health 89%, unlocked, with a charger.')], ['phone'])] : [], $emails ? [$f('emails', 'Tells you about the emails on their page My emails, and puts a reply you wrote on their screen. It never sends one.', ['action' => $s('list, read or draft.'), 'id' => ['type' => 'INTEGER', 'description' => 'For read and draft: the id that list gave.'], 'reply' => $s('For draft: the whole reply, ready to send.')], ['action'])] : [], $notes ? [$f('shop_notes', 'Keeps what this shop asks you to remember about how it works. It saves straight away.', ['action' => $s('add, list or forget.'), 'note' => $s('For add: the note, as a clear instruction in English.'), 'id' => ['type' => 'INTEGER', 'description' => 'For forget: the id that list gave.']], ['action'])] : [], $reminders ? [$f('reminders', 'Keeps the reminders of the person you are talking to. It saves straight away.', ['action' => $s('add, list, done, later or stop.'), 'what' => $s('For add: what to be reminded of, in a few words.'), 'minutes' => ['type' => 'INTEGER', 'description' => 'For add: how many minutes from now, when they say it that way.'],
            'date' => $s('For add: the day, YYYY-MM-DD. Leave it out for the next time it is that hour.'), 'time' => $s('For add: the UK time, HH:MM.'), 'every' => $s('For add: day or week, only when it repeats.'), 'id' => ['type' => 'INTEGER', 'description' => 'For done, later and stop: the id that list gave.']], ['action'])] : [], [
            $f('open_page', 'Opens a POS page on the person\'s screen and tells you its fields and buttons.', ['page' => $s('The page name, exactly as in the page list.'), 'search' => $s('Only for price pages and Old dashboard pages: the device model or product to find, such as iPhone 14.')], ['page']),
            $f('look', 'Tells you the fields, buttons and messages on the page that is open now.'),
            $f('fill', 'Fills in fields on the open page. Send all the fields you know in one go. It does not save, except a single price in a price sheet, which saves by itself.', ['fields' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => ['field' => $s('The field name exactly as look gave it.'), 'value' => $s('What to put in, as the person said it. Empty means leave that price as it is. A date is YYYY-MM-DD, a time is HH:MM, a tick box is yes or no.')], 'required' => ['field', 'value']]], 'near' => $s('Only when the same field is on many rows: words the person said that are on the right row, such as iPhone 14 screen.'), 'number' => ['type' => 'INTEGER', 'description' => 'The number the person chose, after you were told that boxes are numbered on the screen.']], ['fields']),
            $f('add_repair', 'Only on Repair prices: adds a repair that is not in repairs_on_the_sheet yet, such as rear camera replacement. For one that is there, use fill instead. It gets an empty price box for each model shown.', ['name' => $s('What the repair is called, as the person said it, without the model.'), 'is_new' => ['type' => 'BOOLEAN', 'description' => 'Only after you were told maybe, and the person said it is a different repair.']], ['name']),
            $f('press', 'Presses a button, tab, link or search result on the open page. If it saves something, a Yes card appears on their screen first, unless it is about prices, products or an everyday record and you send agreed.', ['button' => $s('The button name as look gave it, or the words the person said for something on the screen, such as a customer or product name.'), 'near' => $s('Only when the same button is on many rows: words the person said that are on the right row.'), 'number' => ['type' => 'INTEGER', 'description' => 'The number the person chose, after you were told that things are numbered on the screen.'],
                'agreed' => $s('Only for saving prices, products or everyday records such as a repair booking, a customer, an estimate or a lead, or putting prices live, and only when the person has already told you to go ahead with exactly this: the words they said, such as yes, save it.')]),
            $f('go_ahead', 'Answers a Yes card that is waiting about prices, products or an everyday record, once the person has said out loud what they want. For any other card only No works here: a yes needs their tap.', ['yes' => ['type' => 'BOOLEAN', 'description' => 'True when they said to go ahead. False when they said no or want to change something.'], 'words' => $s('The words they said.')], ['yes', 'words']),
        ]);
    }
}
