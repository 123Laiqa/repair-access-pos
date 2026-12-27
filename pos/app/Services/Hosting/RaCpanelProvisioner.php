<?php

namespace App\Services\Hosting;

/**
 * A hosting connection that can work inside a shop's existing cPanel account (WHM reseller API).
 * Every method is read-only or adds something new; none deletes or edits the account's main site, DNS for the
 * main domain, or mail. Implementations throw on transport or API errors.
 */
interface RaCpanelProvisioner
{
    /**
     * Every cPanel account that holds $domain (as main, addon, parked or subdomain), each as
     * ['user' => string, 'type' => main|addon|parked|sub, 'docroot' => string, 'main_domain' => string,
     *  'contact_email' => ?string, 'ip' => ?string, 'suspended' => bool].
     */
    public function findDomain(string $domain): array;

    /** Subdomains of the account: [host => docroot]. */
    public function subdomains(string $user): array;

    /** Adds $label.$rootDomain with its own folder $dir (relative to the account's home). */
    public function addSubdomain(string $user, string $label, string $rootDomain, string $dir): void;

    /** Creates $dir (relative to home) and its parents when missing. */
    public function ensureDir(string $user, string $dir): void;

    /** Lets only the account itself open $dir (relative to home). For folders this application made. */
    public function privateDir(string $user, string $dir): void;

    /** Names in $dir (relative to home), or null when the folder does not exist. */
    public function listFiles(string $user, string $dir): ?array;

    public function readFile(string $user, string $dir, string $file): ?string;

    public function writeFile(string $user, string $dir, string $file, string $content): void;

    /** Copies a file or folder to $toDir (relative paths). Used for backups before a publish. */
    public function copy(string $user, string $from, string $toDir): void;

    /** Removes one file this application wrote. Never called on anything it did not write. */
    public function removeOwnFile(string $user, string $dir, string $file): void;

    /** Asks the server to issue certificates (AutoSSL) for the account. */
    public function requestCertificates(string $user): void;
}
