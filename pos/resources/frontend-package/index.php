<?php

declare(strict_types=1);

/*
 * Repair Access POS - front door for __RA_HOST__
 *
 * Every POS page is served by the Repair Access servers. This file only forwards each visit there,
 * signed with this address's private key (ra-config.php), and sends the answer back. No customer
 * data is stored on this hosting. The shop's own look lives in site-assets/.
 */

$cfg = require __DIR__.'/ra-config.php';
@ini_set('zlib.output_compression', '0');
@ini_set('display_errors', '0');
if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', '1');
}

function ra_fail(int $code, string $title, string $text): void
{
    http_response_code($code);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'
        .htmlspecialchars($title).'</title></head><body style="font-family:system-ui,sans-serif;max-width:520px;margin:15vh auto;padding:0 20px;color:#0f172a">'
        .'<h1 style="font-size:22px">'.htmlspecialchars($title).'</h1><p>'.htmlspecialchars($text).'</p></body></html>';
    exit;
}

if (!is_array($cfg) || empty($cfg['host']) || empty($cfg['origin']) || empty($cfg['secret']) || !function_exists('curl_init')) {
    ra_fail(500, 'POS not set up', 'This address is missing its POS settings. Please contact Repair Access support.');
}

$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
// A trade website sits in a real folder, so the web server adds a slash to its address. The POS knows it without one.
$uri = (string) preg_replace('~^/trade/(?=\?|$)~D', '/trade', $uri);
if ($uri === '' || $uri[0] !== '/') {
    $uri = '/'.$uri;
}
$https = in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)
    || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
if (!$https) {
    header('Location: https://'.$cfg['host'].$uri, true, 301);
    exit;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$ts = (string) time();
$sig = hash_hmac('sha256', implode("\n", ['v1', $ts, $cfg['host'], $method, $uri, $ip]), (string) $cfg['secret']);

// Pass the browser's headers through, except the ones that describe this hop.
$skip = ['host', 'connection', 'content-length', 'transfer-encoding', 'expect', 'keep-alive', 'te', 'trailer', 'upgrade',
    'proxy-connection', 'proxy-authorization', 'x-ra-site', 'x-ra-ts', 'x-ra-sig', 'x-ra-client-ip', 'x-forwarded-for',
    'x-forwarded-host', 'x-forwarded-proto', 'x-forwarded-port', 'x-forwarded-prefix', 'forwarded'];
$headers = [];
foreach ($_SERVER as $key => $value) {
    if (!is_string($value)) {
        continue;
    }
    if (strncmp($key, 'HTTP_', 5) === 0) {
        $name = strtolower(str_replace('_', '-', substr($key, 5)));
    } elseif ($key === 'CONTENT_TYPE') {
        $name = 'content-type';
    } else {
        continue;
    }
    if (!in_array($name, $skip, true)) {
        $headers[$name] = $name.': '.$value;
    }
}

$body = null;
if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
    $type = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (strncmp($type, 'multipart/form-data', 19) === 0) {
        // PHP has already unpacked the upload, so rebuild it (fields and files) for the onward request.
        unset($headers['content-type']);
        $fields = [];
        $flat = function (string $name, $value) use (&$flat, &$fields): void {
            if (is_array($value)) {
                foreach ($value as $k => $v) {
                    $flat($name.'['.$k.']', $v);
                }
                return;
            }
            $fields[$name] = (string) $value;
        };
        foreach ($_POST as $k => $v) {
            $flat((string) $k, $v);
        }
        $file = function (string $name, $names, $tmp, $types, $errors) use (&$file, &$fields): void {
            if (is_array($names)) {
                foreach ($names as $k => $n) {
                    $file($name.'['.$k.']', $n, $tmp[$k] ?? '', $types[$k] ?? '', $errors[$k] ?? UPLOAD_ERR_NO_FILE);
                }
                return;
            }
            if ((int) $errors === UPLOAD_ERR_OK && is_string($tmp) && is_uploaded_file($tmp)) {
                $fields[$name] = new CURLFile($tmp, is_string($types) && $types !== '' ? $types : 'application/octet-stream', (string) $names);
            }
        };
        foreach ($_FILES as $k => $f) {
            $file((string) $k, $f['name'], $f['tmp_name'], $f['type'], $f['error']);
        }
        $body = $fields;
    } else {
        $body = (string) file_get_contents('php://input');
    }
}

$responseHeaders = [];
$ch = curl_init(rtrim((string) $cfg['origin'], '/').$uri);
curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST => $method,
    CURLOPT_HTTPHEADER => array_merge(array_values($headers), [
        'X-RA-Site: '.$cfg['host'], 'X-RA-Ts: '.$ts, 'X-RA-Sig: '.$sig, 'X-RA-Client-IP: '.$ip, 'Expect:',
    ]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 180,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$responseHeaders): int {
        $trimmed = trim($line);
        if ($trimmed === '') {
            return strlen($line);
        }
        if (preg_match('~^HTTP/\S+\s+\d{3}~', $trimmed)) {
            $responseHeaders = []; // a new status line (after 100 Continue) starts a new header block
        } else {
            $responseHeaders[] = $trimmed;
        }
        return strlen($line);
    },
]);
if ($method === 'HEAD') {
    curl_setopt($ch, CURLOPT_NOBODY, true);
}
if ($body !== null) {
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
}
$out = curl_exec($ch);
if ($out === false) {
    ra_fail(502, 'POS temporarily unavailable', 'We could not reach the POS just now. Please try again in a minute.');
}
$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);

http_response_code($status > 0 ? $status : 502);
$drop = ['transfer-encoding', 'connection', 'keep-alive', 'content-length', 'server', 'x-powered-by', 'alt-svc'];
foreach ($responseHeaders as $line) {
    $p = strpos($line, ':');
    if ($p === false) {
        continue;
    }
    $name = strtolower(trim(substr($line, 0, $p)));
    if (!in_array($name, $drop, true)) {
        header($line, $name !== 'set-cookie');
    }
}
if ($method !== 'HEAD') {
    header('Content-Length: '.strlen((string) $out));
    echo $out;
}
