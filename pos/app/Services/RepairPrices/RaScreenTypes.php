<?php

namespace App\Services\RepairPrices;

/**
 * What kind of screen a repair's or a part's name says it is: Soft OLED, OLED, Incell, HD Plus, FHD, LCD, Original pulled, Original, Service pack, OEM.
 * "With frame" is its own line, and so are the inner and outer screens of a folding phone. A name that doesn't say is never guessed.
 */
final class RaScreenTypes
{
    /** key => [what it is called, what a name says] in the order the page shows them. The first that fits wins. */
    private const GRADES = ['service' => ['Service pack', 'service ?packs?'], 'pulled' => ['Original pulled', 'pulled|pulls?|pull off'], 'refurb' => ['Refurbished', 'refurb(ished)?|reconditioned'],
        'oem' => ['OEM', 'oem'], 'original' => ['Original', 'original|orig|genuine']];
    private const PANELS = ['soft' => ['Soft OLED', 'soft ?(am)?oled'], 'hard' => ['Hard OLED', 'hard ?(am)?oled'], 'oled' => ['OLED', '(am|p)?oled'], 'incell' => ['Incell', 'in ?cell'], 'lcd' => ['LCD', 'lcd']];
    private const SHARP = ['fhd' => ['FHD', 'fhd( ?plus)?|full hd( ?plus)?'], 'hdplus' => ['HD Plus', 'hd ?plus']];
    private const ORDER = ['soft', 'oled', 'hard', 'incell', 'hdplus', 'fhd', 'hdplus-incell', 'fhd-incell', 'hdplus-oled', 'fhd-oled', 'lcd', 'pulled', 'original', 'refurb', 'service', 'oem', 'glass', ''];
    /** Parts a "service pack" is also sold as. */
    private const OTHER = 'sim|tray|speaker|earpiece|flex|button|buttons|volume|power|vibrat\w*|vibration|housing|back|rear|fingerprint|antenna|jack|usb|ports?|charging|board|motherboard|chip|ic|connector|sensor|microphone|mic|camera|battery|lens|cable|charger|earphones?|headphones?|headset|adapter|pen|stylus|hinge|kit|taptic|middle|chassis';

    private static function plain(string $s): string
    {
        return ' '.trim(preg_replace('/[^a-z0-9]+/', ' ', str_replace(['hd+', '+', '&'], ['hd plus ', ' with ', ' with '], mb_strtolower($s)))).' ';
    }

    /** A name without a word like "screen" that is still about one, such as "Service pack" or "Original pulled". */
    public static function hint(string $name): bool
    {
        $n = self::plain($name);
        return (bool) preg_match('/ (service ?packs?|original pulled|pulled original|pulled|in ?cell|hd ?plus|fhd|amoled|poled) /', $n) && !preg_match('/ ('.self::OTHER.') /', $n);
    }

    /** The type a name gives, as a short key; '' when it gives none. $model is taken out first: a "Switch OLED" is not an OLED screen. */
    public static function key(string $name, string $model = ''): string
    {
        $n = self::plain($name);
        if ($model !== '') $n = str_replace(self::plain($model), ' ', $n);
        $says = fn (array $list) => (string) array_key_first(array_filter($list, fn ($x) => preg_match('/ ('.$x[1].') /', $n)));
        $q = $says(self::GRADES);
        if (!$q && preg_match('/ (glass only|front glass|touch glass|glass oca) /', $n)) $q = 'glass';
        if (!$q) {
            $sharp = $says(self::SHARP); $panel = $says(self::PANELS);
            $q = $sharp ? $sharp.($panel && $panel !== 'lcd' ? '-'.($panel === 'incell' ? 'incell' : 'oled') : '') : $panel;
        }
        $side = preg_match('/ (inner|inside|internal) /', $n) ? 'in' : (preg_match('/ (outer|outside|external|cover (screen|display|lcd|oled)) /', $n) ? 'out' : '');
        $frame = preg_match('/ frame /', $n) && !preg_match('/ (without|no|w o|less) (the )?frame /', $n);
        return $q.($side ? "/$side" : '').($frame ? '/frame' : '');
    }

    private static function parts(string $key): array
    {
        $x = explode('/', $key);
        [$a, $b] = explode('-', $x[0]) + ['', ''];
        $all = array_map(fn ($v) => $v[0], self::GRADES + self::PANELS + self::SHARP) + ['glass' => 'Glass only', '' => ''];
        return [trim(($all[$a] ?? '').' '.($all[$b] ?? '')), in_array('in', $x, true) ? 'Inner' : (in_array('out', $x, true) ? 'Outer' : ''), in_array('frame', $x, true)];
    }

    /** What a line of this type is saved as when the shop puts its first price in it: "Soft OLED screen", "OLED screen with frame". */
    public static function name(string $key): string
    {
        [$q, $side, $frame] = self::parts($key);
        $s = trim("$side $q").' screen';
        return ucfirst(trim($s)).($frame ? ' with frame' : '');
    }

    /** The line's name under "Screen". A shop's own word, such as "Budget screen", stays its own word. */
    public static function label(string $key, string $own = ''): string
    {
        [$q, $side, $frame] = self::parts($key);
        // Renamed by the shop: its own word shows, whatever the type.
        if ($own !== '' && self::key($own) !== $key && self::own($own) !== '') return self::own($own);
        if ($q !== '') return trim("$side $q").($frame ? ' with frame' : '');
        $left = self::own($own);
        if ($left !== '') return $left;
        return trim($side.' '.($side ? 'screen, type not given' : 'Type not given')).($frame ? ', with frame' : '');
    }

    /** What is left of a shop's own name once "screen" and "repair" are gone, or '' when nothing or only a known type is left. */
    public static function own(string $name): string
    {
        if (explode('/', self::key($name))[0] !== '') return '';
        $s = trim(preg_replace('/\s+/u', ' ', preg_replace('/\b(screens?|displays?|digiti[sz]er|repairs?|replacements?|replace|fix|new|the|and|with|frame|inner|outer|inside|outside|touch)\b|[()&+,\/–-]/iu', ' ', $name)) ?? '');
        return mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1);
    }

    public static function rank(string $key): int
    {
        $x = explode('/', $key); $at = array_search($x[0], self::ORDER, true);
        return ($at === false ? 50 : $at) * 4 + (in_array('out', $x, true) ? 100 : 0) + (in_array('frame', $x, true) ? 1 : 0);
    }
}
