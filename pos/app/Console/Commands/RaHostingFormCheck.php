<?php

namespace App\Console\Commands;

use App\Services\Hosting\WhmHostingDriver;
use Illuminate\Console\Command;

/**
 * Read-only (owner, 21 Dec call): for one website on our WHM, say which cPanel account holds it and where its contact
 * forms send to. It lists the site's files and reads only page and script files (never wp-config.php, .env or other
 * settings files), printing file names, form targets and the email addresses found next to mail-sending code. For a
 * WordPress site it names the form plugins, whose recipient is kept in the database. Mail forwarders and the default
 * address for the domain are listed too. It creates, changes and deletes nothing, and prints no passwords.
 */
class RaHostingFormCheck extends Command
{
    protected $signature = 'ra:hosting-form-check {domain}';
    protected $description = 'Read-only: which account holds a website and where its forms send email';

    private const SKIP = '/^(wp-config\.php|\.env.*|config\.php|configuration\.php|settings\.php|.*\.bak|.*secret.*|.*password.*)$/i';
    private const FORM_PLUGINS = ['contact-form-7', 'wpforms', 'wpforms-lite', 'gravityforms', 'ninja-forms', 'formidable',
        'elementor-pro', 'fluentform', 'forminator', 'everest-forms', 'caldera-forms', 'happyforms', 'jetpack', 'wp-mail-smtp',
        'post-smtp', 'easy-wp-smtp', 'flamingo'];

    public function handle(WhmHostingDriver $whm): int
    {
        $domain = strtolower(trim((string) $this->argument('domain')));
        if (!preg_match('/^(?!-)[a-z0-9-]{1,63}(\.[a-z0-9-]{1,63})+$/', $domain)) {
            $this->line('FAIL: not a domain name; nothing checked');
            return self::FAILURE;
        }
        try {
            $rows = $whm->findDomain($domain);
        } catch (\Throwable $e) {
            $this->line('WHM=failed ('.mb_substr(str_replace((string) config('ra_hosting_setup.whm.token', ''), '***', $e->getMessage()), 0, 200).')');
            return self::FAILURE;
        }
        if ($rows === []) {
            $this->line($domain.': not on any cPanel account this WHM login owns. Nothing else checked.');
            return self::SUCCESS;
        }
        foreach ($rows as $row) {
            $user = $row['user'];
            $home = rtrim((string) config('ra_hosting_setup.whm.home_base', '/home'), '/').'/'.$user.'/';
            $rel = str_starts_with($row['docroot'], $home) ? substr($row['docroot'], strlen($home)) : 'public_html';
            $this->line($domain.': cPanel account='.$user.' type='.$row['type'].' folder='.$rel.($row['suspended'] ? ' SUSPENDED' : ''));
            $this->line('account contact email: '.($row['contact_email'] ?? 'none'));
            $this->site($whm, $user, $rel);
            try {
                $f = $whm->forwarders($user, $domain);
                $this->line('default (catch-all) address: '.(($f['default'] ?? '') !== '' ? $f['default'] : 'not set'));
                foreach ($f['forwarders'] as $from => $to) $this->line('forwarder: '.$from.' -> '.$to);
                if ($f['forwarders'] === []) $this->line('forwarders: none');
            } catch (\Throwable $e) {
                $this->line('forwarders: could not read ('.mb_substr($e->getMessage(), 0, 120).')');
            }
        }
        $this->line('Nothing was changed.');
        return self::SUCCESS;
    }

    private function site(WhmHostingDriver $whm, string $user, string $rel): void
    {
        $top = $whm->listFiles($user, $rel) ?? [];
        if (in_array('wp-config.php', $top, true) || in_array('wp-content', $top, true)) {
            $plugins = $whm->listFiles($user, $rel.'/wp-content/plugins') ?? [];
            $forms = array_values(array_intersect($plugins, self::FORM_PLUGINS));
            $this->line('site type: WordPress; form/mail plugins: '.($forms === [] ? 'none of the usual ones' : implode(', ', $forms)));
            $this->line('WordPress form recipients are kept in the database (form settings, or the site admin email by default).');
            $this->scan($whm, $user, $rel, array_values(array_filter($top, fn ($n) => preg_match('/\.(php|html?)$/i', $n) && !str_starts_with($n, 'wp-'))), 20);
            return;
        }
        $this->line('site type: '.(in_array('artisan', $top, true) ? 'Laravel' : 'files (PHP/HTML)'));
        $files = array_values(array_filter($top, fn ($n) => preg_match('/\.(php|html?|js)$/i', $n)));
        foreach (['includes', 'inc', 'php', 'mail', 'forms', 'contact', 'api', 'js', 'assets/js'] as $sub) {
            if (!in_array(explode('/', $sub)[0], $top, true)) continue;
            foreach ($whm->listFiles($user, $rel.'/'.$sub) ?? [] as $n) {
                if (preg_match('/\.(php|html?|js)$/i', $n)) $files[] = $sub.'/'.$n;
            }
        }
        $this->scan($whm, $user, $rel, $files, 80);
    }

    private function scan(WhmHostingDriver $whm, string $user, string $rel, array $files, int $max): void
    {
        $found = 0;
        foreach (array_slice($files, 0, $max) as $path) {
            $name = basename($path);
            if (preg_match(self::SKIP, $name)) continue;
            $dir = trim($rel.'/'.dirname($path), '/.');
            try {
                $c = $whm->readFile($user, $dir === '' ? $rel : $dir, $name);
            } catch (\Throwable) {
                continue;
            }
            if ($c === null || $c === '' || strlen($c) > 600000) continue;
            $actions = [];
            if (preg_match_all('/<form\b[^>]*\baction\s*=\s*["\']([^"\']*)["\']/i', $c, $m)) $actions = array_unique($m[1]);
            $sends = preg_match('/\b(mail|wp_mail)\s*\(|PHPMailer|addAddress\s*\(|Mail::to|mailto:|formspree|formsubmit\.co|emailjs|getform\.io|web3forms|sendgrid|smtp/i', $c) === 1;
            if (!$sends && $actions === []) continue;
            preg_match_all('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', $c, $e);
            $emails = array_values(array_unique(array_map('strtolower', array_filter($e[0], fn ($x) => !preg_match('/\.(png|jpe?g|gif|svg|webp|css|js)$/i', $x) && !str_contains($x, 'example.')))));
            $services = [];
            if (preg_match_all('/(formspree\.io\/[A-Za-z0-9\/]+|formsubmit\.co\/[^\s"\'<>]+|getform\.io\/[^\s"\'<>]+|web3forms|emailjs)/i', $c, $s)) $services = array_unique($s[1]);
            $this->line('file '.trim($path, '/').': '.($sends ? 'sends mail' : 'has a form')
                .($actions ? '; form posts to '.implode(', ', array_slice($actions, 0, 5)) : '')
                .($services ? '; form service '.implode(', ', array_slice($services, 0, 3)) : '')
                .'; addresses '.($emails ? implode(', ', array_slice($emails, 0, 8)) : 'none written in the file'));
            if (++$found >= 25) break;
        }
        if ($found === 0) $this->line('no form or mail-sending code found in the files checked ('.min(count($files), $max).').');
    }
}
