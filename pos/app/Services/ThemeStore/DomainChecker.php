<?php

namespace App\Services\ThemeStore;

/** Looks up a domain before go-live. The real one asks DNS and opens a TLS connection; tests use a fake. */
interface DomainChecker
{
    /** @return string[] TXT values */
    public function txt(string $host): array;

    /** @return string[] IPv4 addresses */
    public function a(string $host): array;

    public function cname(string $host): ?string;

    /** @return array{ok:bool,detail:string} */
    public function ssl(string $host): array;
}
