<?php

namespace App\Services;

use App\Services\BusinessEmail\EmailTemplateCatalogue as Catalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Email template library: platform defaults (in code) plus each shop's own copies. A template is named by a ref:
 * "platform:<key>" or "shop:<id>". Bodies keep to limited markup and approved {{placeholders}}; values are always
 * HTML-escaped when rendered. Event and mailbox defaults can only be set with a token from a fresh preview.
 */
final class RaEmailTemplates
{
    private const TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'ul', 'ol', 'li', 'a'];
    private const PREVIEW_TTL = 7200;

    public static function canManage($u): bool
    {
        return RaBusinessEmail::member($u) && in_array($u->ra_role, ['owner', 'manager'], true);
    }

    // ---- lookup ---------------------------------------------------------------------------------------------

    /** Platform and shop templates, optionally filtered by words and category. */
    public function list(int $shop, string $q = '', string $category = ''): array
    {
        $rows = [];
        foreach (Catalogue::all() as $t) $rows[] = ['ref' => 'platform:'.$t['key'], 'source' => 'platform'] + $t;
        foreach (DB::table('ra_email_templates')->where('ra_shop_id', $shop)->orderBy('name')->get() as $t) {
            $rows[] = ['ref' => 'shop:'.$t->id, 'source' => 'shop', 'key' => $t->base_key, 'category' => $t->category, 'name' => $t->name,
                'subject' => $t->subject, 'body_html' => $t->body_html, 'updated_at' => $t->updated_at];
        }
        $q = mb_strtolower(trim(mb_substr($q, 0, 100)));
        return array_values(array_filter($rows, fn ($t) => ($category === '' || $t['category'] === $category)
            && ($q === '' || str_contains(mb_strtolower($t['name'].' '.$t['subject'].' '.strip_tags($t['body_html'])), $q))));
    }

    /** One template by ref, scoped to the shop (404 for another shop's copy). */
    public function find(int $shop, string $ref): array
    {
        if (preg_match('/^platform:([a-z0-9_]{1,60})$/', $ref, $m) && ($t = Catalogue::find($m[1]))) {
            return ['ref' => $ref, 'source' => 'platform'] + $t;
        }
        if (preg_match('/^shop:([0-9]{1,18})$/', $ref, $m)) {
            $t = DB::table('ra_email_templates')->where('id', (int) $m[1])->where('ra_shop_id', $shop)->first();
            abort_unless($t, 404);
            return ['ref' => $ref, 'source' => 'shop', 'id' => (int) $t->id, 'key' => $t->base_key, 'category' => $t->category, 'name' => $t->name,
                'subject' => $t->subject, 'body_html' => $t->body_html];
        }
        abort(404);
    }

    // ---- validation -----------------------------------------------------------------------------------------

    /** Names of the placeholders used in a text. Throws if any placeholder is not on the approved list. */
    public static function placeholders(string $text, string $field = 'body_html'): array
    {
        preg_match_all('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', $text, $m);
        $unknown = array_values(array_unique(array_diff($m[1], array_keys(Catalogue::PLACEHOLDERS))));
        if ($unknown) throw ValidationException::withMessages([$field => 'These placeholders are not allowed: '.implode(', ', $unknown).'.']);
        $rest = preg_replace('/\{\{\s*[a-z0-9_]+\s*\}\}/', '', $text);
        if (str_contains($rest, '{{') || str_contains($rest, '}}')) throw ValidationException::withMessages([$field => 'Write placeholders like {{customer_name}}.']);
        return array_values(array_unique($m[1]));
    }

    /** Keep only the limited markup: allowed tags without attributes, plus safe links. */
    public static function sanitise(string $html): string
    {
        $html = preg_replace('#<(script|style|iframe|object|embed|head|title)\b[^>]*>.*?</\1\s*>#is', '', $html);
        $html = preg_replace('/<!--.*?-->/s', '', $html);
        return preg_replace_callback('#<\s*(/?)\s*([a-zA-Z0-9]+)([^>]*)>#', function ($m) {
            $tag = strtolower($m[2]);
            if (!in_array($tag, self::TAGS, true)) return '';
            if ($m[1] === '/') return $tag === 'br' ? '' : "</$tag>";
            if ($tag === 'a') {
                if (preg_match('/href\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $m[3], $h)) {
                    $url = html_entity_decode($h[2] !== '' ? $h[2] : ($h[3] ?? ''), ENT_QUOTES | ENT_HTML5);
                    if (preg_match('#^(https://|mailto:|tel:)[^\s"<>]+$#i', $url)) return '<a href="'.e($url).'">';
                }
                return '<a>';
            }
            return "<$tag>";
        }, $html);
    }

    // ---- rendering ------------------------------------------------------------------------------------------

    /**
     * Render a template. Missing values become '' ($missing = 'blank') or a visible [name] marker for staff to fill in.
     * @return array{subject:string, html:string, text:string}
     */
    public static function render(array $t, array $values, string $missing = 'blank', string $shopName = '', ?int $shop = null, ?string $design = null, bool $preview = false): array
    {
        $value = function (string $k) use ($values, $missing): ?string {
            $v = $values[$k] ?? null;
            if ($v === null || $v === '') return $missing === 'marker' ? '['.$k.']' : '';
            return (string) $v;
        };
        $subject = preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/', fn ($m) => preg_replace('/[\r\n]+/', ' ', (string) $value($m[1])), (string) $t['subject']);
        $subject = trim(preg_replace('/\s+/', ' ', $subject));
        $body = preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/', fn ($m) => nl2br(e((string) $value($m[1])), false), self::sanitise((string) $t['body_html']));
        $text = self::textOf($body);
        // RA_EMAIL_TEMPLATE_DESIGNS: previews show the shop's chosen design (logo, colour, footer); real sends only with
        // RA_EMAIL_TEMPLATE_DESIGNS_SENDING too. Otherwise the plain layout below, unchanged.
        if ($shop && ($preview ? \App\Services\Email\RaEmailDesigns::libraryOn() : \App\Services\Email\RaEmailDesigns::librarySendingOn())) {
            return ['subject' => $subject, 'html' => \App\Services\Email\RaEmailDesigns::renderLibrary($shop, $body, $subject, $preview ? $design : null), 'text' => $text];
        }
        return ['subject' => $subject, 'html' => self::layout($body, $shopName !== '' ? $shopName : (string) ($values['shop_name'] ?? '')), 'text' => $text];
    }

    /** Plain-text fallback from the rendered body. */
    public static function textOf(string $html): string
    {
        $h = preg_replace_callback('#<a href="([^"]*)">(.*?)</a>#is', fn ($m) => strip_tags($m[2]).(strip_tags($m[2]) === html_entity_decode($m[1]) ? '' : ' ('.html_entity_decode($m[1]).')'), $html);
        $h = preg_replace('#<li>#i', '- ', $h);
        $h = preg_replace('#<br\s*/?>#i', "\n", $h);
        $h = preg_replace('#</(p|li|ul|ol)>#i', "\n", $h);
        $h = preg_replace('#</p>#i', "\n", $h);
        $t = html_entity_decode(strip_tags(preg_replace('#<p>#i', "\n", $h)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace("/[ \t]+\n/", "\n", $t);
        return trim(preg_replace("/\n{3,}/", "\n\n", $t));
    }

    /** Mobile-friendly HTML email: one centred column, inline styles only. */
    public static function layout(string $body, string $shopName): string
    {
        $styles = ['<p>' => '<p style="margin:0 0 14px;line-height:1.55">', '<ul>' => '<ul style="margin:0 0 14px;padding-left:20px;line-height:1.55">',
            '<ol>' => '<ol style="margin:0 0 14px;padding-left:20px;line-height:1.55">', '<li>' => '<li style="margin:0 0 4px">',
            '<strong>' => '<strong style="font-weight:700">'];
        $body = strtr(preg_replace('#<p>\s*</p>#', '', $body), $styles);
        $body = preg_replace('#<a href="#', '<a style="color:#1d4ed8" href="', $body);
        $title = e($shopName);
        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$title.'</title></head>'
            .'<body style="margin:0;padding:0;background:#f4f5f7">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f5f7"><tr><td align="center" style="padding:16px 8px">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:8px">'
            .($title !== '' ? '<tr><td style="padding:18px 22px 0;font:700 18px/1.3 Arial,Helvetica,sans-serif;color:#111827">'.$title.'</td></tr>' : '')
            .'<tr><td style="padding:18px 22px 8px;font:16px/1.55 Arial,Helvetica,sans-serif;color:#1f2937">'.$body.'</td></tr>'
            .'</table></td></tr></table></body></html>';
    }

    // ---- shop copies ----------------------------------------------------------------------------------------

    private static function clean(array $in): array
    {
        $d = validator($in, ['name' => 'required|string|max:120', 'subject' => 'nullable|string|max:250', 'body_html' => 'required|string|max:50000',
            'category' => 'required|in:'.implode(',', array_keys(Catalogue::CATEGORIES))])->validate();
        $d['subject'] = trim(preg_replace('/[\r\n]+/', ' ', (string) ($d['subject'] ?? '')));
        self::placeholders($d['subject'], 'subject');
        $d['body_html'] = self::sanitise($d['body_html']);
        self::placeholders($d['body_html']);
        $d['name'] = trim($d['name']);
        return $d;
    }

    public function copy($u, string $ref): int
    {
        abort_unless(self::canManage($u), 403);
        $t = $this->find((int) $u->ra_shop_id, $ref);
        $id = (int) DB::table('ra_email_templates')->insertGetId(['ra_shop_id' => $u->ra_shop_id, 'base_key' => $t['key'] ?? null, 'category' => $t['category'],
            'name' => mb_substr($t['name'].($t['source'] === 'shop' ? ' (copy)' : ''), 0, 120), 'subject' => $t['subject'], 'body_html' => $t['body_html'],
            'created_by' => $u->id, 'updated_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        self::audit((int) $u->ra_shop_id, (int) $u->id, 'template_copied', ['from' => $ref, 'template' => $id]);
        return $id;
    }

    public function update($u, int $id, array $in): void
    {
        abort_unless(self::canManage($u), 403);
        $row = DB::table('ra_email_templates')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->first();
        abort_unless($row, 404);
        $d = self::clean($in);
        DB::table('ra_email_templates')->where('id', $row->id)->update($d + ['updated_by' => $u->id, 'updated_at' => now()]);
        self::audit((int) $u->ra_shop_id, (int) $u->id, 'template_saved', ['template' => $row->id]);
    }

    // ---- preview tokens and defaults ------------------------------------------------------------------------

    private static function revision(array $t): string
    {
        return hash('sha256', $t['subject']."\n".$t['body_html']);
    }

    /** A token proving this user previewed this exact version of the template in the last two hours. */
    public function previewToken($u, string $ref): string
    {
        $t = $this->find((int) $u->ra_shop_id, $ref);
        $exp = time() + self::PREVIEW_TTL;
        return $exp.'.'.hash_hmac('sha256', implode('|', [$u->ra_shop_id, $u->id, $ref, self::revision($t), $exp]), (string) config('app.key'));
    }

    public function previewValid($u, string $ref, string $token): bool
    {
        if (!preg_match('/^([0-9]{10})\.([a-f0-9]{64})$/', $token, $m) || (int) $m[1] < time()) return false;
        $t = $this->find((int) $u->ra_shop_id, $ref);
        return hash_equals(hash_hmac('sha256', implode('|', [$u->ra_shop_id, $u->id, $ref, self::revision($t), $m[1]]), (string) config('app.key')), $m[2]);
    }

    /** Set the template for an event (event:<key>) or a mailbox (mailbox:<id>), only after a preview of this version. */
    public function setDefault($u, string $target, string $ref, string $previewToken): void
    {
        abort_unless(self::canManage($u), 403);
        $shop = (int) $u->ra_shop_id;
        if (preg_match('/^event:([a-z_]{1,40})$/', $target, $m)) {
            if (!isset(Catalogue::EVENTS[$m[1]])) throw ValidationException::withMessages(['target' => 'Choose an event from the list.']);
        } elseif (preg_match('/^mailbox:([0-9]{1,18})$/', $target, $m)) {
            abort_unless(DB::table('ra_business_mailboxes')->where('id', (int) $m[1])->where('ra_shop_id', $shop)->exists(), 404);
        } else {
            throw ValidationException::withMessages(['target' => 'Choose where this template is used.']);
        }
        $this->find($shop, $ref);
        if (!$this->previewValid($u, $ref, $previewToken)) {
            throw ValidationException::withMessages(['preview' => 'Preview this version of the template before making it a default.']);
        }
        DB::table('ra_email_template_defaults')->updateOrInsert(['ra_shop_id' => $shop, 'target' => $target],
            ['template_ref' => $ref, 'set_by' => $u->id, 'updated_at' => now(), 'created_at' => now()]);
        self::audit($shop, (int) $u->id, 'template_default_set', ['target' => $target, 'template' => $ref]);
    }

    public static function defaults(int $shop): array
    {
        return DB::table('ra_email_template_defaults')->where('ra_shop_id', $shop)->pluck('template_ref', 'target')->all();
    }

    /** Values every message from this shop can use: shop name and the confirmed public contact details only. */
    public static function shopValues(int $shop): array
    {
        $name = (string) DB::table('ra_shops')->where('id', $shop)->value('name');
        $contact = [];
        try { $contact = RaStorefrontPublicContact::saved($shop); } catch (\Throwable) {}
        $branch = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at')->orderBy('id')->value('name');
        return ['shop_name' => $name, 'branch_name' => (string) $branch, 'branch_phone' => $contact['phone'] ?? '', 'branch_email' => $contact['email'] ?? '',
            'branch_address' => $contact['address'] ?? '', 'opening_hours' => $contact['opening_hours'] ?? ''];
    }

    public static function audit(int $shop, int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor ?: null, 'action' => 'business_email.'.$action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
