<?php

namespace App\Services\Prices;

use App\Services\AccessoryPrices\RaAccessoryPriceSheet as Names;
use Illuminate\Support\Facades\Schema;

/**
 * What an accessory is, read from its name alone (30 Dec 2026): its usual category and type, and for cables and plug chargers its line and
 * column. Only what the name says. What it leaves out stays open, so the shop is asked and nothing is guessed.
 */
final class RaAccessoryKinds
{
    /** Is the new Accessories layout on for this shop? */
    public static function on(int $shop): bool
    {
        $s = trim((string) config('ra_price_page.accessory_types.shops'));
        return $shop > 0 && ($s === 'all' || in_array((string) $shop, array_map('trim', explode(',', $s)), true)) && Schema::hasTable('ra_accessory_columns');
    }

    private static function set(string $k): array
    {
        return (array) config("ra_price_page.accessory_types.$k");
    }

    /** Every usual category: name => ['goes', 'start' types, 'more' types, 'tablet' types, 'when' it is offered: start, add or find]. */
    public static function usual(): array
    {
        $new = self::set('names'); $out = [];
        foreach (config('ra_price_page.accessories') as [$n, $goes, $subs]) { $n = $new[$n] ?? $n; $out[$n] = ['goes' => $goes, 'start' => $subs, 'more' => self::set('more')[$n] ?? [], 'tablet' => self::set('tablet')[$n] ?? [], 'when' => 'start']; }
        foreach (['add', 'find'] as $when) foreach (self::set($when) as $n) $out[$n] = ['goes' => 'any', 'start' => [], 'more' => [], 'tablet' => [], 'when' => $when];
        return $out;
    }

    /** The usual items of a category that fits any phone, by type. */
    public static function items(string $cat): array
    {
        return self::set('items')[$cat] ?? [];
    }

    /** Which usual category a shop's own category is, or null when it is something of its own. */
    public static function which(string $name): ?string
    {
        $f = RaPriceGrades::fold($name);
        foreach (self::usual() as $n => $_) if (RaPriceGrades::fold($n) === $f) return $n;
        foreach (self::set('names') as $old => $n) if (RaPriceGrades::fold($old) === $f) return $n;
        if (preg_match(self::COMPUTER, self::plain($name)) || preg_match('/\b(and|&|\+|sets?)\b.*\b(cables?|glass|protectors?|chargers?)\b/i', $name) && preg_match('/\b(cases?|covers?)\b/i', $name)) return null;
        return match (true) { (bool) preg_match('/^(phone |mobile )?(cases?|covers?)( (and|&) covers?)?$/i', $f) => 'Cases and covers', (bool) preg_match('/^(phone |mobile |glass )?screen protect(ors?|ion)$/i', $f) => 'Screen protectors',
            (bool) preg_match('/^(phone |mobile )?chargers?( ?(and|&) ?cables?)?$/i', $f) => 'Chargers and cables', default => null };
    }

    /** Is this a category of computer things? Those are left as they are. */
    public static function computer(string $name): bool
    {
        return (bool) preg_match(self::COMPUTER, self::plain($name));
    }

    /** How the prices of one type in "Chargers and cables" are laid out: cable or power (a table), any (a list), or plug (one price for each plug). */
    public static function form(string $name): string
    {
        $n = self::plain($name);
        return match (true) { (bool) preg_match('/ (cables?|leads?) /', $n) && !preg_match('/ chargers? (with|and) /', $n) => 'cable', (bool) preg_match('/ (wireless|magsafe|magnetic|qi|car|in car) /', $n) => 'any',
            (bool) preg_match('/ (plugs?|mains|wall|travel) .*(chargers?|adapt[eo]rs?) | (chargers?|plugs?) $/', $n) => 'power', default => 'plug' };
    }

    // ---------------------------------------------------------------- cables by length, chargers by power

    /** @return array{rows: array<string, ?string>, columns: array<string, string>} */
    public static function table(string $form): array
    {
        return self::set('tables')[$form] ?? ['rows' => [], 'columns' => []];
    }

    /** The line and column a name gives: [line or null, column or null]. */
    public static function box(string $form, string $name): array
    {
        return $form === 'cable' ? self::cable($name) : self::power($name);
    }

    private static function cable(string $name): array
    {
        $n = str_replace(' c to c ', ' usb c to usb c ', self::plain($name));
        // Joined with "to", or with USB-A named as such. "USB Lightning cable" does not say what the other end is.
        foreach (['MICRO' => 'usb micro|micro usb( b)?|microusb|micro', 'CEE' => 'usb type c|type c|usb c|usbc', 'LIGHT' => 'lightning|8 pin', 'AAA' => 'usb a|usb type a|type a', 'USB' => 'usb( [23]\.?\d?)?'] as $to => $words) $n = preg_replace("/ (?:$words)(?= )/", " $to", $n);
        preg_match_all('/ (MICRO|CEE|LIGHT|AAA|USB)(?= )/', $n, $m); $ends = $m[1];
        $joined = (bool) preg_match('/ (MICRO|CEE|LIGHT|AAA|USB) (to|2|into) (MICRO|CEE|LIGHT|AAA|USB) /', $n);
        $row = null;
        if (preg_match('/ ([23]) in 1 /', $n, $x)) $row = "$x[1]-in-1 cable";
        elseif (count($ends) === 2 && ($joined || in_array('AAA', $ends, true))) {
            $ends = array_map(fn ($e) => $e === 'AAA' ? 'USB' : $e, $ends); sort($ends);
            $row = ['CEE+CEE' => 'USB-C to USB-C', 'CEE+USB' => 'USB to USB-C', 'CEE+LIGHT' => 'USB-C to Lightning', 'LIGHT+USB' => 'USB to Lightning', 'MICRO+USB' => 'USB to Micro USB'][implode('+', $ends)] ?? null;
        } elseif (!$ends && preg_match('/ (aux|auxiliary|3\.5 ?mm|headphone extension) /', $n)) $row = 'Aux cable';
        $long = [];
        if (preg_match_all('/(?<![\d.])(\d+(?:\.\d+)?)\s*-?\s*(metres?|meters?|mtrs?|m|cm|ft|feet|foot)\b/i', $name, $m, PREG_SET_ORDER)) foreach ($m as [, $v, $u]) {
            $v = (float) $v * match (true) { strtolower($u) === 'cm' => .01, strtolower($u[0]) === 'f' => .3048, default => 1 };
            $long[match (true) { $v <= 0 => '', $v < .8 => 'short', $v <= 1.2 => '1m', $v >= 1.5 && $v <= 2 => '2m', $v >= 3 => '3m', default => '' }] = 1;
        }
        return [$row, count($long) === 1 ? (array_key_first($long) ?: null) : null];
    }

    private static function power(string $name): array
    {
        $n = self::plain($name); $w = [];
        preg_match_all('/(?<![\d.])(\d{1,3}(?:\.\d+)?)\s*-?\s*w(?:atts?)?\b/i', $name, $m);
        foreach ($m[1] as $v) $w[match (true) { $v <= 0 => '', $v <= 12 => 'Up to 12W', $v >= 15 && $v <= 25 => '15W to 25W', $v >= 30 && $v <= 45 => '30W to 45W', $v >= 60 => '60W and over', default => '' }] = 1;
        $col = preg_match('/ (cables?|leads?|wires?) /', $n) ? (preg_match('/ (no|without|excl|excluding) (\w+ )?(cables?|leads?) /', $n) ? 'plug' : 'set') : (preg_match('/ (plugs?|adapt[eo]rs?|bricks?|blocks?|heads?|only) /', $n) ? 'plug' : null);
        return [count($w) === 1 ? (array_key_first($w) ?: null) : null, $col];
    }

    /** What a box of these tables is matched by. */
    public static function boxKey(string $form, string $row, string $col): string
    {
        return $form.' '.RaPriceGrades::fold($row).'|'.$col;
    }

    /** A new item's name from its box. */
    public static function boxName(string $form, string $row, string $col, string $column): string
    {
        if ($form === 'power') return trim('Plug charger '.preg_replace('/^Up to /', 'up to ', $row).($col === 'plug' ? '' : ($col === 'set' ? ' with cable' : ", $column")));
        return (preg_match('/\b(cable|lead)\b/i', $row) ? $row : "$row cable").', '.($col === 'short' ? 'short' : $column);
    }

    /** The phone end of a cable, for the website's plug filter. */
    public static function end(string $row): ?string
    {
        return preg_match('/ to (USB-C|Lightning|Micro USB)$/', $row, $m) ? $m[1] : null;
    }

    // ---------------------------------------------------------------- reading a name

    private const COMPUTER = '/ (laptops?|macbooks?|notebooks?|chromebooks?|imac|desktops?|pcs?|computers?|keyboards?|mouse|mice|monitors?|printers?|toners?|ssds?|hdds?|hard drives?|ram|webcams?|routers?|motherboards?|consoles?|playstation|ps[2345]|xbox|nintendo|controllers?|joysticks?|thinkpad|elitebook|latitude|surface) /';

    private static function plain(string $s): string
    {
        return ' '.trim(preg_replace('/ +/', ' ', str_replace([' . ', '+'], [' ', ' + '], preg_replace('/[^a-z0-9.+]+/', ' ', str_replace('&', ' and ', mb_strtolower($s)))))).' ';
    }

    /**
     * @return ?array{cat: string, sub: string, item: ?string, form: ?string} the usual category, its type ('' when the name does not say),
     *   the usual item it is the same as, and the table it belongs in. Null when the name does not explain it.
     */
    public static function read(string $name): ?array
    {
        static $was = [];
        if (count($was) > 20000) $was = [];
        if (!array_key_exists($name, $was)) $was[$name] = self::look($name);
        return $was[$name];
    }

    private static function look(string $name): ?array
    {
        $n = self::plain($name);
        $has = fn (string $words) => (bool) preg_match('/ (?:'.$words.') /', $n);
        $is = fn (string $cat, string $sub = '', ?string $item = null, ?string $form = null) => ['cat' => $cat, 'sub' => $sub, 'item' => $item, 'form' => $form];
        $f = RaPriceGrades::fold($name);
        foreach (self::set('items') as $cat => $subs) foreach ($subs as $sub => $items) foreach ($items as $i) if (RaPriceGrades::fold($i) === $f) return $is($cat, $sub, $i);
        if (preg_match(self::COMPUTER, $n)) return null;
        $case = $has('cases?|covers?|bumpers?|wallet|folio|sleeves?'); $glass = $has('protectors?|glass|films?|hydrogel|screen guards?|screen protection');
        // Spare parts and tools are not accessories to sort.
        if ($has('charging port|charge port|port flex|flex|dock connector|lcd|oled|digiti[sz]ers?|repairs?|tools?|adhesive|sim tray|housing|(?:cable|surge|corner|sim) protectors?') || $has('batter(?:y|ies)') && !$has('power|magnetic|magsafe|pack|portable') && !$case || $has('(?:back|rear) glass') && !$case && !$has('protectors?|films?')) return null;
        $apart = $has('with|for|including|includes'); $charge = $has('chargers?|charging');

        if ($has('airtags?|smart ?tags?|trackers?') && !$has('fitness|activity')) return $is('Trackers', '', $has('cases?|covers?|holders?|key ?rings?|key ?chains?|straps?|loop') ? null : ($has('airtags?') ? 'Apple AirTag' : 'Bluetooth tracker'));
        if ($has('watch|watches|iwatch')) return !$has('with') && $has('straps?|bands?|chargers?|charging|cables?|cases?|covers?|protectors?|glass|films?|bumpers?')
            ? $is('Watch straps', '', $charge || $has('cables?') ? 'Watch charger' : ($case || $glass ? 'Watch screen protector or case' : null)) : null;
        if ($has('airpods?|ear ?buds?|buds|tws')) {
            if ($has('cases?|covers?|pouch') && !$has('with|charging case|(?:wireless|magsafe) charging')) return $is('Headphones', 'Wireless earbuds', 'Case for earbuds');
            if ($has('max')) return $is('Headphones', 'Over-ear');
            return $has('chargers?|cables?|adapt[eo]rs?') ? null : $is('Headphones', 'Wireless earbuds', !$has('airpods?') || $has('style|type|compatible|replacement|for|left|right') ? ($has('airpods?') ? null : 'Wireless earbuds') : ($has('pro') ? 'AirPods Pro' : ($has('4') ? 'AirPods 4' : null)));
        }
        if ($has('(?:memory )?card readers?')) return $is('Adapters', '', 'Memory card reader');
        if ($has('micro ?sd|memory cards?|sd cards?|tf cards?|micro ?sd ?(?:hc|xc)')) return $is('Memory cards', '', preg_match_all('/ (\d{2,4}) ?gb(?= )/', $n, $m) === 1 && in_array($m[1][0], ['64', '128', '256', '512'], true) ? "microSD card {$m[1][0]}GB" : null);
        if (!$charge && $has('hdmi|otg|multi ?port|(?:usb )?hubs?|vga|display ?port|splitters?|travel (?:power )?adapt[eo]rs?|(?:usb|usb c|type c|lightning|headphone|audio|aux|jack|3\.5 ?mm)(?: .*)? (?:adapt[eo]rs?|converters?|dongles?)') && !preg_match('/ \d+ ?w(?:atts?)? /', $n) && !$has('plugs?|mains|wall|power|car')
            || !$charge && $has('travel (?:power )?adapt[eo]rs?')) return $is('Adapters', '', match (true) {
                $has('travel (?:power )?adapt[eo]rs?') => 'Travel adapter', $has('hdmi') && $has('cables?|leads?') && !$has('adapt[eo]rs?|converters?|hubs?') => 'HDMI cable', $has('hdmi|multi ?port|hubs?') => 'HDMI or multi-port adapter',
                $has('splitters?') => $has('headphones?|audio|aux|jack|3\.5 ?mm|earphones?') ? 'Headphone splitter' : null,
                $has('headphones?|audio|aux|jack|3\.5 ?mm|earphones?') => $has('lightning|8 pin') === $has('usb c|type c|usbc') ? null : ($has('lightning|8 pin') ? 'Headphone adapter, Lightning' : 'Headphone adapter, USB-C'),
                $has('otg|usb|usb c|type c') => 'USB, USB-C or OTG adapter', default => null });
        if (!$glass && !$has('cases?|covers?|bumpers?|folio')) {
            if ($has('arm ?bands?')) return $is('Straps and grips', '', 'Sports armband');
            if ($has('(?:universal|waterproof|water proof|phone|dry)(?: .*)? pouch')) return $is('Straps and grips', '', 'Universal phone pouch');
            if ($has('card ?holders?|(?:magsafe|magnetic) (?:card )?wallets?')) return $is('Straps and grips', '', $has('magsafe|magnetic') ? 'Magnetic card holder' : null);
            if ($has('pop ?sockets?|pop ?grips?|(?:phone|finger|mobile) (?:grips?|rings?)|ring (?:holders?|stands?|grips?)')) return $is('Straps and grips', '', 'Phone grip or ring');
            if ($has('lanyards?|wrist straps?|(?:phone|crossbody|cross body) (?:straps?|charms?|chains?)')) return $is('Straps and grips');
            if ($has('bikes?|bicycles?|motorbikes?|cycle') && $has('holders?|mounts?|cradles?')) return $is('Stands', '', 'Bike holder');
            if ($has('fm') && $has('transmitters?|modulators?')) return $is('Car holders', '', 'Bluetooth FM transmitter');
            $dash = $has('dash|dashboard|windscreen|windshield|suction'); $vent = $has('vent|vents');
            if (($has('car') || $dash || $vent) && $has('holders?|mounts?|cradles?|stands?')) return $is('Car holders', '', match (true) { $has('wireless|charging|chargers?') => 'Wireless charging car holder', $vent && !$dash => 'Air vent holder', $dash && !$vent => 'Dashboard or windscreen holder', $vent => null, $has('magnetic|magsafe') => 'Magnetic car holder', default => 'Car holder' });
            if ($has('car') && $charge) return $is('Chargers and cables', 'Car charger', preg_match_all('/ (\d{1,3})(?:\.\d+)? ?w(?:atts?)?(?= )/', $n, $m) === 1 ? ((int) $m[1][0] <= 24 ? 'Car charger up to 24W' : 'Car charger 25W and over') : null);
        }

        // Goes with a phone or tablet.
        $power = $has('power ?banks?|battery packs?|portable chargers?');
        if (!$power && ($case || $glass) && !$has('chargers?|cables?|speakers?|headphones?|earphones?|headsets?')) return self::byModel($n, $has, $is, $case, $glass);

        $mag = $has('magnetic|magsafe|mag safe|wireless|qi');
        if ($power || $has('apple')&& $has('magsafe batter(?:y|ies)|magnetic batter(?:y|ies)')) {
            $size = preg_match_all('/ (\d{1,3})[ .]?000 ?mah(?= )/', $n, $m) === 1 ? (int) $m[1][0] : 0;
            return $is('Power banks', '', match (true) { !$power => 'Apple magnetic battery', $size >= 25 && !$mag => 'Power bank 25,000 mAh and over', in_array($size, [5, 10, 20], true) => ($mag ? 'Magnetic power bank ' : 'Power bank ')."$size,000 mAh", default => null });
        }
        if ($has('speakers?')) return $has('phone speaker|ear speaker|loud ?speaker') ? null : $is('Speakers');
        if ($has('head ?phones?|head ?sets?|ear ?phones?|ear ?pods?|hands ?free')) {
            $air = $has('wireless|bluetooth'); $over = $has('head ?phones?|head ?sets?');
            return $is('Headphones', $over ? 'Over-ear' : ($air ? 'Wireless earbuds' : 'Wired'));
        }
        $cable = $has('cables?|leads?|wires?'); $stand = $has('pads?|stands?|station|docks?|pucks?');
        if (($charge || $stand && $has('wireless|qi')) && (!$cable || $stand && $has('wireless')) && ($mag || $has('charging station'))) return $is('Chargers and cables', 'Wireless charger', match (true) {
            (bool) preg_match('/ ([234]) in 1 /', $n, $m) => $m[1] === '4' ? null : "$m[1]-in-1 wireless charger", $has('stands?') => 'Wireless charging stand', $has('pads?') => 'Wireless charging pad', $has('magnetic|magsafe|mag safe') => 'Magnetic wireless charger', default => null });
        $plug = $has('plugs?|mains|wall|bricks?|blocks?|power adapt[eo]rs?') || $has('adapt[eo]rs?') && preg_match('/ \d+ ?w(?:atts?)? /', $n);
        if ($cable && !($plug || $charge && $has('chargers? .*(?:with|and|\+|including|includes|no|without) .*(?:cables?|leads?)'))) return $is('Chargers and cables', 'Cable', null, 'cable');
        if ($plug || $has('chargers?')) return $is('Chargers and cables', 'Plug charger', null, 'power');
        if (!$charge && !$apart && $has('(?:phone|tablet|desk|desktop|ipad|mobile|folding|foldable)(?: .*)? stands?|stands?')) return $is('Stands', '', 'Phone or tablet stand');
        return null;
    }

    private static function byModel(string $n, \Closure $has, \Closure $is, bool $case, bool $glass): ?array
    {
        $tab = $has('tablets?|ipads?|kindle|tab') && !$has('iphone'); $lens = $has('camera|lens');
        if ($case && $glass && !$lens && !$has('glass (?:back )?(?:cases?|covers?)')) return !$tab && ($has('sets?|bundles?|with|and|combo|kits?|packs?|\+|plus|\d in 1')) ? $is('Cases and covers', 'Case and screen protector set') : null;
        if ($case) {
            if ($tab) return $is('Cases and covers', 'Tablet case');
            return $is('Cases and covers', match (true) { $has('magsafe|magnetic|mag safe') && !$has('wallet|flip|book|folio') => 'Magnetic case', $has('wallet|flip|book|folio') => 'Wallet case', $has('clear|transparent') => 'Clear case', $has('silicone|gel|tpu') => 'Silicone case',
                $has('tough|rugged|armou?r|heavy duty|shock ?proof') => 'Tough case', $has('slim|ultra thin|thin|patterned|pattern|printed|design|designer|glitter|marble|floral') => 'Slim or patterned case', default => '' });
        }
        if ($tab) return $is('Screen protectors', 'Tablet screen protector');
        $pack = $has('(?:pack|packs|box|set) of [23]|[23] ?(?:pack|packs|pk|pcs|pieces)|x ?[23]|[23]x|[23] x|twin pack|double pack|triple pack'); $hide = $has('privacy|anti ?spy|spy'); $film = $has('films?|hydrogel|tpu|pet');
        if ($has('front (?:and|\+) (?:back|rear)|back (?:and|\+) front')) return $is('Screen protectors', 'Front and back set');
        if ($has('back|rear') && !$lens) return $is('Screen protectors', 'Back protector');
        if ($lens) return $is('Screen protectors', 'Camera glass');
        if ($film) return $is('Screen protectors', $hide ? 'Privacy film' : 'Film');
        if ($pack) return $is('Screen protectors', $hide ? 'Privacy glass pack' : 'Pack of 2 or 3');
        if ($hide) return $is('Screen protectors', 'Privacy glass');
        return $has('protectors?|tempered|screen guards?|screen protection') ? $is('Screen protectors', 'Tempered glass') : null; // "glass" alone may be a spare part
    }

    /** What a column or an offered item is matched by for a model, in one spelling. */
    public static function base(string $name): string
    {
        $f = RaPriceGrades::fold($name);
        foreach (self::usual() as $n => $c) foreach ([$n, ...$c['start'], ...$c['more'], ...$c['tablet']] as $t) if (RaPriceGrades::fold($t) === $f) return $f;
        $r = self::read($name);
        return $r && $r['sub'] !== '' ? RaPriceGrades::fold($r['sub']) : $f;
    }

    /** The usual item a name is the same as, or null to go by the name itself. */
    public static function item(string $name): ?string
    {
        $r = self::read($name);
        return $r && $r['item'] !== null ? RaPriceGrades::fold($r['item']) : null;
    }

    /** The phones a name says, from the shop's own list. "Samsung S24" is a Galaxy S24, and "iPhone 14/15" is two phones. @param array<int, string> $models */
    public static function fits(string $name, array $models): array
    {
        $t = preg_replace('/\b(?:i[ -]phone|iphone)\s*(?=[\dxs])/i', 'iPhone ', $name);
        for ($i = 0; $i < 4; $i++) $t = preg_replace('~(iphone [\w ]*?\w)\s*(?:/|&|,|\bor\b)\s*(?=(?:\d{1,2}|x|xs|xr|se)\b(?!\s*(?:pack|pk|pcs|m\b|w\b)))~i', '$1 / iPhone ', $t);
        $hit = \App\Services\RepairPrices\RaPartSellers::fits($t, $models);
        if (!$hit && !preg_match('/\bgalaxy\b/i', $t) && preg_match('/\bsamsung\b/i', $t)) $hit = \App\Services\RepairPrices\RaPartSellers::fits(preg_replace('/\bsamsung\b/i', 'Samsung Galaxy', $t), $models);
        return $hit;
    }
}
