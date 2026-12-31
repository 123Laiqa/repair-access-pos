<?php
// Sends one approved email from our support mailbox, once, from a private file {"to","subject","text","sha","send"}. No Cc or Bcc. Without "send" it only looks. The mailbox password is never printed.
// Usage: php support-mail-send.php /path/to/app domain mailbox /private/folder /path/to/json
if (PHP_SAPI !== 'cli' || count($argv) !== 6) exit("usage\n");
[, $app, $d, $box, $dir, $json] = $argv; $from = "$box@$d"; require $app.'/vendor/autoload.php';
(require $app.'/bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Http}; use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport; use Symfony\Component\Mime\{Address, Email};
$stop = function (string $why) { echo "STOPPED: $why\n"; exit; }; umask(0077);
$m = json_decode((string) @file_get_contents($json), true) ?: $stop('no email set'); $to = (string) $m['to']; $text = (string) $m['text'];
if (!filter_var($to, FILTER_VALIDATE_EMAIL) || hash('sha256', $text) !== $m['sha']) $stop('the address or the words are not as approved');
echo 'words as approved: yes, '.mb_strlen($text)." characters\n";
$bad = 0; preg_match_all('~https://[a-z0-9./-]+~', $text, $u);
foreach (array_unique($u[0]) as $x) { try { $r = Http::withHeaders(['User-Agent' => 'Mozilla/5.0'])->connectTimeout(8)->timeout(25)->get($x); $b = $r->body(); echo "$x: {$r->status()} | ends at ".($r->effectiveUri()?->getPath() ?: '/').' | title '.(preg_match('~<title[^>]*>([^<]*)~i', $b, $t) ? trim(html_entity_decode($t[1])) : '-').' | forgot link '.(stripos($b, 'forgot') !== false ? 'yes' : 'no').' | size '.strlen($b)."\n"; $bad += $r->ok() ? 0 : 1; } catch (Throwable $e) { $bad++; echo "$x: no answer (".class_basename($e).")\n"; } }
$l = DB::table('users')->where('email', $to)->whereNull('deleted_at')->first(['ra_role', 'ra_status', 'ra_shop_id']); echo 'login: '.($l ? "$l->ra_role $l->ra_status at shop $l->ra_shop_id, Eva calls ".(App\Services\AgentPro\EvaVoice::on((int) $l->ra_shop_id) ? 'on' : 'OFF') : 'NONE')."\n"; $bad += $l ? 0 : 1;
$mark = "$dir/sent-".hash('sha256', strtolower($to).'|'.$m['subject']); if (is_file($mark)) $stop('this email was already tried at '.trim((string) file_get_contents($mark)));
$pass = trim((string) @file_get_contents("$dir/password")); if ($pass === '') $stop('no mailbox password kept');
if ($bad) $stop('something in the email does not work yet; not sent'); if (empty($m['send'])) $stop('looked only, ready to send');
$mail = (new Email())->from(new Address($from, 'Repair Access'))->replyTo($from)->to($to)->subject($m['subject'])->text($text);
$t = new EsmtpTransport("mail.$d", 465, true); $t->setUsername($from); $t->setPassword($pass); $t->setLocalDomain("mail.$d"); file_put_contents($mark, gmdate('c'));
try { $sent = $t->send($mail); } catch (Throwable $e) { $stop('not accepted: '.str_replace([$pass, base64_encode($pass)], '***', mb_substr($e->getMessage(), 0, 300))); }
$ok = array_filter(preg_split('/\R/', $sent->getDebug()), fn ($l) => preg_match('/< 250[ -].*\bid=/i', $l));
echo 'SENT '.gmdate('Y-m-d H:i:s').' UTC to '.count($sent->getEnvelope()->getRecipients())." address\nserver answer: ".trim(end($ok) ?: 'accepted, no id shown')."\n";
