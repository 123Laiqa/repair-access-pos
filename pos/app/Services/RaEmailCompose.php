<?php

namespace App\Services;

use App\Services\BusinessEmail\EmailTemplateCatalogue as Catalogue;
use App\Services\Email\RaEmailDesigns;
use Illuminate\Support\Facades\DB;

/** The designed compose box: template text inside the shop's email design, edited in place and sent as HTML. */
final class RaEmailCompose
{
    public static function enabled(): bool
    {
        return RaEmailManagement::enabled() && (bool) config('ra_business_email.designed_compose', true);
    }

    /** The email around an already sanitised body: the shop's chosen design, or the plain one-column layout. */
    private static function shell(int $shop, string $body, string $subject): string
    {
        return RaEmailDesigns::libraryOn() ? RaEmailDesigns::renderLibrary($shop, $body, $subject)
            : RaEmailTemplates::layout($body, (string) DB::table('ra_shops')->where('id', $shop)->value('name'));
    }

    /** @return array{0:string,1:string} the full HTML email and its plain-text copy */
    public static function designed(int $shop, string $bodyHtml, string $subject): array
    {
        $body = RaEmailTemplates::sanitise($bodyHtml);
        return [self::shell($shop, $body, $subject), RaEmailTemplates::textOf($body)];
    }

    /** Where the shop's logo in its emails is served from. */
    public static function imageHost(): string
    {
        $u = parse_url(route('ra.website.media', ['shop' => 1, 'file' => 'logo.png']));
        return ($u['scheme'] ?? 'https').'://'.($u['host'] ?? 'localhost').(isset($u['port']) ? ':'.$u['port'] : '');
    }

    /** Placeholders still shown as [customer name] (or [customer_name]) in a text. */
    public static function unfilled(string $text): array
    {
        if (!self::enabled()) return [];
        $text = preg_replace('/^>.*$/m', '', $text); // quoted earlier messages are somebody else's words
        $out = [];
        foreach (array_keys(Catalogue::PLACEHOLDERS) as $k) {
            if (str_contains($text, '['.str_replace('_', ' ', $k).']') || str_contains($text, '['.$k.']')) $out[] = str_replace('_', ' ', $k);
        }
        return $out;
    }

    /** Everything the page needs to insert and fill templates without reloading. */
    public static function editor($u, int $mailbox): array
    {
        $shop = (int) $u->ra_shop_id;
        $signature = (string) (app(RaEmailManagement::class)->signature($u, $mailbox) ?? '');
        $values = RaEmailTemplates::shopValues($shop);
        // No public details confirmed yet: use the ones already printed in the footer of the shop's emails.
        $v = RaEmailDesigns::shopVars($shop);
        $values['branch_phone'] = $values['branch_phone'] ?: ($v['shop_phones'][0]['number'] ?? '');
        $values['branch_email'] = $values['branch_email'] ?: $v['shop_email'];
        $values['branch_address'] = $values['branch_address'] ?: $v['shop_address'];
        $values += ['staff_name' => (string) $u->name, 'signature' => $signature !== '' ? $signature : $u->name."\n".$values['shop_name']];
        $templates = [];
        foreach (app(RaEmailTemplates::class)->list($shop) as $t) {
            $templates[$t['ref']] = ['cat' => (string) $t['category'], 'subject' => (string) $t['subject'], 'body' => RaEmailTemplates::sanitise((string) $t['body_html'])];
        }
        return ['shell' => self::shell($shop, '<p>%%RA-BODY%%<a href="https://example.com">x</a></p>', '%%RA-SUBJECT%%'), 'values' => array_filter($values, fn ($x) => $x !== ''), 'templates' => $templates,
            'keys' => array_keys(Catalogue::PLACEHOLDERS)];
    }
}
