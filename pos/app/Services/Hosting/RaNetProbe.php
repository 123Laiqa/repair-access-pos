<?php

namespace App\Services\Hosting;

/** Public DNS and HTTPS checks used to verify a setup from the outside. Replaced by a fake in tests. */
interface RaNetProbe
{
    /** @return string[] TXT strings for $name */
    public function txt(string $name): array;

    /** @return string[] IPv4 addresses for $name */
    public function a(string $name): array;

    /** @return string[] mail hosts for $name, lower case, sorted */
    public function mx(string $name): array;

    /** GET over HTTPS with certificate checks. ['ok' => bool (connected with a valid certificate), 'status' => int, 'error' => ?string, 'body' => string] */
    public function https(string $url): array;
}
