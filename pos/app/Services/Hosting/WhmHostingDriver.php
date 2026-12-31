<?php

namespace App\Services\Hosting;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * WHM reseller API (API token auth). Works only inside cPanel accounts the reseller owns. Adds subdomains,
 * writes files into folders this application owns, and asks for certificates. Since 18 Dec 2026 it can also list
 * mailbox addresses and add a new mailbox (Business Email). It has no method that deletes an account, edits the main
 * domain's DNS zone, or changes, reads or deletes an existing mailbox or its mail.
 *
 * Settings come from the server .env only: RA_WHM_HOST, RA_WHM_USER, RA_WHM_TOKEN. Never in Git or Drive.
 */
final class WhmHostingDriver implements RaHostingDriver, RaCpanelProvisioner
{
    public function name(): string
    {
        return 'whm';
    }

    private function cfg(string $key): string
    {
        $v = (string) config('ra_hosting_setup.whm.'.$key, '');
        if ($v === '') throw new RuntimeException('WHM connection is not configured ('.$key.').');
        return $v;
    }

    private function base(): string
    {
        $host = $this->cfg('host');
        $port = (int) config('ra_hosting_setup.whm.port', 2087);
        return 'https://'.$host.':'.$port.'/json-api/';
    }

    private function http()
    {
        return Http::withHeaders(['Authorization' => 'whm '.$this->cfg('user').':'.$this->cfg('token')])
            ->acceptJson()->timeout((int) config('ra_hosting_setup.whm.timeout', 30))->withOptions(['verify' => true]);
    }

    /** Read-only connection check: the number of accounts this reseller can see. Creates nothing. */
    public function accountCount(): int
    {
        return count((array) ($this->whm('listaccts', ['want' => 'user'])['acct'] ?? []));
    }

    /** WHM API 1 call. */
    private function whm(string $fn, array $params = []): array
    {
        $r = $this->http()->get($this->base().$fn, ['api.version' => 1] + $params);
        if (!$r->successful()) throw new RuntimeException('WHM '.$fn.' answered HTTP '.$r->status().'.');
        $j = $r->json();
        if (!is_array($j) || (int) data_get($j, 'metadata.result', 0) !== 1) {
            throw new RuntimeException('WHM '.$fn.': '.mb_substr((string) data_get($j, 'metadata.reason', 'unexpected answer'), 0, 200));
        }
        return (array) ($j['data'] ?? []);
    }

    /** cPanel UAPI call through WHM, as the account's user. */
    private function uapi(string $user, string $module, string $fn, array $params = []): mixed
    {
        $r = $this->http()->asForm()->post($this->base().'cpanel', ['cpanel_jsonapi_user' => $user, 'cpanel_jsonapi_apiversion' => 3,
            'cpanel_jsonapi_module' => $module, 'cpanel_jsonapi_func' => $fn] + $params);
        if (!$r->successful()) throw new RuntimeException('cPanel '.$module.'::'.$fn.' answered HTTP '.$r->status().'.');
        $res = $r->json('result');
        if (!is_array($res) || (int) ($res['status'] ?? 0) !== 1) {
            $err = is_array($res['errors'] ?? null) ? implode(' ', $res['errors']) : 'unexpected answer';
            throw new RuntimeException('cPanel '.$module.'::'.$fn.': '.mb_substr($err, 0, 200));
        }
        return $res['data'] ?? null;
    }

    /** cPanel API 2 call through WHM (only for folder and copy operations UAPI does not offer). */
    private function api2(string $user, string $module, string $fn, array $params = []): array
    {
        $r = $this->http()->asForm()->post($this->base().'cpanel', ['cpanel_jsonapi_user' => $user, 'cpanel_jsonapi_apiversion' => 2,
            'cpanel_jsonapi_module' => $module, 'cpanel_jsonapi_func' => $fn] + $params);
        if (!$r->successful()) throw new RuntimeException('cPanel '.$module.'::'.$fn.' answered HTTP '.$r->status().'.');
        $res = $r->json('cpanelresult');
        if (!is_array($res) || (int) data_get($res, 'event.result', 0) !== 1 || !empty($res['error'])) {
            throw new RuntimeException('cPanel '.$module.'::'.$fn.': '.mb_substr((string) ($res['error'] ?? 'unexpected answer'), 0, 200));
        }
        return (array) ($res['data'] ?? []);
    }

    private function home(string $user): string
    {
        return rtrim((string) config('ra_hosting_setup.whm.home_base', '/home'), '/').'/'.$user;
    }

    private static function safeRelative(string $path): string
    {
        $path = trim($path, '/');
        if ($path === '' || str_contains($path, '..') || !preg_match('~^[A-Za-z0-9._/-]+$~', $path)) {
            throw new RuntimeException('Unsafe hosting path.');
        }
        return $path;
    }

    private static function safeUser(string $user): string
    {
        if (!preg_match('/^[a-z][a-z0-9]{0,31}$/', $user)) throw new RuntimeException('Unexpected cPanel user name.');
        return $user;
    }

    public function domains(): ?array
    {
        $out = [];
        try {
            foreach ((array) ($this->whm('get_domain_info')['domains'] ?? []) as $d) {
                if (in_array($d['domain_type'] ?? '', ['main', 'addon', 'parked'], true)) $out[] = strtolower((string) $d['domain']);
            }
        } catch (RuntimeException) {
            foreach ((array) ($this->whm('listaccts', ['want' => 'domain'])['acct'] ?? []) as $a) $out[] = strtolower((string) ($a['domain'] ?? ''));
        }
        return array_values(array_unique(array_filter($out)));
    }

    public function findDomain(string $domain): array
    {
        $domain = strtolower($domain);
        $rows = [];
        try {
            foreach ((array) ($this->whm('get_domain_info')['domains'] ?? []) as $d) {
                if (strtolower((string) ($d['domain'] ?? '')) !== $domain) continue;
                $rows[] = ['user' => (string) $d['user'], 'type' => (string) ($d['domain_type'] ?? 'main'), 'docroot' => (string) ($d['docroot'] ?? ''),
                    'main_domain' => strtolower((string) ($d['parent_domain'] ?? $domain)), 'ip' => $d['ipv4'] ?? null];
            }
        } catch (RuntimeException) {
            foreach ((array) ($this->whm('listaccts', ['search' => '^'.preg_quote($domain).'$', 'searchtype' => 'domain'])['acct'] ?? []) as $a) {
                $rows[] = ['user' => (string) $a['user'], 'type' => 'main', 'docroot' => $this->home((string) $a['user']).'/public_html',
                    'main_domain' => strtolower((string) $a['domain']), 'ip' => $a['ip'] ?? null];
            }
        }
        $reseller = strtolower($this->cfg('user'));
        $kept = [];
        foreach ($rows as $row) {
            $acct = (array) (($this->whm('accountsummary', ['user' => $row['user']])['acct'] ?? [])[0] ?? []);
            // 17 Dec release review: only accounts this reseller owns (or the reseller's own account) are ever used.
            $owner = strtolower(trim((string) ($acct['owner'] ?? '')));
            if ($owner === '' || ($owner !== $reseller && strtolower($row['user']) !== $reseller)) continue;
            $row['contact_email'] = isset($acct['email']) && str_contains((string) $acct['email'], '@') ? strtolower(trim((string) $acct['email'])) : null;
            $row['suspended'] = (int) ($acct['suspended'] ?? 0) === 1;
            $row['ip'] = $row['ip'] ?? ($acct['ip'] ?? null);
            $kept[] = $row;
        }
        return $kept;
    }

    /** Lower-case addresses of the account's mailboxes on $domain (names only; no mail is read). */
    public function mailboxes(string $user, string $domain): array
    {
        $out = [];
        foreach ((array) $this->uapi(self::safeUser($user), 'Email', 'list_pops', ['regex' => '@'.preg_quote(strtolower($domain), '/').'$']) as $row) {
            $email = strtolower((string) (is_array($row) ? ($row['email'] ?? '') : ''));
            if (str_ends_with($email, '@'.strtolower($domain))) $out[] = $email;
        }
        return $out;
    }

    /** Adds one new mailbox. Never called for an address that already exists (the caller checks mailboxes() first). */
    public function addMailbox(string $user, string $local, string $domain, string $password, int $quotaMb): void
    {
        if (!preg_match('/^[a-z0-9]([a-z0-9._-]{0,62}[a-z0-9])?$/', $local) || str_contains($local, '..')) throw new RuntimeException('Unexpected mailbox name.');
        if (!preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) throw new RuntimeException('Unexpected mail domain.');
        $this->uapi(self::safeUser($user), 'Email', 'add_pop', ['email' => $local, 'domain' => $domain, 'password' => $password,
            'quota' => max(50, min(10240, $quotaMb)), 'send_welcome_email' => 0]);
    }

    /** New password for an existing mailbox (cPanel Email::passwd_pop). */
    public function setMailboxPassword(string $user, string $local, string $domain, string $password): void
    {
        if (!preg_match('/^[a-z0-9]([a-z0-9._-]{0,62}[a-z0-9])?$/', $local) || str_contains($local, '..')) throw new RuntimeException('Unexpected mailbox name.');
        if (!preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) throw new RuntimeException('Unexpected mail domain.');
        $this->uapi(self::safeUser($user), 'Email', 'passwd_pop', ['email' => $local, 'domain' => $domain, 'password' => $password]);
    }

    /** Read-only: the incoming/outgoing server settings cPanel gives mail apps for one address (no password). */
    /** Read-only (21 Dec): forwarders on $domain as [from => to] and the domain's default (catch-all) address. */
    public function forwarders(string $user, string $domain): array
    {
        $out = [];
        foreach ((array) $this->uapi(self::safeUser($user), 'Email', 'list_forwarders', ['domain' => strtolower($domain)]) as $row) {
            if (is_array($row) && isset($row['dest'], $row['forward'])) $out[strtolower((string) $row['dest'])] = strtolower((string) $row['forward']);
        }
        $default = null;
        try {
            foreach ((array) $this->uapi(self::safeUser($user), 'Email', 'list_default_address', ['domain' => strtolower($domain)]) as $row) {
                if (is_array($row) && strtolower((string) ($row['domain'] ?? '')) === strtolower($domain)) $default = (string) ($row['defaultaddress'] ?? '');
            }
        } catch (RuntimeException) {
        }
        return ['forwarders' => $out, 'default' => $default];
    }

    public function mailClientSettings(string $user, string $address): array
    {
        $d = (array) $this->uapi(self::safeUser($user), 'Email', 'get_client_settings', ['account' => strtolower($address)]);
        return array_intersect_key($d, array_flip(['inbox_host', 'inbox_port', 'inbox_service', 'inbox_insecure_port', 'mail_domain',
            'smtp_host', 'smtp_port', 'smtp_insecure_port', 'has_plaintext_authentication']));
    }

    public function subdomains(string $user): array
    {
        $data = (array) $this->uapi(self::safeUser($user), 'DomainInfo', 'domains_data', ['format' => 'hash']);
        $out = [];
        foreach ((array) ($data['sub_domains'] ?? []) as $s) {
            $out[strtolower((string) $s['domain'])] = (string) ($s['documentroot'] ?? '');
        }
        return $out;
    }

    public function addSubdomain(string $user, string $label, string $rootDomain, string $dir): void
    {
        $this->uapi(self::safeUser($user), 'SubDomain', 'addsubdomain', ['domain' => $label, 'rootdomain' => $rootDomain, 'dir' => self::safeRelative($dir)]);
    }

    public function ensureDir(string $user, string $dir): void
    {
        $user = self::safeUser($user);
        $path = $this->home($user);
        foreach (explode('/', self::safeRelative($dir)) as $part) {
            try {
                $this->api2($user, 'Fileman', 'mkdir', ['path' => $path, 'name' => $part]);
            } catch (RuntimeException $e) {
                if (!preg_match('/exist/i', $e->getMessage())) throw $e;
            }
            $path .= '/'.$part;
        }
    }

    public function privateDir(string $user, string $dir): void
    {
        $user = self::safeUser($user);
        $this->api2($user, 'Fileman', 'fileop', ['op' => 'chmod', 'metadata' => '0700', 'sourcefiles' => $this->home($user).'/'.self::safeRelative($dir), 'doubledecode' => 0]);
    }

    public function listFiles(string $user, string $dir): ?array
    {
        try {
            $data = $this->uapi(self::safeUser($user), 'Fileman', 'list_files', ['dir' => $this->home($user).'/'.self::safeRelative($dir), 'show_hidden' => 1]);
        } catch (RuntimeException $e) {
            if (preg_match('/(not exist|no such file|cannot find|not found|not a directory)/i', $e->getMessage())) return null;
            throw $e;
        }
        $names = array_map(fn ($f) => (string) ($f['file'] ?? ''), is_array($data) ? $data : []);
        $names = array_values(array_filter($names, fn ($n) => $n !== '' && $n !== '.' && $n !== '..'));
        sort($names);
        return $names;
    }

    /** The file exactly as it is: without update_html_document_encoding=0 cPanel leaves the charset line out of a web page. */
    public function readFile(string $user, string $dir, string $file): ?string
    {
        try {
            $data = $this->uapi(self::safeUser($user), 'Fileman', 'get_file_content', ['dir' => $this->home($user).'/'.self::safeRelative($dir), 'file' => self::safeRelative($file),
                'update_html_document_encoding' => 0]);
        } catch (RuntimeException $e) {
            if (preg_match('/(not exist|no such file|cannot find|not found)/i', $e->getMessage())) return null;
            throw $e;
        }
        return is_array($data) ? (string) ($data['content'] ?? '') : null;
    }

    public function writeFile(string $user, string $dir, string $file, string $content): void
    {
        $this->uapi(self::safeUser($user), 'Fileman', 'save_file_content', ['dir' => $this->home($user).'/'.self::safeRelative($dir),
            'file' => self::safeRelative($file), 'content' => $content, 'from_charset' => 'UTF-8', 'to_charset' => 'UTF-8', 'fallback' => 1]);
    }

    public function copy(string $user, string $from, string $toDir): void
    {
        $user = self::safeUser($user);
        $this->api2($user, 'Fileman', 'fileop', ['op' => 'copy', 'sourcefiles' => $this->home($user).'/'.self::safeRelative($from),
            'destfiles' => $this->home($user).'/'.self::safeRelative($toDir), 'doubledecode' => 0]);
    }

    public function removeOwnFile(string $user, string $dir, string $file): void
    {
        $user = self::safeUser($user);
        $this->api2($user, 'Fileman', 'fileop', ['op' => 'unlink', 'sourcefiles' => $this->home($user).'/'.self::safeRelative($dir).'/'.self::safeRelative($file), 'doubledecode' => 0]);
    }

    public function requestCertificates(string $user): void
    {
        $this->uapi(self::safeUser($user), 'SSL', 'start_autossl_check'); // the account's own button: a reseller key may not use WHM's
    }

    /** Legacy single-step entry point: the step engine in RaExistingDomainSetup does the work for this driver. */
    public function setUpPos(object $setup, object $site): array
    {
        return ['done' => false, 'message' => 'Handled by the existing-domain setup steps.'];
    }
}
