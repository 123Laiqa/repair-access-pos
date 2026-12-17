<?php

namespace Tests\Support;

use App\Services\Hosting\RaNetProbe;

/** DNS and HTTPS answers for tests. Anything not set: A points at the fake server, HTTPS answers 200. */
final class FakeNetProbe implements RaNetProbe
{
    public array $txt = [];
    public array $a = [];
    public array $mx = [];
    public array $https = [];
    public string $ip = '203.0.113.10';

    public function txt(string $name): array { return $this->txt[$name] ?? []; }
    public function a(string $name): array { return $this->a[$name] ?? [$this->ip]; }
    public function mx(string $name): array { return $this->mx[$name] ?? ['10 mail.'.$name]; }
    public function https(string $url): array
    {
        return $this->https[$url] ?? ['ok' => true, 'status' => 200, 'error' => null, 'body' => '<html>ok</html>'];
    }
}
