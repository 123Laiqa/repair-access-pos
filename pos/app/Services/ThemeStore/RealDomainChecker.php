<?php

namespace App\Services\ThemeStore;

final class RealDomainChecker implements DomainChecker
{
    public function txt(string $host): array
    {
        $r = @dns_get_record($host, DNS_TXT) ?: [];
        return array_values(array_map(fn ($x) => (string) ($x['txt'] ?? implode('', $x['entries'] ?? [])), $r));
    }

    public function a(string $host): array
    {
        return array_values(array_map(fn ($x) => (string) $x['ip'], @dns_get_record($host, DNS_A) ?: []));
    }

    public function cname(string $host): ?string
    {
        $r = @dns_get_record($host, DNS_CNAME) ?: [];
        return isset($r[0]['target']) ? strtolower(rtrim((string) $r[0]['target'], '.')) : null;
    }

    public function ssl(string $host): array
    {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'capture_peer_cert' => true, 'SNI_enabled' => true]]);
        $c = @stream_socket_client('ssl://'.$host.':443', $no, $err, 8, STREAM_CLIENT_CONNECT, $ctx);
        if (!$c) return ['ok' => false, 'detail' => 'No valid certificate for '.$host.($err ? ' ('.$err.')' : '').'.'];
        $cert = openssl_x509_parse(stream_context_get_params($c)['options']['ssl']['peer_certificate'] ?? null) ?: [];
        fclose($c);
        $until = isset($cert['validTo_time_t']) ? (int) $cert['validTo_time_t'] : 0;
        if ($until < time() + 7 * 86400) return ['ok' => false, 'detail' => 'The certificate for '.$host.' expires within 7 days.'];
        return ['ok' => true, 'detail' => 'Valid until '.date('j M Y', $until).'.'];
    }
}
