<?php

namespace App\Services\Marketing;

/** Test double. Records posts in memory and never contacts Meta or TikTok. */
final class FakeSocialPublisher implements SocialPublisher
{
    public static array $published = [];
    public static ?string $fail = null;

    public function __construct(private array $platforms) {}

    public function name(): string { return 'fake'; }

    public function platforms(): array { return $this->platforms; }

    public function authUrl(string $state, string $redirect): string
    {
        return $redirect.'?'.http_build_query(['code' => 'fake-code', 'state' => $state]);
    }

    public function exchange(string $code, string $redirect): array
    {
        $out = [];
        foreach ($this->platforms as $p) $out[$p] = ['account_id' => 'test-'.$p, 'account_name' => 'Test '.ucfirst($p).' account', 'access' => 'fake', 'refresh' => null, 'expires_in' => null];
        return $out;
    }

    public function publish(string $platform, object $connection, string $caption, ?string $mediaUrl, ?string $mediaKind): array
    {
        if (self::$fail === $platform) return ['ok' => false, 'id' => null, 'error' => 'Simulated '.$platform.' failure'];
        self::$published[] = compact('platform', 'caption', 'mediaUrl', 'mediaKind');
        return ['ok' => true, 'id' => 'fake-'.$platform.'-'.count(self::$published), 'error' => null];
    }
}
