<?php

namespace App\Services\Marketing\Social;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Writes a post from a key such as "repair:12" or "tip:battery". Everything said comes from the shop's own POS or is a plain care tip,
 * so nothing is made up: a price that has gone since makes the draft fail instead of guessing.
 */
final class Drafts
{
    /** key => [title, big, mid, low, words, shorter, friendlier] */
    public const TIPS = [
        'battery' => ['Battery tip', 'Flat by 3?', 'Check your battery', 'It takes 2 minutes', "Phone flat by mid afternoon? Open Settings, then Battery, and look at its health. If it says service or it's under 80%, the battery is worn out.", "Phone flat by mid afternoon? Look under Settings, then Battery. Under 80% health means it's worn out.", "We see it every day: a phone that's flat before tea time! Have a look under Settings, then Battery. If its health is under 80%, it isn't you, it's the battery."],
        'charging' => ['Charging tip', "Won't charge?", 'Look in the port', 'Pocket fluff is common', "Phone not charging? Shine a light into the charging port first. Pocket fluff packs in tight and stops the cable sitting properly. Don't poke it with metal.", "Not charging? It may only be pocket fluff in the port. Don't poke it with metal.", "Before you give up on that charger, shine a light in the port. You'd be amazed how much pocket fluff fits in there! Just please don't poke it with metal."],
        'water' => ['Water tip', 'Dropped in water?', 'Turn it off', 'And skip the rice', "Phone in water? Turn it off straight away, don't charge it, and don't bother with rice. The sooner it's opened and dried, the better its chance.", "Phone in water? Turn it off, don't charge it, skip the rice, and get it looked at quickly.", "It happens to the best of us: phone, meet sink. Turn it off, leave the charger alone and forget the rice. Then let someone dry it out properly, the sooner the better."],
        'backup' => ['Backup tip', 'Backed up?', 'Check it tonight', 'Before you need it', "When did your phone last back up? Check it tonight, while the phone still works. It's the one thing people wish they had done.", "Check tonight when your phone last backed up. You'll be glad you did.", "Your photos are worth more than your phone. Take a minute tonight to see when it last backed up. Future you says thank you!"],
        'screen' => ['Screen tip', 'Small crack?', "Don't wait", 'Cracks grow', "A small crack lets dust and damp in, and it spreads with every knock. Getting it fixed early can save the parts behind the glass.", "A small crack lets in dust and damp. Fixing it early can save the parts behind it.", "That little crack you've got used to? It hasn't got used to you. Cracks spread and let damp in, so get it seen before it gets worse."],
        'space' => ['Storage tip', 'Phone full?', 'Clear big videos', 'Then restart it', "Phone slow and out of space? Sort your videos by size, move the big ones off, then restart it. A nearly full phone always runs slower.", "Phone slow? Move your biggest videos off it, then restart it.", "Is your phone dragging its feet? It might just be full. Move a few big videos off, give it a restart and feel the difference."],
    ];
    public const LOOKS = ['navy', 'yellow', 'mint', 'white'];
    /** What another shop's post was about => what this shop can say about the same thing. */
    public const TOPICS = ['before_after' => 'Before and after', 'battery' => 'Batteries', 'screen' => 'Cracked screens', 'charging' => 'Charging problems', 'water' => 'Water damage', 'price' => 'A repair price', 'phones' => 'Phones for sale', 'offer' => 'An offer', 'tip' => 'A tip'];

    /** @return ?array{kind:string,title:string,words:string,art:?array,targets:list<string>,note:?string} */
    public static function make(int $shop, string $key, string $style = 'normal', ?string $day = null): ?array
    {
        [$kind, $id] = explode(':', $key, 2) + [1 => '']; $s = Facts::shop($shop); $b = Facts::branch($shop); $day ??= CarbonImmutable::now('Europe/London')->toDateString();
        $where = $b && $b->city && stripos($s->name, $b->city) === false ? "$s->name in $b->city" : $s->name; $say = fn ($n, $short, $friendly) => ['shorter' => $short, 'friendlier' => $friendly][$style] ?? $n;
        $art = fn ($look, $big, $mid, $low) => compact('look', 'big', 'mid', 'low') + ['style' => $style];
        switch ($kind) {
            case 'tip':
                if (!($t = self::TIPS[$id] ?? null)) return null;
                return ['kind' => 'tip', 'title' => $t[0], 'words' => $say($t[4], $t[5], $t[6])." Need a hand? Pop in to $where.", 'art' => $art('navy', $t[1], $t[2], $t[3]), 'targets' => ['facebook', 'instagram'], 'note' => 'A plain care tip. It promises nothing about your shop.'];
            case 'repair':
                $r = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('id', (int) $id)->where('is_active', 1)->where('ask_quote', 0)->where('price_pence', '>', 0)->first(); if (!$r) return null;
                $n = Facts::repairName($r); $p = Facts::pounds((int) $r->price_pence);
                return ['kind' => 'price', 'title' => mb_substr($n, 0, 80), 'words' => $say("Need ".(preg_match('/^[aeiou]/i', $n) ? 'an' : 'a')." $n repair? It's $p at $where. That's the price on our till today. Pop in, or send us a message to book.", Facts::cap($n)." repair: $p at $where. Message us to book.", "Is your ".preg_replace('/ (screen|battery)$/', '', $n)." having a bad week? We'll sort the ".(preg_match('/ (screen|battery)$/', $n, $m) ? $m[1] : 'repair')." for $p. Pop in and say hello, or message us to book."),
                    'art' => $art('mint', $p, Facts::cap($n), "At $where"), 'targets' => ['facebook', 'gbp'], 'note' => 'This is your own price, from your POS.'];
            case 'phone':
                $x = Facts::phones($shop, 50)->firstWhere('id', (int) $id); if (!$x) return null; $p = Facts::pounds((int) ($x->website_price_pence ?: $x->price_pence));
                return ['kind' => 'price', 'title' => mb_substr($x->name, 0, 80), 'words' => $say("In the shop now: $x->name, $p. Come and see it at $where, or message us and we'll put it to one side.", "$x->name, $p. In the shop now at $where.", "Look what's on our shelf! $x->name for $p. Come and have a play with it at $where."),
                    'art' => $art('white', $p, $x->name, 'In the shop now'), 'targets' => ['facebook', 'instagram'], 'note' => "From your stock: $x->stock here when Eva wrote this."];
            case 'offer':
                $o = Facts::offers($shop, $day)->firstWhere('id', (int) $id); if (!$o) return null;
                $off = $o->kind === 'percent' ? ((int) $o->value).'% off' : Facts::pounds((int) $o->value).' off each item'; $on = $o->category ? mb_strtolower($o->category) : 'at the till';
                $until = $o->ends_on ? 'Until '.CarbonImmutable::parse($o->ends_on)->format('j F') : 'Ask in the shop'; $min = $o->min_spend_pence ? ' when you spend '.Facts::pounds((int) $o->min_spend_pence).' or more' : '';
                $line = "$off".($o->category ? " $on" : '')."$min with the code $o->code".($o->ends_on ? ', '.lcfirst($until) : '');
                return ['kind' => 'offer', 'title' => mb_substr($off.($o->category ? " $on" : ''), 0, 80), 'words' => $say("Get $line. Use it at $where.", Facts::cap($line).'.', "Here's a little something for you: $line. See you at $where!"),
                    'art' => $art('yellow', $off, $o->category ? $on : "Code $o->code", $until), 'targets' => ['gbp', 'facebook'], 'note' => "This is the offer you made in your POS, code $o->code. Eva never makes up a discount."];
            case 'hours':
                $d = CarbonImmutable::parse($id); if (!in_array($id, Facts::specialClosures($shop, $b, CarbonImmutable::now('Europe/London')), true)) return null; $on = $d->format('l j F');
                return ['kind' => 'hours', 'title' => 'Closed '.$d->format('j M'), 'words' => $say("We're closed on $on at $where. Need something before then? Pop in or message us and we'll fit you in where we can.", "$where is closed on $on.", "A heads up from all of us at $where: we're closed on $on. If your phone can't wait, come and see us before then!"),
                    'art' => $art('mint', 'We are closed', $d->format('l'), $d->format('j F')), 'targets' => ['facebook', 'gbp'], 'note' => 'From the closed days saved in your POS.'];
            case 'photo':
                return ['kind' => 'before_after', 'title' => 'Before and after', 'words' => $say("Before and after, done on our bench at $where. Got one that looks like the first photo? Bring it in.", "Before and after, from our bench at $where.", "We do love a good before and after! This one was done on our bench at $where. Yours could be next."),
                    'art' => null, 'targets' => ['instagram', 'facebook'], 'note' => 'It waits for your own photo. Eva never makes up a repair.'];
            case 'seen':
                [$from, $topic] = explode(':', $id, 2) + [1 => '']; $w = WatchShops::seen($shop, (int) $from); $own = $w ? self::forTopic($shop, $topic, $day) : null; $d = $own ? self::make($shop, $own, $style, $day) : null;
                return $d ? ['kind' => $d['kind'], 'note' => "The idea came from a post by $w->name. Eva wrote it new for your shop; none of their words or pictures are used."] + $d : null;
        }

        return null;
    }

    /** The shop's own post on the same subject, or none when the POS holds nothing to say about it. */
    public static function forTopic(int $shop, string $topic, string $day): ?string
    {
        $repair = fn (string $like) => ($r = Facts::repairs($shop, 40)->first(fn ($r) => preg_match($like, $r->repair_name))) ? "repair:$r->id" : null;
        return match ($topic) {
            'before_after' => 'photo:own', 'price' => $repair('/./'), 'screen' => $repair('/screen|display|lcd/i') ?? 'tip:screen', 'battery' => $repair('/batter/i') ?? 'tip:battery',
            'charging' => 'tip:charging', 'water' => 'tip:water', 'phones' => ($x = Facts::phones($shop, 1)->first()) ? "phone:$x->id" : null, 'offer' => ($o = Facts::offers($shop, $day)->first()) ? "offer:$o->id" : null, 'tip' => 'tip:'.array_keys(self::TIPS)[$shop % count(self::TIPS)], default => null,
        };
    }
}
