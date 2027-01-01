<?php
// Read-only: may our hosting login manage the server's bot protection at all, and with which tool? Prints names of permissions and plugins only.
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); use Illuminate\Support\Facades\Http;
$c = config('ra_hosting_setup.whm'); $get = fn (string $fn) => Http::withHeaders(['Authorization' => 'whm '.$c['user'].':'.$c['token']])->timeout(30)->get('https://'.$c['host'].':'.$c['port'].'/json-api/'.$fn, ['api.version' => 1])->json();
$p = $get('myprivs'); $l = (array) data_get($p, 'data.privileges.0', data_get($p, 'data.privileges', [])); echo 'may: '.implode(', ', array_keys(array_filter($l)))."\n"; if (!$l) echo 'says: '.mb_substr((string) data_get($p, 'metadata.reason', data_get($p, 'cpanelresult.error', '?')), 0, 160)."\n";
$a = (array) data_get($get('applist'), 'data.app', []); echo count($a).' tools; about protection: '.(implode(', ', array_filter($a, fn ($x) => is_string($x) && preg_match('/imunify|modsec|hulk|csf|firewall|plugin/i', $x))) ?: 'none')."\n";
echo 'Imunify on the server: '.(file_exists('/usr/bin/imunify360-agent') ? 'full' : (file_exists('/usr/bin/imunify-antivirus') ? 'antivirus' : 'not visible')).', its settings may be changed from our account: '.(is_writable('/etc/sysconfig/imunify360') ? 'yes' : 'no')."\n";
