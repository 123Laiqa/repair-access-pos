<?php

namespace App\Services\ShopJobs;

use App\Services\AgentPro\AgentProRouter;
use App\Services\AgentPro\AgentProSettings;
use App\Services\RaEmailTemplates;
use Illuminate\Support\Facades\DB;

/**
 * The only place the set jobs meet an AI, and only for wording. It gets the kind of message or the day's five figures: never a customer,
 * a phone number, an email, a repair or the shop's name. What comes back is checked, and our own words are used when it is not right.
 */
final class JobWords
{
    /** The placeholders each message must keep. The POS fills them in. */
    public const KEEP = ['collect' => ['customer_name', 'device', 'signature'], 'late' => ['customer_name', 'device', 'signature'], 'reviews' => ['customer_name', 'signature']];
    private const ABOUT = [
        'collect' => 'a reminder that the customer\'s repaired device is ready and still waiting in the shop',
        'late' => 'an apology that a repair is taking longer than promised, saying we will be in touch as soon as it is ready',
        'reviews' => 'a thank you after a repair, asking every customer the same way for a Google review; the link is added underneath by the system',
    ];

    /** Cheapest model first. Empty while paid AI is off, or once the shop's monthly limit is reached. */
    private static function models(int $shop): array
    {
        if (!AgentProSettings::ready()) return [];
        $spent = (int) DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', '>=', now()->startOfMonth()->toDateString())->sum('cost_micropence');
        if ($spent >= (int) AgentProSettings::all()['month_cap_pence'] * 1_000_000) return [];
        $m = AgentProSettings::models(false);
        usort($m, fn ($a, $b) => $a['in'] + $a['out'] <=> $b['in'] + $b['out']);
        return $m;
    }

    public static function available(int $shop): bool
    {
        return (bool) self::models($shop);
    }

    private static function ask(int $shop, string $system, string $say): ?string
    {
        if (!$m = self::models($shop)) return null;
        $r = AgentProRouter::ask($m, $system, [['role' => 'user', 'content' => $say]], null);
        if (!$r) return null;
        DB::table('ra_agent_pro_use')->insertOrIgnore(['ra_shop_id' => $shop, 'day' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', now()->toDateString())->incrementEach(['ai_calls' => 1, 'cost_micropence' => $r['cost']], ['updated_at' => now()]);
        return $r['text'];
    }

    /** One friendly sentence above the figures. It may hold no figure of its own, so it can never disagree with the POS. */
    public static function summary(int $shop, array $lines): ?string
    {
        $t = self::ask($shop, 'You write one short, plain, friendly sentence that opens a phone repair shop owner\'s end of day summary. The figures are listed below it, so never write a number, an amount or a percentage, in digits or in words. No greeting, no advice, no question.', implode("\n", $lines));
        $t = $t === null ? '' : trim(preg_replace('/\s+/', ' ', $t));
        return $t !== '' && mb_strlen($t) <= 240 && !preg_match('/[\d£$%@{}<>]|https?:|\b(one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|dozen|half|hundred|thousand|double|twice)\b/iu', $t) ? $t : null;
    }

    /** New words for a message, with the placeholders kept. Null when the AI is off or its answer was not usable. */
    public static function suggest(int $shop, string $job): ?string
    {
        $keep = implode(' ', array_map(fn ($k) => '{{'.$k.'}}', self::KEEP[$job]));
        $t = self::ask($shop, 'You write short, polite emails for a UK phone repair shop, in plain British English. Write only the email\'s words, no subject line. Keep under 90 words. Use each of these placeholders exactly as written, and no others: '.$keep.'. Never write a number, a price, a date, a link, a phone number or an email address, and promise nothing.', 'Write '.self::ABOUT[$job].'.');
        return $t !== null && self::usable($t, $job) ? trim($t) : null;
    }

    private static function usable(string $t, string $job): bool
    {
        preg_match_all('/\{\{\s*([a-z_]+)\s*\}\}/', $t, $m);
        $rest = preg_replace('/\{\{\s*[a-z_]+\s*\}\}/', '', $t);
        return mb_strlen($t) <= 1200 && !array_diff(self::KEEP[$job], $m[1]) && !array_diff($m[1], self::KEEP[$job]) && !preg_match('/[\d£$@{}<>\[\]]|https?:|www\./iu', $rest);
    }

    /** The shop's words as plain text, for the box on the page. */
    public static function text(array $template): string
    {
        return RaEmailTemplates::textOf(RaEmailTemplates::sanitise((string) $template['body_html']));
    }

    /** Saves the shop's own words as its copy of the template, the same one it can edit in Email templates. */
    public static function save(object $u, string $job, string $subject, string $text): void
    {
        $t = ShopJobs::template((int) $u->ra_shop_id, $job); $text = trim(str_replace("\r", '', $text));
        if ($text === self::text($t) && trim($subject) === $t['subject']) return;
        $lib = app(RaEmailTemplates::class);
        $html = implode('', array_map(fn ($p) => '<p>'.nl2br(e(trim($p)), false).'</p>', array_filter(preg_split('/\n{2,}/', $text), fn ($p) => trim($p) !== '')));
        RaEmailTemplates::placeholders($text, 'text'); RaEmailTemplates::placeholders($subject, 'subject'); // before a copy is made
        $id = $t['source'] === 'shop' ? $t['id'] : $lib->copy($u, $t['ref']);
        $lib->update($u, $id, ['name' => $t['name'], 'subject' => $subject, 'body_html' => $html, 'category' => $t['category']]);
    }
}
