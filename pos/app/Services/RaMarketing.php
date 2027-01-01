<?php

namespace App\Services;

use App\Services\Marketing\{AnthropicBannerProvider, DesignProvider, FakeDesignProvider, FakeGoogleAdsClient, FakeSocialPublisher, GoogleAdsApiClient,
    GoogleAdsClient, HiggsfieldVideoProvider, MetaPublisher, OpenAiImageProvider, SocialPublisher, TikTokPublisher};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Crypt, DB, Schema, Storage, URL};
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Marketing Studio: Google Ads stats, AI designs bought with a prepaid marketing balance at Super Admin prices,
 * and posts to Facebook, Instagram, TikTok and Google Business Profile that publish only after the shop owner approves.
 */
class RaMarketing
{
    public const PLATFORMS = ['google_ads' => 'Google Ads', 'facebook' => 'Facebook Page', 'instagram' => 'Instagram', 'tiktok' => 'TikTok'];
    public const POST_TARGETS = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'gbp' => 'Google Business Profile'];
    public const DESIGN_PROVIDERS = ['fake' => 'Test (no cost)', 'openai' => 'OpenAI images', 'anthropic' => 'Claude (text banners)', 'higgsfield' => 'Higgsfield video'];
    public const MAX_POLLS = 90;

    public static function enabled(): bool
    {
        return (bool) config('ra_marketing.enabled') && Schema::hasTable('ra_social_post_targets');
    }

    public static function adsOn(): bool { return self::enabled() && (bool) config('ra_marketing.google_ads.enabled'); }
    public static function socialOn(): bool { return self::enabled() && (bool) config('ra_marketing.social.enabled'); }
    public static function designOn(): bool { return self::enabled() && (bool) config('ra_marketing.design.enabled'); }

    public static function group(string $platform): string
    {
        return match ($platform) { 'google_ads' => 'google_ads', 'facebook', 'instagram' => 'meta', 'tiktok' => 'tiktok', default => abort(404) };
    }

    public static function groupOn(string $group): bool
    {
        return $group === 'google_ads' ? self::adsOn() : self::socialOn();
    }

    public static function adsClient(): GoogleAdsClient
    {
        $c = (array) config('ra_marketing.google_ads');
        return ($c['provider'] ?? 'fake') === 'google' ? new GoogleAdsApiClient($c) : new FakeGoogleAdsClient();
    }

    public static function adsAccountName(string $id): string
    {
        return 'Google Ads '.substr($id, 0, 3).'-'.substr($id, 3, 3).'-'.substr($id, 6);
    }

    public static function publisher(string $group): SocialPublisher
    {
        $c = (array) config('ra_marketing.social');
        if ($group === 'meta') return ($c['meta_provider'] ?? 'fake') === 'meta' ? new MetaPublisher($c) : new FakeSocialPublisher(['facebook', 'instagram']);
        return ($c['tiktok_provider'] ?? 'fake') === 'tiktok' ? new TikTokPublisher($c) : new FakeSocialPublisher(['tiktok']);
    }

    public static function designProvider(string $name): DesignProvider
    {
        $c = (array) config('ra_marketing.design');
        return match ($name) {
            'openai' => new OpenAiImageProvider($c), 'anthropic' => new AnthropicBannerProvider($c), 'higgsfield' => new HiggsfieldVideoProvider($c),
            default => new FakeDesignProvider(),
        };
    }

    /* ---------- connections ---------- */

    public static function connections(int $shop)
    {
        return DB::table('ra_marketing_connections')->where('ra_shop_id', $shop)->get()->keyBy('platform');
    }

    public static function storeConnections(int $shop, int $user, string $group, array $accounts): array
    {
        $provider = $group === 'google_ads' ? self::adsClient()->name() : self::publisher($group)->name();
        $saved = [];
        DB::transaction(function () use ($shop, $user, $accounts, $provider, &$saved) {
            foreach ($accounts as $platform => $a) {
                if (!isset(self::PLATFORMS[$platform])) continue;
                DB::table('ra_marketing_connections')->updateOrInsert(['ra_shop_id' => $shop, 'platform' => $platform], [
                    'provider' => $provider, 'account_id' => mb_substr((string) $a['account_id'], 0, 120), 'account_name' => mb_substr((string) $a['account_name'], 0, 190),
                    'token_encrypted' => Crypt::encryptString((string) $a['access']), 'refresh_encrypted' => $a['refresh'] ? Crypt::encryptString((string) $a['refresh']) : null,
                    'token_expires_at' => $a['expires_in'] ? now()->addSeconds((int) $a['expires_in']) : null, 'status' => 'active', 'last_error' => null,
                    'connected_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
                $saved[] = $platform;
            }
            self::audit($shop, $user, 'marketing.connected', ['platforms' => $saved, 'provider' => $provider]);
        });
        return $saved;
    }

    public static function disconnect(int $shop, int $user, string $platform): void
    {
        if ($platform === 'google_ads') \App\Services\Marketing\AdsShopLink::withdraw($shop, $user);
        DB::table('ra_marketing_connections')->where('ra_shop_id', $shop)->where('platform', $platform)
            ->update(['status' => 'disconnected', 'token_encrypted' => null, 'refresh_encrypted' => null, 'token_expires_at' => null, 'updated_at' => now()]);
        self::audit($shop, $user, 'marketing.disconnected', ['platform' => $platform]);
    }

    /* ---------- Google Ads ---------- */

    /** Pulls daily totals for every connected shop (or one). Returns [synced shops, failed shops]. */
    public static function syncAds(?int $shop = null): array
    {
        if (!self::adsOn()) return [0, 0];
        $days = (int) config('ra_marketing.google_ads.days_back', 30);
        $to = now('Europe/London')->subDay()->toDateString();
        $from = now('Europe/London')->subDays($days)->toDateString();
        $ok = $bad = 0;
        $conns = DB::table('ra_marketing_connections')->where('platform', 'google_ads')->where('status', 'active')
            ->when($shop, fn ($q) => $q->where('ra_shop_id', $shop))->get();
        foreach ($conns as $c) {
            if (\App\Services\Marketing\AdsShopLink::on((int) $c->ra_shop_id) && $c->provider !== self::adsClient()->name()) continue;
            try {
                foreach (self::adsClient()->daily($c, $from, $to) as $row) {
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $row['day'])) continue;
                    DB::table('ra_google_ads_daily')->updateOrInsert(['ra_shop_id' => $c->ra_shop_id, 'customer_id' => $c->account_id, 'day' => $row['day']],
                        ['impressions' => $row['impressions'], 'clicks' => $row['clicks'], 'cost_micros' => $row['cost_micros'], 'conversions' => $row['conversions'],
                            'currency' => mb_substr($row['currency'], 0, 3), 'created_at' => now(), 'updated_at' => now()]);
                }
                DB::table('ra_marketing_connections')->where('id', $c->id)->where('account_id', $c->account_id)->where('status', 'active')->update(['last_error' => null, 'updated_at' => now()]);
                \App\Services\Marketing\Screens\ChannelData::keepCalls($c);
                $ok++;
            } catch (Throwable $e) {
                DB::table('ra_marketing_connections')->where('id', $c->id)->where('account_id', $c->account_id)->where('status', 'active')->update(['last_error' => mb_substr($e->getMessage(), 0, 250), 'updated_at' => now()]);
                $bad++;
            }
        }
        return [$ok, $bad];
    }

    /** Live campaign list for the connected account, kept for 15 minutes. Returns [campaigns, problem or null]. */
    public static function adsCampaigns(int $shop, int $days): array
    {
        $c = self::adsOn() ? DB::table('ra_marketing_connections')->where('ra_shop_id', $shop)->where('platform', 'google_ads')->where('status', 'active')->first() : null;
        if (!$c || $c->last_error || $c->provider !== self::adsClient()->name()) return [[], null];
        $to = now('Europe/London')->subDay()->toDateString();
        $from = now('Europe/London')->subDays($days)->toDateString();
        try {
            return [\Illuminate\Support\Facades\Cache::remember("ra-ads-campaigns:$shop:{$c->id}:{$c->account_id}:$from:$to", now()->addMinutes(15), fn () => self::adsClient()->campaigns($c, $from, $to)), null];
        } catch (\Throwable $e) {
            if (get_class($e) !== \RuntimeException::class) report($e);
            return [[], get_class($e) === \RuntimeException::class ? $e->getMessage() : 'Google Ads could not be reached. Try again shortly.'];
        }
    }

    public static function adsSummary(int $shop, int $days = 7): array
    {
        $c = DB::table('ra_marketing_connections')->where('ra_shop_id', $shop)->where('platform', 'google_ads')->where('status', 'active')->first();
        if (!$c) return ['connected' => false];
        $end = now('Europe/London')->toImmutable()->subDay()->startOfDay();
        $q = fn ($from, $to) => DB::table('ra_google_ads_daily')->where('ra_shop_id', $shop)->where('customer_id', $c->account_id)
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()]);
        $sum = function ($rows) {
            $t = ['impressions' => (int) $rows->sum('impressions'), 'clicks' => (int) $rows->sum('clicks'), 'cost_pence' => (int) round($rows->sum('cost_micros') / 10000),
                'conversions' => round((float) $rows->sum('conversions'), 1)];
            $t['ctr'] = $t['impressions'] ? round($t['clicks'] / $t['impressions'] * 100, 1) : 0;
            $t['cpc_pence'] = $t['clicks'] ? (int) round($t['cost_pence'] / $t['clicks']) : 0;
            $t['cost_per_conversion_pence'] = $t['conversions'] > 0 ? (int) round($t['cost_pence'] / $t['conversions']) : null;
            return $t;
        };
        $now = $q($end->subDays($days - 1), $end)->orderByDesc('day')->get();
        $before = $q($end->subDays(2 * $days - 1), $end->subDays($days))->get();
        return ['connected' => true, 'account' => $c->account_name, 'last_error' => $c->last_error, 'days' => $days,
            'totals' => $sum($now), 'previous' => $sum($before), 'rows' => $now, 'synced_at' => $now->max('updated_at')];
    }

    /* ---------- marketing balance ---------- */

    public static function balance(int $shop): int
    {
        return (int) (DB::table('ra_marketing_wallet')->where('ra_shop_id', $shop)->orderByDesc('id')->value('balance_after_pence') ?? 0);
    }

    /** Must run inside a transaction. */
    public static function adjust(int $shop, int $change, string $reason, array $extra = []): int
    {
        DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
        if ($change < 0 && RaKeepFree::on()) {
            // Keep it free: the item is made but the marketing balance is not charged.
            RaKeepFree::audit($shop, null, 'marketing.free_while_testing', ['would_charge_pence' => -$change, 'reason' => $reason]);
            $change = 0;
            $reason .= ' (free while testing)';
        }
        $balance = self::balance($shop) + $change;
        abort_if($balance < 0, 409, 'Not enough marketing balance. Ask Repair Access to top it up.');
        DB::table('ra_marketing_wallet')->insert($extra + ['ra_shop_id' => $shop, 'change_pence' => $change, 'balance_after_pence' => $balance,
            'reason' => $reason, 'created_at' => now(), 'updated_at' => now()]);
        return $balance;
    }

    /* ---------- AI designs ---------- */

    public static function saveProduct(array $d, int $actor): void
    {
        $values = ['name' => $d['name'], 'kind' => $d['kind'], 'provider' => $d['provider'], 'size' => $d['size'],
            'cost_pence' => (int) round($d['cost'] * 100), 'price_pence' => (int) round($d['price'] * 100), 'active' => (bool) ($d['active'] ?? false),
            'updated_by' => $actor, 'updated_at' => now()];
        if ($values['active'] && $values['price_pence'] < $values['cost_pence']) throw ValidationException::withMessages(['price' => 'The shop price is below what Repair Access pays. Raise it or leave the design off.']);
        if ($values['kind'] === 'video' && !in_array($values['provider'], ['fake', 'higgsfield'], true)) throw ValidationException::withMessages(['provider' => 'Only Higgsfield makes videos.']);
        if ($values['kind'] === 'banner' && $values['provider'] === 'higgsfield') throw ValidationException::withMessages(['provider' => 'Higgsfield is set up for videos only.']);
        DB::table('ra_design_products')->updateOrInsert(['key' => $d['key']], $values + ['created_at' => now()]);
        self::audit(null, $actor, 'marketing.design_product_saved', ['key' => $d['key'], 'cost_pence' => $values['cost_pence'], 'price_pence' => $values['price_pence'], 'active' => $values['active']]);
    }

    public static function createDesign(int $shop, int $user, string $key, string $prompt, ?string $headline): int
    {
        $p = DB::table('ra_design_products')->where('key', $key)->where('active', true)->first();
        abort_unless($p, 422, 'That design is not available.');
        return DB::transaction(function () use ($shop, $user, $p, $prompt, $headline) {
            $id = DB::table('ra_design_jobs')->insertGetId(['ra_shop_id' => $shop, 'product_key' => $p->key, 'kind' => $p->kind, 'provider' => $p->provider,
                'prompt' => $prompt, 'headline' => $headline, 'size' => $p->size, 'cost_pence' => $p->cost_pence, 'price_pence' => $p->price_pence,
                'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
            if ($p->price_pence > 0) self::adjust($shop, -$p->price_pence, 'design', ['ra_design_job_id' => $id, 'actor_id' => $user]);
            self::audit($shop, $user, 'marketing.design_ordered', ['job' => $id, 'product' => $p->key, 'price_pence' => $p->price_pence]);
            return $id;
        });
    }

    /** Starts queued designs and checks running ones. Failed designs are refunded in full. */
    public static function runDesigns(int $limit = 20): array
    {
        $out = ['done' => 0, 'running' => 0, 'failed' => 0];
        if (!self::designOn()) return $out;
        foreach (DB::table('ra_design_jobs')->whereIn('status', ['queued', 'running'])->whereNotIn('ra_shop_id', RaPrivacyLock::lockedShops())->orderBy('id')->limit($limit)->get() as $job) {
            $claimed = DB::table('ra_design_jobs')->where('id', $job->id)->where('status', $job->status)->where('attempts', $job->attempts)
                ->update(['attempts' => $job->attempts + 1, 'updated_at' => now()]);
            if (!$claimed) continue;
            try {
                $provider = self::designProvider($job->provider);
                $r = $job->status === 'queued' ? $provider->start($job) : $provider->poll($job);
            } catch (Throwable $e) {
                $r = ['status' => 'failed', 'error' => 'The design service could not be reached.'];
            }
            if ($r['status'] === 'running' && $job->attempts + 1 >= self::MAX_POLLS) $r = ['status' => 'failed', 'error' => 'The design took too long.'];
            if ($r['status'] === 'done' && !empty($r['bytes'])) {
                $ext = ['image/png' => 'png', 'image/svg+xml' => 'svg', 'video/mp4' => 'mp4', 'image/jpeg' => 'jpg'][$r['mime']] ?? null;
                if (!$ext) { $r = ['status' => 'failed', 'error' => 'The design came back in a format we do not keep.']; }
                else {
                    $path = "marketing/{$job->ra_shop_id}/design-{$job->id}.{$ext}";
                    Storage::disk('local')->put($path, $r['bytes']);
                    DB::table('ra_design_jobs')->where('id', $job->id)->update(['status' => 'done', 'result_path' => $path, 'result_mime' => $r['mime'],
                        'provider_job_id' => $r['provider_job_id'] ?? $job->provider_job_id, 'error' => null, 'updated_at' => now()]);
                    $out['done']++;
                    continue;
                }
            }
            if ($r['status'] === 'running') {
                DB::table('ra_design_jobs')->where('id', $job->id)->update(['status' => 'running', 'provider_job_id' => $r['provider_job_id'] ?? $job->provider_job_id, 'updated_at' => now()]);
                $out['running']++;
                continue;
            }
            DB::transaction(function () use ($job, $r) {
                $changed = DB::table('ra_design_jobs')->where('id', $job->id)->whereIn('status', ['queued', 'running'])
                    ->update(['status' => 'failed', 'error' => mb_substr((string) ($r['error'] ?? 'Failed'), 0, 250), 'updated_at' => now()]);
                if ($changed && $job->price_pence > 0) self::adjust($job->ra_shop_id, (int) $job->price_pence, 'refund', ['ra_design_job_id' => $job->id, 'note' => 'Design failed']);
            });
            $out['failed']++;
        }
        return $out;
    }

    public static function mediaUrl(object $job): ?string
    {
        if ($job->status !== 'done' || !$job->result_path) return null;
        return URL::temporarySignedRoute('ra.public.marketing.media', now()->addDays(3), ['job' => $job->id]);
    }

    public static function mediaKind(?object $job): ?string
    {
        return !$job ? null : ($job->kind === 'video' ? 'video' : 'image');
    }

    /* ---------- posts ---------- */

    public static function createPost(object $user, int $shop, array $d): int
    {
        $targets = array_values(array_unique(array_intersect($d['targets'], array_keys(self::POST_TARGETS))));
        if (!$targets) throw ValidationException::withMessages(['targets' => 'Pick at least one place to post.']);
        $conns = self::connections($shop)->where('status', 'active');
        foreach ($targets as $t) {
            if ($t === 'gbp') {
                if (empty($d['branch_id'])) throw ValidationException::withMessages(['branch_id' => 'Pick the branch for Google Business Profile.']);
                continue;
            }
            if (!$conns->has($t)) throw ValidationException::withMessages(['targets' => self::POST_TARGETS[$t].' is not connected.']);
        }
        $job = null;
        if (!empty($d['design_id'])) {
            $job = DB::table('ra_design_jobs')->where('id', $d['design_id'])->where('ra_shop_id', $shop)->where('status', 'done')->first();
            if (!$job) throw ValidationException::withMessages(['design_id' => 'That design is not ready.']);
        }
        if (!$job && array_intersect($targets, ['instagram', 'tiktok'])) throw ValidationException::withMessages(['design_id' => 'Instagram and TikTok need a picture or video.']);
        if ($job && $job->kind === 'video' && in_array('gbp', $targets, true)) throw ValidationException::withMessages(['targets' => 'Google Business Profile posts here are text only. Untick it or post a banner.']);
        if (!empty($d['branch_id']) && !DB::table('ra_branches')->where('id', $d['branch_id'])->where('ra_shop_id', $shop)->exists()) abort(404);
        return DB::transaction(function () use ($user, $shop, $d, $targets, $job) {
            $id = DB::table('ra_social_posts')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $d['branch_id'] ?? null, 'ra_design_job_id' => $job?->id,
                'caption' => $d['caption'], 'targets' => json_encode($targets), 'status' => 'pending',
                'publish_after' => !empty($d['publish_after']) ? CarbonImmutable::parse($d['publish_after'], 'Europe/London')->utc() : null,
                'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($targets as $t) DB::table('ra_social_post_targets')->insert(['ra_social_post_id' => $id, 'platform' => $t, 'created_at' => now(), 'updated_at' => now()]);
            self::audit($shop, $user->id, 'marketing.post_created', ['post' => $id, 'targets' => $targets]);
            return $id;
        });
    }

    public static function decidePost(int $shop, int $id, object $owner, bool $approve, ?string $note): void
    {
        abort_unless($owner->ra_role === 'owner', 403);
        $changed = DB::table('ra_social_posts')->where('id', $id)->where('ra_shop_id', $shop)->where('status', 'pending')
            ->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $owner->id, 'decided_at' => now(), 'decision_note' => $note, 'updated_at' => now()]);
        abort_unless($changed, 409, 'This post was already decided.');
        self::audit($shop, $owner->id, $approve ? 'marketing.post_approved' : 'marketing.post_rejected', ['post' => $id]);
    }

    /** Publishes owner-approved posts whose time has come. Google Business Profile posts are handed to the existing GBP queue. */
    public static function publishDue(int $limit = 20): array
    {
        $out = ['published' => 0, 'failed' => 0, 'gbp' => 0];
        if (!self::socialOn()) return $out;
        RaPageHelp::sweep();
        $posts = DB::table('ra_social_posts')->where('status', 'approved')->whereNotIn('ra_shop_id', RaPrivacyLock::lockedShops())
            ->where(fn ($q) => $q->whereNull('publish_after')->orWhere('publish_after', '<=', now()))->orderBy('id')->limit($limit)->get();
        foreach ($posts as $post) {
            if (!DB::table('ra_social_posts')->where('id', $post->id)->where('status', 'approved')->update(['status' => 'publishing', 'updated_at' => now()])) continue;
            $job = $post->ra_design_job_id ? DB::table('ra_design_jobs')->find($post->ra_design_job_id) : null;
            $url = $job ? self::mediaUrl($job) : null;
            $conns = self::connections($post->ra_shop_id);
            foreach (DB::table('ra_social_post_targets')->where('ra_social_post_id', $post->id)->where('status', 'waiting')->get() as $t) {
                if ($t->platform === 'gbp') {
                    $gbp = DB::table('ra_gbp_posts')->insertGetId(['ra_shop_id' => $post->ra_shop_id, 'ra_branch_id' => $post->ra_branch_id, 'type' => 'update',
                        'body' => mb_substr($post->caption, 0, 1500), 'status' => 'approved', 'google_state' => 'queued', 'requested_by' => $post->created_by,
                        'decided_by' => $post->decided_by, 'decided_at' => $post->decided_at, 'created_at' => now(), 'updated_at' => now()]);
                    self::markTarget($t->id, 'handed_to_gbp', 'gbp-post-'.$gbp, null);
                    $out['gbp']++;
                    continue;
                }
                $c = $conns->get($t->platform);
                if (!$c || $c->status !== 'active') { self::markTarget($t->id, 'failed', null, 'Not connected any more.'); $out['failed']++; continue; }
                try {
                    $r = self::publisher(self::group($t->platform))->publish($t->platform, $c, $post->caption, $url, self::mediaKind($job));
                } catch (Throwable $e) {
                    $r = ['ok' => false, 'id' => null, 'error' => mb_substr($e->getMessage(), 0, 250)];
                }
                self::markTarget($t->id, $r['ok'] ? 'published' : 'failed', $r['id'] ?? null, $r['error'] ?? null);
                $out[$r['ok'] ? 'published' : 'failed']++;
            }
            $states = DB::table('ra_social_post_targets')->where('ra_social_post_id', $post->id)->pluck('status');
            $good = $states->filter(fn ($s) => in_array($s, ['published', 'handed_to_gbp'], true))->count();
            DB::table('ra_social_posts')->where('id', $post->id)->update(['status' => $good === $states->count() ? 'done' : ($good ? 'partly' : 'failed'), 'updated_at' => now()]);
            self::audit($post->ra_shop_id, null, 'marketing.post_published', ['post' => $post->id, 'states' => $states->all()]);
        }
        return $out;
    }

    private static function markTarget(int $id, string $status, ?string $external, ?string $error): void
    {
        DB::table('ra_social_post_targets')->where('id', $id)->update(['status' => $status, 'external_id' => $external, 'error' => $error,
            'published_at' => in_array($status, ['published', 'handed_to_gbp'], true) ? now() : null, 'updated_at' => now()]);
    }

    public static function audit(?int $shop, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => $action, 'details' => json_encode($details),
            'created_at' => now(), 'updated_at' => now()]);
    }
}
