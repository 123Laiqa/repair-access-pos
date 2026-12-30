<?php
// One time: makes our own support mailbox and sends ONE test email from it, signed in as it. Stops at the first problem; never sends twice.
// The password goes only to a private folder outside every website. Never printed. The one recipient comes from a private control file.
// Usage: php support-mail-once.php /path/to/app domain mailbox /private/folder /path/to/recipient-file
if (PHP_SAPI !== 'cli' || count($argv) !== 6) exit("usage\n");
[, $app, $d, $box, $dir, $toFile] = $argv; $from = "$box@$d";
require $app.'/vendor/autoload.php';
(require $app.'/bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\{Address, Email};
$stop = function (string $why) { echo "STOPPED: $why\n"; exit; };
umask(0077);
$to = trim((string) @file_get_contents($toFile));
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) $stop('no single recipient set');
if (is_file("$dir/test-tried")) $stop('the one test was already tried');
if (is_file("$dir/password")) $stop('a password is already kept here');
$cp = app(App\Services\RaHostingAutoSetup::class)->driver();
$f = $cp->findDomain($d);
if (count($f) !== 1 || $f[0]['suspended'] || $f[0]['main_domain'] !== $d) $stop('the hosting account is not the one expected');
if (in_array($from, $cp->mailboxes($f[0]['user'], $d), true)) $stop('the mailbox already exists; left alone');
$pass = App\Services\BusinessEmail\WhmMailboxProvisioner::password();
if (!is_dir($dir) && !mkdir($dir, 0700)) $stop('private folder not made');
chmod($dir, 0700);
if (file_put_contents("$dir/password", $pass) !== strlen($pass)) $stop('password not kept; mailbox not made');
chmod("$dir/password", 0600);
try { $cp->addMailbox($f[0]['user'], $box, $d, $pass, 1024); } catch (Throwable $e) { $stop('mailbox: '.str_replace($pass, '***', mb_substr($e->getMessage(), 0, 200))); }
if (!in_array($from, $cp->mailboxes($f[0]['user'], $d), true)) $stop('the mailbox does not show after making it');
echo "mailbox made: $from (1 GB)\n";
sleep(3);
$mail = (new Email())->from(new Address($from, 'Repair Access'))->replyTo($from)->to($to)
    ->subject('[TEST] Test Customer, your new POS for Test Shop is ready')
    ->text("This is a test with made-up details.\n\nWelcome to Repair Access, Test Customer. Test Shop's new POS is ready for you to try.\n\nTo sign in, open pos.example.com, press Forgot your password? and type in owner@example.com. We'll email you a link that works for 60 minutes.\n\nNeed a hand? Just reply to this email.\n\nThe Repair Access team\n");
$t = new EsmtpTransport("mail.$d", 465, true); $t->setUsername($from); $t->setPassword($pass); $t->setLocalDomain("mail.$d");
file_put_contents("$dir/test-tried", gmdate('c'));
try { $sent = $t->send($mail); } catch (Throwable $e) { $stop('test not accepted: '.str_replace([$pass, base64_encode($pass), $to], '***', mb_substr($e->getMessage(), 0, 300))); }
$ok = array_filter(preg_split('/\R/', $sent->getDebug()), fn ($l) => preg_match('/< 250[ -].*\bid=/i', $l));
echo 'test sent '.gmdate('Y-m-d H:i:s').' UTC to '.count($sent->getEnvelope()->getRecipients())." address\nserver answer: ".str_replace($to, '***', trim(end($ok) ?: 'accepted, no id shown'))."\n";
