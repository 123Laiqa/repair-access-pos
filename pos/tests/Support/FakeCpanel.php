<?php

namespace Tests\Support;

use App\Services\Hosting\RaCpanelProvisioner;
use App\Services\Hosting\RaHostingDriver;

/** In-memory WHM/cPanel for tests. Paths given to it are relative to /home/<user>, like the real driver. */
final class FakeCpanel implements RaHostingDriver, RaCpanelProvisioner
{
    /** user => [email, ip, suspended, domains => [domain => [type, docroot]]] */
    public array $accounts = [];
    /** user => [host => absolute docroot] */
    public array $subs = [];
    /** absolute dir => [name => content|null(dir)] */
    public array $files = [];
    public array $writes = [];
    public array $added = [];
    public int $certRequests = 0;

    public function name(): string { return 'whm'; }
    public function domains(): ?array
    {
        $out = [];
        foreach ($this->accounts as $a) foreach ($a['domains'] as $d => $_) $out[] = $d;
        return $out;
    }
    public function setUpPos(object $setup, object $site): array { return ['done' => false, 'message' => 'step engine']; }

    public function account(string $user, string $email, array $domains, bool $suspended = false): void
    {
        $this->accounts[$user] = ['email' => $email, 'ip' => '203.0.113.10', 'suspended' => $suspended, 'domains' => []];
        foreach ($domains as $domain => $type) {
            $root = $type === 'main' || $type === 'parked' ? "/home/$user/public_html" : "/home/$user/$domain";
            $this->accounts[$user]['domains'][$domain] = [$type, $root];
            $this->files[$root] ??= ['index.html' => '<h1>'.$domain.' original</h1>'];
        }
    }

    private function abs(string $user, string $dir): string { return rtrim("/home/$user/".trim($dir, '/'), '/'); }

    public function findDomain(string $domain): array
    {
        $rows = [];
        foreach ($this->accounts as $user => $a) {
            if (!isset($a['domains'][$domain])) continue;
            [$type, $root] = $a['domains'][$domain];
            $rows[] = ['user' => $user, 'type' => $type, 'docroot' => $root, 'main_domain' => $domain, 'contact_email' => $a['email'] ?: null,
                'ip' => $a['ip'], 'suspended' => $a['suspended']];
        }
        return $rows;
    }
    public function subdomains(string $user): array { return $this->subs[$user] ?? []; }
    public function addSubdomain(string $user, string $label, string $rootDomain, string $dir): void
    {
        $abs = $this->abs($user, $dir);
        $this->subs[$user][$label.'.'.$rootDomain] = $abs;
        $this->files[$abs] ??= ['.well-known' => null, 'cgi-bin' => null];
        $this->added[] = $label.'.'.$rootDomain;
    }
    public function ensureDir(string $user, string $dir): void { $this->files[$this->abs($user, $dir)] ??= []; }
    public array $private = [];
    public function privateDir(string $user, string $dir): void { $this->private[$this->abs($user, $dir)] = true; }
    public function listFiles(string $user, string $dir): ?array
    {
        $abs = $this->abs($user, $dir);
        return isset($this->files[$abs]) ? array_keys($this->files[$abs]) : null;
    }
    public function readFile(string $user, string $dir, string $file): ?string
    {
        $v = $this->files[$this->abs($user, $dir)][$file] ?? null;
        return is_string($v) ? $v : null;
    }
    public function writeFile(string $user, string $dir, string $file, string $content): void
    {
        $abs = $this->abs($user, $dir);
        $this->files[$abs][$file] = $content;
        $this->writes[] = $abs.'/'.$file;
        $parent = dirname($abs);
        if (isset($this->files[$parent]) && !array_key_exists(basename($abs), $this->files[$parent])) $this->files[$parent][basename($abs)] = null;
    }
    public function copy(string $user, string $from, string $toDir): void
    {
        $src = $this->abs($user, $from);
        $dst = $this->abs($user, $toDir);
        $parent = dirname($src);
        if (isset($this->files[$src])) {
            foreach ($this->files as $path => $entries) {
                if ($path === $src || str_starts_with($path, $src.'/')) $this->files[$dst.'/'.basename($src).substr($path, strlen($src))] = $entries;
            }
            $this->files[$dst][basename($src)] = null;
        } elseif (isset($this->files[$parent]) && array_key_exists(basename($src), $this->files[$parent])) {
            $this->files[$dst][basename($src)] = $this->files[$parent][basename($src)];
        }
    }
    public function removeOwnFile(string $user, string $dir, string $file): void { unset($this->files[$this->abs($user, $dir)][$file]); }
    public function requestCertificates(string $user): void { $this->certRequests++; }
}
