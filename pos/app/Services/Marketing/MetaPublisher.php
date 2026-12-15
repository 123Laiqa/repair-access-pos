<?php

namespace App\Services\Marketing;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Facebook Page and Instagram professional account posting through Meta's Graph API. Needs a Meta app that has passed review. */
final class MetaPublisher implements SocialPublisher
{
    public const SCOPES = 'pages_show_list,pages_read_engagement,pages_manage_posts,instagram_basic,instagram_content_publish,business_management';

    public function __construct(private array $config) {}

    public function name(): string { return 'meta'; }

    public function platforms(): array { return ['facebook', 'instagram']; }

    private function graph(): string { return 'https://graph.facebook.com/'.$this->config['meta_graph_version'].'/'; }

    public function authUrl(string $state, string $redirect): string
    {
        return 'https://www.facebook.com/'.$this->config['meta_graph_version'].'/dialog/oauth?'.http_build_query([
            'client_id' => $this->config['meta_app_id'], 'redirect_uri' => $redirect, 'state' => $state, 'scope' => self::SCOPES, 'response_type' => 'code']);
    }

    public function exchange(string $code, string $redirect): array
    {
        $t = Http::timeout(20)->get($this->graph().'oauth/access_token', ['client_id' => $this->config['meta_app_id'],
            'client_secret' => $this->config['meta_app_secret'], 'redirect_uri' => $redirect, 'code' => $code]);
        $user = (string) $t->json('access_token');
        if (!$t->successful() || $user === '') throw new RuntimeException('Meta did not accept the sign-in.');
        $pages = Http::timeout(20)->get($this->graph().'me/accounts', ['access_token' => $user, 'fields' => 'id,name,access_token,instagram_business_account{id,username}']);
        $page = ($pages->json('data') ?? [])[0] ?? null;
        if (!$page || empty($page['access_token'])) throw new RuntimeException('No Facebook Page was shared during sign-in.');
        $out = ['facebook' => ['account_id' => (string) $page['id'], 'account_name' => (string) $page['name'], 'access' => (string) $page['access_token'], 'refresh' => null, 'expires_in' => null]];
        if (!empty($page['instagram_business_account']['id'])) {
            $ig = $page['instagram_business_account'];
            $out['instagram'] = ['account_id' => (string) $ig['id'], 'account_name' => '@'.($ig['username'] ?? $ig['id']), 'access' => (string) $page['access_token'], 'refresh' => null, 'expires_in' => null];
        }
        return $out;
    }

    public function publish(string $platform, object $connection, string $caption, ?string $mediaUrl, ?string $mediaKind): array
    {
        $token = Crypt::decryptString($connection->token_encrypted);
        $id = (string) $connection->account_id;
        if (!preg_match('/^\d{1,30}$/', $id)) return ['ok' => false, 'id' => null, 'error' => 'Connect the account again.'];
        if ($platform === 'facebook') {
            $r = match (true) {
                $mediaKind === 'video' => Http::asForm()->timeout(60)->post($this->graph().$id.'/videos', ['file_url' => $mediaUrl, 'description' => $caption, 'access_token' => $token]),
                $mediaKind === 'image' => Http::asForm()->timeout(60)->post($this->graph().$id.'/photos', ['url' => $mediaUrl, 'caption' => $caption, 'access_token' => $token]),
                default => Http::asForm()->timeout(30)->post($this->graph().$id.'/feed', ['message' => $caption, 'access_token' => $token]),
            };
            return $r->successful() ? ['ok' => true, 'id' => (string) ($r->json('post_id') ?? $r->json('id')), 'error' => null] : self::error($r);
        }
        if (!$mediaUrl) return ['ok' => false, 'id' => null, 'error' => 'Instagram needs a picture or video.'];
        $create = Http::asForm()->timeout(60)->post($this->graph().$id.'/media', array_filter([
            'caption' => $caption, 'access_token' => $token,
            'image_url' => $mediaKind === 'image' ? $mediaUrl : null,
            'video_url' => $mediaKind === 'video' ? $mediaUrl : null, 'media_type' => $mediaKind === 'video' ? 'REELS' : null]));
        if (!$create->successful() || !$create->json('id')) return self::error($create);
        $pub = Http::asForm()->timeout(60)->post($this->graph().$id.'/media_publish', ['creation_id' => $create->json('id'), 'access_token' => $token]);
        return $pub->successful() ? ['ok' => true, 'id' => (string) $pub->json('id'), 'error' => null] : self::error($pub);
    }

    private static function error($r): array
    {
        return ['ok' => false, 'id' => null, 'error' => mb_substr('Meta said '.$r->status().': '.($r->json('error.message') ?? ''), 0, 250)];
    }
}
