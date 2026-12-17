<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;

/**
 * Help guides: one shared, versioned set of support articles (item 18 of the 17 Dec brief).
 * Each article has a customer guide, which shop staff read in the POS once it is approved, and two
 * handover notes (frontend and backend) that only Super Admin staff can read. Every save is a new version.
 */
final class RaHelpGuides
{
    /** Topics that have a switch of their own rather than a Manage Features entry. */
    public const EXTRA_TOPICS = [
        'email-reports' => 'Email reports',
        'giveaways' => 'Giveaways',
        'starter-menus' => 'Starter menus',
        'delivery-methods' => 'Delivery methods',
        'notification-panel' => 'Notification bell',
        'legal-pages' => 'Terms and Privacy pages',
    ];

    public static function available(): bool
    {
        return (bool) config('ra_help_guides.enabled') && Schema::hasTable('ra_help_articles');
    }

    public static function canEdit(?User $u): bool
    {
        return $u !== null && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed();
    }

    public static function canRead(?User $u): bool
    {
        return $u !== null && $u->ra_status === 'active' && !$u->trashed() && ($u->ra_role === 'super_admin' || (int) $u->ra_shop_id > 0);
    }

    /** @return array<string, string> feature key => name, for the coverage list and the article form */
    public static function topics(): array
    {
        $t = [];
        foreach (RaShopFeatures::DEFINITIONS as $key => $d) $t[$key] = $d['name'];
        return $t + self::EXTRA_TOPICS;
    }

    /** Articles with their current version. Shop staff see approved customer guides only, at the approved version. */
    public static function search(string $q, bool $staffView): array
    {
        $q = trim($q);
        $rows = DB::table('ra_help_articles as a')
            ->join('ra_help_article_versions as v', function ($j) use ($staffView) {
                $j->on('v.ra_help_article_id', '=', 'a.id')->on('v.version', '=', $staffView ? 'a.current_version' : 'a.approved_version');
            })
            ->when(!$staffView, fn ($w) => $w->where('a.status', 'approved')->whereNotNull('a.approved_version'))
            ->when($q !== '', function ($w) use ($q, $staffView) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $w->where(function ($x) use ($like, $staffView) {
                    $x->where('v.title', 'like', $like)->orWhere('v.customer_body', 'like', $like)->orWhere('a.feature_key', 'like', $like);
                    if ($staffView) $x->orWhere('v.frontend_notes', 'like', $like)->orWhere('v.backend_notes', 'like', $like);
                });
            })
            ->orderBy('v.title')
            ->get(['a.id', 'a.slug', 'a.feature_key', 'a.status', 'a.delivery_verified', 'a.current_version', 'a.approved_version', 'a.release_tag', 'a.updated_at', 'v.title', 'v.customer_body']);

        return $rows->all();
    }

    public static function article(int $id): ?object
    {
        return DB::table('ra_help_articles')->where('id', $id)->first();
    }

    public static function bySlug(string $slug): ?object
    {
        return DB::table('ra_help_articles')->where('slug', $slug)->first();
    }

    public static function version(int $article, int $version): ?object
    {
        return DB::table('ra_help_article_versions')->where('ra_help_article_id', $article)->where('version', $version)->first();
    }

    public static function history(int $article): array
    {
        return DB::table('ra_help_article_versions as v')->leftJoin('users as u', 'u.id', '=', 'v.edited_by')
            ->where('v.ra_help_article_id', $article)->orderByDesc('v.version')
            ->get(['v.version', 'v.title', 'v.change_note', 'v.created_at', 'u.name as editor'])->all();
    }

    /** Create an article or add a new version to it. Shops keep seeing the approved version until the new one is approved. */
    public static function save(?int $id, array $d, int $actor): int
    {
        return DB::transaction(function () use ($id, $d, $actor) {
            $now = now();
            if ($id === null) {
                $slug = self::uniqueSlug($d['title']);
                $id = (int) DB::table('ra_help_articles')->insertGetId([
                    'slug' => $slug, 'feature_key' => $d['feature_key'] ?? null, 'title' => $d['title'], 'status' => 'draft',
                    'delivery_verified' => (bool) ($d['delivery_verified'] ?? true), 'current_version' => 1,
                    'updated_by' => $actor, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $version = 1;
            } else {
                $a = DB::table('ra_help_articles')->where('id', $id)->lockForUpdate()->first();
                abort_unless($a, 404);
                $version = (int) $a->current_version + 1;
                DB::table('ra_help_articles')->where('id', $id)->update([
                    'feature_key' => $d['feature_key'] ?? null, 'title' => $d['title'],
                    'delivery_verified' => (bool) ($d['delivery_verified'] ?? true), 'current_version' => $version,
                    'updated_by' => $actor, 'updated_at' => $now,
                ]);
            }
            DB::table('ra_help_article_versions')->insert([
                'ra_help_article_id' => $id, 'version' => $version, 'title' => $d['title'],
                'customer_body' => $d['customer_body'], 'frontend_notes' => $d['frontend_notes'] ?? null,
                'backend_notes' => $d['backend_notes'] ?? null, 'change_note' => $d['change_note'] ?? null,
                'edited_by' => $actor, 'created_at' => $now,
            ]);

            return $id;
        });
    }

    /** Approve the current version. Shop staff then see exactly that version until the next approval. */
    public static function approve(int $id, int $actor, ?string $release): void
    {
        $a = self::article($id);
        abort_unless($a, 404);
        DB::table('ra_help_articles')->where('id', $id)->update([
            'status' => 'approved', 'approved_version' => $a->current_version, 'release_tag' => $release ?: null,
            'updated_by' => $actor, 'updated_at' => now(),
        ]);
    }

    /** Put an earlier version back as a new draft version, so the history stays whole. */
    public static function restore(int $id, int $version, int $actor): void
    {
        $v = self::version($id, $version);
        abort_unless($v, 404);
        $a = self::article($id);
        self::save($id, ['title' => $v->title, 'feature_key' => $a->feature_key, 'customer_body' => $v->customer_body,
            'frontend_notes' => $v->frontend_notes, 'backend_notes' => $v->backend_notes,
            'delivery_verified' => (bool) $a->delivery_verified, 'change_note' => 'Restored version '.$version], $actor);
    }

    /** @return array<string, string> topics with no article yet */
    public static function missing(): array
    {
        $have = DB::table('ra_help_articles')->whereNotNull('feature_key')->pluck('feature_key')->all();

        return array_diff_key(self::topics(), array_flip($have));
    }

    /** Approved customer guides as Markdown, for a release folder. Handover notes are never included. */
    public static function releaseMarkdown(?string $release = null): string
    {
        $rows = DB::table('ra_help_articles as a')
            ->join('ra_help_article_versions as v', function ($j) {
                $j->on('v.ra_help_article_id', '=', 'a.id')->on('v.version', '=', 'a.approved_version');
            })
            ->where('a.status', 'approved')
            ->when($release, fn ($w) => $w->where('a.release_tag', $release))
            ->orderBy('v.title')->get(['v.title', 'v.customer_body', 'a.delivery_verified']);
        $out = ['# Repair Access help guides'.($release ? ' ('.$release.')' : ''), ''];
        foreach ($rows as $r) {
            $out[] = '## '.$r->title;
            if (!$r->delivery_verified) $out[] = '_Email delivery for this feature has not been tested yet._';
            $out[] = '';
            $out[] = trim($r->customer_body);
            $out[] = '';
        }

        return implode("\n", $out);
    }

    /** The first article (Email reports), added once as a draft when the guides open with none. */
    public static function ensureStarter(int $actor): void
    {
        if (DB::table('ra_help_articles')->where('slug', 'email-reports')->exists()) return;
        $id = self::save(null, [
            'title' => 'Email reports',
            'feature_key' => 'email-reports',
            'delivery_verified' => false,
            'customer_body' => self::EMAIL_REPORTS_GUIDE,
            'frontend_notes' => self::EMAIL_REPORTS_FRONTEND,
            'backend_notes' => self::EMAIL_REPORTS_BACKEND,
            'change_note' => 'First version',
        ], $actor);
        DB::table('ra_help_articles')->where('id', $id)->update(['slug' => 'email-reports']);
    }

    private static function uniqueSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title) ?: 'guide', 70, '');
        $slug = $base;
        for ($i = 2; DB::table('ra_help_articles')->where('slug', $slug)->exists(); $i++) $slug = $base.'-'.$i;

        return $slug;
    }

    private const EMAIL_REPORTS_GUIDE = <<<'TXT'
Get a short summary of your shop by email, every morning or every Monday.

Who can use it: the shop owner and managers. Each person turns it on for themselves, and the report goes only to the email address on their own staff account.

How to turn it on:
1. Open Email reports in the POS.
2. Tick "Every morning (yesterday)", "Every Monday (last week)", or both.
3. Press Save.

What the report shows:
- Takings, the number of sales and the VAT included.
- Refunds.
- Repairs booked in, collected, still open and past their due date.
- Takings by branch, when you have more than one branch.
- Your five best sellers.

When it arrives: after 7 AM UK time. The daily report covers yesterday, and the weekly report covers Monday to Sunday of last week. Each person gets each report once.

To stop it, untick the boxes and press Save. The owner can see which staff have it turned on.
TXT;

    private const EMAIL_REPORTS_FRONTEND = <<<'TXT'
Page: /pos/email-reports (route ra.email-reports, POST ra.email-reports.save).
View: resources/views/ra/platform/reports.blade.php. Shows the person's own choices, a sample built from yesterday's figures, and (owner only) who else has it on.
Access: owner and manager only (RaPlatformToolsController::reports / saveReports). Hidden when the switch is off.
TXT;

    private const EMAIL_REPORTS_BACKEND = <<<'TXT'
Code: app/Services/Platform/RaEmailReports.php; controller app/Http/Controllers/RaPlatformToolsController.php.
Switch: RA_EMAIL_REPORTS (config ra_platform_tools.email_reports_enabled), off by default. Send hour: ra_platform_tools.report_hour (7, Europe/London).
Storage: ra_email_report_subscriptions (shop, user, frequency, active); ra_email_report_runs (subscription_id + period_key, unique; status sending/sent/failed, error).
Sending: RaEmailReports::sendDue() sends plain-text mail to the staff account's own address, once per person per period. Only active owners and managers of approved shops.
Runs from: php artisan ra:platform-run (app/Console/Commands/RunRaPlatformTools.php). The code has no schedule entry for it, so the server's cron must run it.
Not verified: that cron entry on the server, and that mail is delivered from staging. Test before switching on.
Test: tests/Feature/RaPlatformToolsTest.php; send a test report to a staff account on staging and check ra_email_report_runs.
Rollback: turn RA_EMAIL_REPORTS off; subscriptions stay and nothing more is sent.
TXT;
}
