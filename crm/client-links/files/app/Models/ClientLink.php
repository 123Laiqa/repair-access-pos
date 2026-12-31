<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One public page of a customer. */
class ClientLink extends Model
{
    protected $fillable = ['client_id', 'kind', 'url'];

    public const KINDS = ['google' => 'Google profile', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'twitter' => 'X', 'pinterest' => 'Pinterest'];

    private const HOSTS = ['google' => ['google.com', 'google.co.uk', 'g.co', 'goo.gl', 'g.page'], 'facebook' => ['facebook.com', 'fb.com'], 'instagram' => ['instagram.com'], 'tiktok' => ['tiktok.com'],
        'youtube' => ['youtube.com', 'youtu.be'], 'twitter' => ['x.com', 'twitter.com'], 'pinterest' => ['pinterest.com', 'pinterest.co.uk', 'pin.it']];

    /** An https address on the right website, and nothing hidden in it. */
    public static function fits(string $kind, string $url): bool
    {
        $p = parse_url($url); $host = strtolower($p['host'] ?? '');
        if (!isset(self::HOSTS[$kind]) || strlen($url) > 255 || ($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['pass']) || isset($p['port']) || preg_match('/[\s<>"\']/', $url)) return false;
        foreach (self::HOSTS[$kind] as $h) if ($host === $h || str_ends_with($host, '.'.$h) || ($kind === 'google' && $host === 'share.google')) return true;
        return false;
    }

    /** @return array<string,string> kind => address */
    public static function of(int $client): array
    {
        $saved = static::where('client_id', $client)->pluck('url', 'kind')->all();
        return array_filter(array_replace(array_fill_keys(array_keys(self::KINDS), null), array_intersect_key($saved, self::KINDS)));
    }
}
