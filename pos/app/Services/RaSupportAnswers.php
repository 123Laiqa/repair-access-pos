<?php

namespace App\Services;

use App\Support\{RaRetailFeatureMap, RaShopFeatures};
use Illuminate\Support\Facades\Route;

/**
 * Instant answers for the Repair Agent chat: a greeting, an approved help guide, or the right POS page. Plain word
 * matching, not an AI model: nothing leaves the POS and nothing is made up. The message still waits for the support
 * team in Super Admin.
 */
final class RaSupportAnswers
{
    /** Pages this person can open: [route, name, words people use]. Each one is offered only while its switch is on. */
    public static function pages($u): array
    {
        $shop = (int) $u->ra_shop_id;
        $manager = in_array($u->ra_role, ['owner', 'manager'], true);
        $owner = $u->ra_role === 'owner';
        $all = [
            ['ra.repairs', 'Repairs', 'repair ticket job book booking new collect collection status technician', true],
            ['ra.checkout', 'Checkout', 'sell sale till payment pay card cash refund receipt basket', $u->ra_role !== 'technician'],
            ['ra.customers', 'Customers', 'customer phone number history', true],
            ['ra.inventory', 'Stock', 'stock inventory quantity imei serial add', $manager],
            ['ra.stock-wizard', 'Add stock', 'add stock item product new', $manager && config('ra_pos_tools.stock_wizard')],
            ['ra.staff', 'Staff', 'staff employee user login cashier technician password add', $owner],
            ['ra.labels', 'Labels', 'print label barcode sticker', $u->ra_role !== 'technician' && RaLabels::available()],
            ['ra.reports', 'Reports', 'report takings sales profit', $manager],
            ['ra.returns.index', 'Returns', 'return refund', $manager],
            ['ra.repair-grid', 'Repair prices', 'repair price change edit', $manager && config('ra_pos_tools.repair_price_grid')],
            ['ra.po.index', 'Purchase orders', 'purchase order supplier', $manager],
            ['ra.branches', 'Branches', 'branch address opening hours', $owner],
            ['ra.hardware', 'Hardware', 'printer print receipt scanner drawer hardware', $manager],
            ['ra.marketing', 'Marketing', 'marketing facebook instagram google ads post', $manager && RaMarketing::enabled()],
            ['ra.integrations', 'Integrations', 'connect integration xero quickbooks google', $owner && config('ra_platform_tools.integrations_directory')],
            ['ra.website.hub', 'Website Management', 'website site design domain logo', $owner],
            ['ra.move', 'Move from another POS', 'move import switch transfer old system data customers repairdesk epos', $owner && RaShopMove::enabled()],
            ['ra.features.shop', 'Plugins', 'manage features settings feature switch turn off module', $owner],
            ['ra.stripe.settings', 'Stripe', 'stripe online payment', $owner],
            ['ra.terminals', 'Card terminals', 'card reader terminal machine', $owner],
            ['ra.tax.settings', 'Tax settings', 'vat tax', $owner],
            ['ra.royal-mail.settings', 'Royal Mail', 'royal mail delivery postage shipping', $owner],
        ];
        // Manage features decides by page address, the same way the feature gate does.
        return array_values(array_filter($all, function ($p) use ($shop) {
            if (!$p[3] || !Route::has($p[0])) return false;
            if (RaAppWeb::inside() && RaAppWeb::sells(route($p[0], [], false))) return false;
            $feature = RaRetailFeatureMap::key(route($p[0], [], false));
            return $feature === null || RaShopFeatures::allows($shop, $feature);
        }));
    }

    private const SKIP = ['the', 'and', 'for', 'how', 'can', 'you', 'what', 'where', 'why', 'does', 'did', 'our', 'your', 'with', 'this', 'that', 'from', 'into', 'have',
        'please', 'thanks', 'help', 'need', 'want', 'hello', 'are', 'was', 'not', 'there', 'when', 'who', 'pos', 'shop', 'page', 'find', 'about', 'some', 'any', 'get', 'make'];

    /** @return string[] */
    private static function words(string $text): array
    {
        preg_match_all('/[a-z0-9]{3,}/', mb_strtolower($text), $m);
        // A simple plural rule, so "labels" finds "label".
        return array_values(array_unique(array_map(fn ($w) => strlen($w) > 4 && str_ends_with($w, 's') && !str_ends_with($w, 'ss') ? substr($w, 0, -1) : $w, array_diff($m[0], self::SKIP))));
    }

    /** The reply to a shop user's message. $told: they already know the message goes to a person. */
    public static function reply($user, string $body, bool $told): string
    {
        $text = trim(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', mb_strtolower($body)) ?? '');
        if (preg_match('/^(hi|hii+|hey|hello|hiya|yo|salam|assalam\w*( o)?( alaikum)?|good (morning|afternoon|evening))( there| repair agent)?$/u', $text)) {
            return 'Hi! What do you need help with? Ask me something like "How do I add stock?" and I\'ll show you where it is.';
        }
        if (preg_match('/^(thanks|thank you|thank you very much|cheers|ok|okay|great|perfect)$/u', $text)) return 'You\'re welcome.';

        $words = self::words($body);
        $wait = $told ? '' : ' Your message has also gone to the Repair Access support team, who will reply here.';
        if (preg_match('/\b(person|human|someone|agent|call me|speak to|talk to)\b/', $text)) return 'I\'ve passed this to the Repair Access support team. A person will reply here.';

        $found = self::matches($user, $words);
        if (!$found) return $told ? 'I don\'t have an answer for that. The support team will reply here.' : 'I don\'t have an answer for that, so I\'ve passed it to the Repair Access support team. They will reply here.';
        $show = self::best($found);
        return (count($show) > 1 ? 'These pages should help:' : 'This page should help:')."\n".implode("\n", $show).($wait ? "\n".trim($wait) : '');
    }

    /** Help guides and pages for Repair Agent Pro, or null when nothing fits. */
    public static function pagesFor($user, string $body): ?string
    {
        $show = self::best(self::matches($user, self::words($body)));
        return $show ? (count($show) > 1 ? 'These pages should help:' : 'This page should help:')."\n".implode("\n", $show) : null;
    }

    private static function matches($user, array $words): array
    {
        $found = [];
        if ($words && RaHelpGuides::available() && Route::has('ra.help.show')) {
            foreach (RaHelpGuides::search('', false) as $g) {
                $hits = count(array_intersect($words, self::words($g->title)));
                if ($hits) $found[] = [$hits * 3 + count(array_intersect($words, self::words((string) $g->customer_body))), 'Help guide: '.$g->title, route('ra.help.show', $g->slug, false)];
            }
        }
        foreach (self::pages($user) as [$name, $label, $use]) {
            $hits = count(array_intersect($words, self::words($use)));
            if ($hits) $found[] = [$hits * 2 + count(array_intersect($words, self::words($label))), $label, route($name, [], false)];
        }
        return $found;
    }

    /** The closest one to three. */
    private static function best(array $found): array
    {
        if (!$found) return [];
        usort($found, fn ($a, $b) => $b[0] <=> $a[0]);
        $best = $found[0][0];
        $show = [];
        foreach ($found as [$score, $label, $path]) if ($score >= $best - 1 && count($show) < 3) $show[$path] ??= $label.': '.$path;
        return $show;
    }
}
