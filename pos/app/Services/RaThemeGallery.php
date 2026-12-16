<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Who may change the public Theme Store gallery (decision 16 Dec 2026):
 * - super_admin: everything, including prices, licences and gallery roles.
 * - publisher (a designated Soft Access developer): publish, unpublish and update themes in the gallery only.
 * - drafter (the CRM agent's account): prepare and update drafts (unlisted themes) and run preview checks; never publish.
 * A shop owner's "Go live on my main domain" is a separate permission and is not affected.
 * Every change is kept in ra_theme_publications with the actor, their role and the theme version.
 */
final class RaThemeGallery
{
    public const ROLES = ['publisher' => 'Publisher (Soft Access developer)', 'drafter' => 'Drafts and checks only (CRM agent)'];

    public static function roleOf(?object $u): ?string
    {
        if (!$u || ($u->ra_status ?? null) !== 'active' || (method_exists($u, 'trashed') && $u->trashed())) return null;
        if ($u->ra_role === 'super_admin') return 'super_admin';
        // Gallery roles are for platform staff accounts only, never shop staff.
        if ($u->ra_shop_id || !Schema::hasTable('ra_theme_gallery_roles')) return null;
        $r = DB::table('ra_theme_gallery_roles')->where('user_id', $u->id)->value('role');
        return isset(self::ROLES[$r]) ? $r : null;
    }

    public static function canPublish(?string $role): bool
    {
        return in_array($role, ['super_admin', 'publisher'], true);
    }

    public static function grant(int $actor, string $email, string $role): void
    {
        if (!isset(self::ROLES[$role])) throw ValidationException::withMessages(['role' => 'Choose a gallery role.']);
        $u = DB::table('users')->where('email', strtolower(trim($email)))->whereNull('deleted_at')->first();
        if (!$u || $u->ra_status !== 'active') throw ValidationException::withMessages(['email' => 'No active account with that email.']);
        if ($u->ra_shop_id || $u->ra_role === 'super_admin') throw ValidationException::withMessages(['email' => 'Gallery roles are for platform staff accounts, not shop staff or Super Admins.']);
        DB::table('ra_theme_gallery_roles')->updateOrInsert(['user_id' => $u->id], ['role' => $role, 'granted_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => 'themes.gallery_role_granted',
            'details' => json_encode(['user_id' => $u->id, 'role' => $role]), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function revoke(int $actor, int $userId): void
    {
        $n = DB::table('ra_theme_gallery_roles')->where('user_id', $userId)->delete();
        if ($n) DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => 'themes.gallery_role_revoked',
            'details' => json_encode(['user_id' => $userId]), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function record(string $slug, ?string $version, string $action, object $actor, string $role, array $details = []): void
    {
        if (!Schema::hasTable('ra_theme_publications')) return;
        DB::table('ra_theme_publications')->insert(['slug' => $slug, 'version' => $version, 'action' => $action, 'actor_id' => $actor->id,
            'actor_role' => $role, 'details' => $details ? json_encode($details) : null, 'created_at' => now()]);
    }

    /**
     * Saves gallery settings within the actor's role. A drafter may only change a theme that is not in the gallery and
     * can never list it. Returns the history action recorded.
     */
    public static function save(object $actor, string $role, string $slug, bool $listed, array $filters, ?string $pinned): string
    {
        $row = DB::table('ra_theme_catalogue')->where('slug', $slug)->first();
        $wasListed = $row ? (bool) $row->listed : true;
        if (!self::canPublish($role)) {
            if ($wasListed) throw ValidationException::withMessages(['listed' => 'This theme is published. Only a publisher can change it; save your changes as a draft of an unlisted theme.']);
            if ($listed) throw ValidationException::withMessages(['listed' => 'You can prepare drafts and run checks, but publishing needs a publisher or Super Admin.']);
        }
        app(RaThemeShop::class)->saveCatalogue($slug, $actor->id, $listed, $filters, $pinned);
        $action = !self::canPublish($role) ? 'draft_saved' : ($listed && !$wasListed ? 'published' : (!$listed && $wasListed ? 'unpublished' : 'updated'));
        $t = RaThemeShop::catalogue(false)[$slug] ?? null;
        self::record($slug, $t['version'] ?? $pinned, $action, $actor, $role, ['listed' => $listed, 'filters' => array_values($filters), 'pinned' => $pinned ?: null]);
        return $action;
    }

    /** Preview check: the design loads on the storefront contract, its skin and thumbnails are present. */
    public static function check(object $actor, string $role, string $slug): array
    {
        $t = RaThemeShop::catalogue(false)[$slug] ?? null;
        if (!$t) throw ValidationException::withMessages(['slug' => 'Unknown theme.']);
        $html = RaStorefrontThemes::template($t);
        $results = [
            ['Ready to preview', $t['status'] === 'ready'],
            ['Page loads with the storefront placeholders', $html !== null],
            ['Design layer found', $t['skin'] === null || ($html !== null && str_contains($html, 'id="ra-theme-skin"'))],
            ['Desktop thumbnail', $t['thumbnail'] !== null && is_file($t['dir'].'/'.$t['thumbnail'])],
            ['Mobile thumbnail', $t['thumbnail_mobile'] !== null && is_file($t['dir'].'/'.$t['thumbnail_mobile'])],
            ['At least one filter', (bool) $t['filter_keys']],
            ['No outside code or imports', $html !== null && !preg_match('~<script[^>]+src=["\']https?://|@import~i', $html)],
        ];
        $ok = !in_array(false, array_column($results, 1), true);
        self::record($slug, $t['version'], 'checked', $actor, $role, ['passed' => $ok, 'failed' => array_column(array_filter($results, fn ($r) => !$r[1]), 0)]);
        return ['ok' => $ok, 'results' => $results, 'version' => $t['version']];
    }

    public static function history(int $limit = 100)
    {
        if (!Schema::hasTable('ra_theme_publications')) return collect();
        return DB::table('ra_theme_publications as p')->leftJoin('users as u', 'u.id', '=', 'p.actor_id')->orderByDesc('p.id')->limit($limit)
            ->get(['p.*', 'u.name as actor_name']);
    }
}
