<?php

namespace App\Services\Hosting;

use Illuminate\Support\Facades\Http;
use Throwable;

final class PublicNetProbe implements RaNetProbe
{
    public function txt(string $name): array
    {
        $out = [];
        foreach ((@dns_get_record($name, DNS_TXT) ?: []) as $r) {
            $out[] = (string) ($r['txt'] ?? implode('', (array) ($r['entries'] ?? [])));
        }
        return $out;
    }

    public function a(string $name): array
    {
        $ips = array_map(fn ($r) => (string) ($r['ip'] ?? ''), @dns_get_record($name, DNS_A) ?: []);
        $ips = array_values(array_unique(array_filter($ips)));
        sort($ips);
        return $ips;
    }

    public function mx(string $name): array
    {
        $hosts = array_map(fn ($r) => strtolower(rtrim((string) ($r['target'] ?? ''), '.')), @dns_get_record($name, DNS_MX) ?: []);
        $hosts = array_values(array_unique(array_filter($hosts)));
        sort($hosts);
        return $hosts;
    }

    public function https(string $url): array
    {
        try {
            $r = Http::withOptions(['verify' => true, 'allow_redirects' => false])->timeout(15)
                ->withHeaders(['User-Agent' => 'RepairAccess-SetupCheck/1.0'])->get($url);
            return ['ok' => true, 'status' => $r->status(), 'error' => null, 'body' => substr($r->body(), 0, 200000)];
        } catch (Throwable $e) {
            return ['ok' => false, 'status' => 0, 'error' => mb_substr($e->getMessage(), 0, 200), 'body' => ''];
        }
    }
}
