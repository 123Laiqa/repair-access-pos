<?php

namespace App\Services\Marketing;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * TikTok Content Posting API (direct post, media pulled from a URL on a domain verified with TikTok).
 * Until TikTok audits the app, posts can only be private ("SELF_ONLY"), so that is what this sends.
 */
final class TikTokPublisher implements SocialPublisher
{
    public const API = 'https://open.tiktokapis.com/v2/';

    public function __construct(private array $config) {}

    public function name(): string { return 'tiktok'; }

    public function platforms(): array { return ['tiktok']; }

    public function authUrl(string $state, string $redirect): string
    {
        return 'https://www.tiktok.com/v2/auth/authorize/?'.http_build_query(['client_key' => $this->config['tiktok_client_key'],
            'scope' => 'user.info.basic,video.publish', 'response_type' => 'code', 'redirect_uri' => $redirect, 'state' => $state]);
    }

    public function exchange(string $code, string $redirect): array
    {
        $t = Http::asForm()->timeout(20)->post(self::API.'oauth/token/', ['client_key' => $this->config['tiktok_client_key'],
            'client_secret' => $this->config['tiktok_client_secret'], 'code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => $redirect]);
        if (!$t->successful() || !$t->json('access_token')) throw new RuntimeException('TikTok did not accept the sign-in.');
        $me = Http::withToken((string) $t->json('access_token'))->timeout(20)->get(self::API.'user/info/', ['fields' => 'open_id,display_name']);
        return ['tiktok' => ['account_id' => (string) $t->json('open_id'), 'account_name' => (string) ($me->json('data.user.display_name') ?? 'TikTok account'),
            'access' => (string) $t->json('access_token'), 'refresh' => $t->json('refresh_token'), 'expires_in' => (int) $t->json('expires_in', 86400)]];
    }

    public function publish(string $platform, object $connection, string $caption, ?string $mediaUrl, ?string $mediaKind): array
    {
        if (!$mediaUrl) return ['ok' => false, 'id' => null, 'error' => 'TikTok needs a picture or video.'];
        $http = Http::withToken($this->token($connection))->acceptJson()->timeout(60);
        $r = $mediaKind === 'video'
            ? $http->post(self::API.'post/publish/video/init/', ['post_info' => ['title' => mb_substr($caption, 0, 2200), 'privacy_level' => 'SELF_ONLY'],
                'source_info' => ['source' => 'PULL_FROM_URL', 'video_url' => $mediaUrl]])
            : $http->post(self::API.'post/publish/content/init/', ['media_type' => 'PHOTO', 'post_mode' => 'DIRECT_POST',
                'post_info' => ['title' => mb_substr($caption, 0, 90), 'description' => mb_substr($caption, 0, 4000), 'privacy_level' => 'SELF_ONLY'],
                'source_info' => ['source' => 'PULL_FROM_URL', 'photo_images' => [$mediaUrl], 'photo_cover_index' => 0]]);
        $id = $r->json('data.publish_id');
        return $r->successful() && $id ? ['ok' => true, 'id' => (string) $id, 'error' => null]
            : ['ok' => false, 'id' => null, 'error' => mb_substr('TikTok said '.$r->status().': '.($r->json('error.message') ?? ''), 0, 250)];
    }

    private function token(object $c): string
    {
        if (!$c->token_expires_at || now()->addMinute()->lt($c->token_expires_at)) return Crypt::decryptString($c->token_encrypted);
        $t = Http::asForm()->timeout(20)->post(self::API.'oauth/token/', ['client_key' => $this->config['tiktok_client_key'],
            'client_secret' => $this->config['tiktok_client_secret'], 'grant_type' => 'refresh_token', 'refresh_token' => Crypt::decryptString((string) $c->refresh_encrypted)]);
        if (!$t->successful() || !$t->json('access_token')) throw new RuntimeException('TikTok sign-in has expired. Connect it again.');
        DB::table('ra_marketing_connections')->where('id', $c->id)->update(['token_encrypted' => Crypt::encryptString((string) $t->json('access_token')),
            'refresh_encrypted' => $t->json('refresh_token') ? Crypt::encryptString((string) $t->json('refresh_token')) : $c->refresh_encrypted,
            'token_expires_at' => now()->addSeconds((int) $t->json('expires_in', 86400)), 'updated_at' => now()]);
        return (string) $t->json('access_token');
    }
}
