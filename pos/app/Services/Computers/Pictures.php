<?php

namespace App\Services\Computers;

/**
 * The one latest picture of each session, in the server's memory only.
 * The POS cache is not used: on most of our servers it is the database or a folder on the disk. This is a folder that Linux keeps in memory
 * (/dev/shm); if that is missing or is really on a disk, screen help does not start. The app encrypts each picture before it is sent, and the
 * key lives here too, so any copy a web server makes on its way through is unreadable once the session is over.
 */
final class Pictures
{
    private const HEAD = 512;

    /** The folder, or null when this server has no memory folder we can use. */
    public static function folder(): ?string
    {
        $base = rtrim((string) config('ra_computer.pictures'), '/');
        if ($base === '' || !is_dir($base) || !is_writable($base) || !self::inMemory($base)) return null;
        $dir = $base.'/ra-help-'.substr(hash('sha256', config('app.key').base_path()), 0, 16);
        if (!is_dir($dir)) @mkdir($dir, 0700);
        // Somebody else on a shared server may have made it first: then it is not ours to trust.
        if (is_link($dir) || !is_dir($dir) || (function_exists('posix_geteuid') && fileowner($dir) !== posix_geteuid()) || (fileperms($dir) & 077)) return null;
        return $dir;
    }

    private static function inMemory(string $path): bool
    {
        $real = realpath($path); $best = ''; $type = '';
        foreach (@file('/proc/self/mounts') ?: [] as $line) {
            $p = explode(' ', $line); $at = $p[1] ?? '';
            if (($at === '/' || $real === $at || str_starts_with($real.'/', $at.'/')) && strlen($at) >= strlen($best)) [$best, $type] = [$at, $p[2] ?? ''];
        }
        return in_array($type, ['tmpfs', 'ramfs'], true);
    }

    private static function file(string $uid): ?string
    {
        return ($d = self::folder()) ? $d.'/'.substr(hash('sha256', $uid), 0, 40) : null;
    }

    private static function now(): int { return (int) now()->getTimestampMs(); }

    /** Starts a session's place in memory and returns its key, or null when there is nowhere to keep it. */
    public static function open(string $uid): ?string
    {
        if (!($file = self::file($uid))) return null;
        $key = base64_encode(random_bytes(32));
        self::forget($uid);
        $f = @fopen($file, 'x+b'); if (!$f) return null;
        chmod($file, 0600);
        $ok = self::save($f, ['key' => $key, 'seq' => 0, 'note' => 'starting', 'heard' => self::now(), 'seen' => self::now(), 'at' => 0], '');
        fclose($f);
        if (!$ok) { self::forget($uid); return null; }
        return $key;
    }

    /** @param callable(array, string): ?array{0: array, 1: ?string} $do gets the head and the picture, returns what to keep. A null picture means unchanged. */
    private static function with(string $uid, callable $do): ?array
    {
        $file = self::file($uid);
        $f = $file ? @fopen($file, 'r+b') : false; if (!$f) return null;
        try {
            flock($f, LOCK_EX);
            // Empty: it was forgotten while we waited, so nothing may be put back.
            $head = json_decode(rtrim((string) fread($f, self::HEAD)), true); if (!is_array($head)) return null;
            $picture = (string) stream_get_contents($f);
            [$new, $put] = $do($head, $picture);
            if ($new !== $head || $put !== null) self::save($f, $new, $put);
            return [$new, $put ?? $picture];
        } finally { fclose($f); }
    }

    private static function save($f, array $head, ?string $picture): bool
    {
        $say = str_pad(json_encode($head), self::HEAD);
        rewind($f);
        if (fwrite($f, $say) !== self::HEAD) return false;
        if ($picture !== null) { ftruncate($f, self::HEAD); if (fwrite($f, $picture) !== strlen($picture)) { ftruncate($f, self::HEAD); return false; } }
        return fflush($f);
    }

    /** What the app sent: a picture, or a word on why there is none, which takes the last picture away. Null when the session is gone; false when it is older than what we have. */
    public static function put(string $uid, int $seq, string $picture, ?string $note): ?bool
    {
        $new = false;
        $r = self::with($uid, function ($h, $old) use ($seq, $picture, $note, &$new) {
            if ($seq <= $h['seq']) return [$h, null];
            $new = true;
            return [['seq' => $seq, 'note' => $note, 'heard' => self::now(), 'at' => $note === null ? self::now() : 0] + $h, $note === null ? $picture : ''];
        });
        return $r === null ? null : $new;
    }

    /** For the one viewer: the head and the picture, which is blank when it is too old to show. */
    public static function look(string $uid): ?array
    {
        return self::with($uid, function ($h, $old) {
            $stale = $old !== '' && self::now() - $h['at'] > (int) config('ra_computer.picture_seconds') * 1000;
            return [['seen' => self::now()] + $h, $stale ? '' : null];
        });
    }

    /** When the app was last heard and the viewer last looked, in milliseconds. Never the picture. */
    public static function head(string $uid): ?array
    {
        $file = self::file($uid); $f = $file ? @fopen($file, 'rb') : false; if (!$f) return null;
        flock($f, LOCK_SH); $h = json_decode(rtrim((string) fread($f, self::HEAD)), true); fclose($f);
        return is_array($h) ? $h : null;
    }

    /** Emptied under the lock first, so a picture on its way in finds nothing to go into. */
    public static function forget(string $uid): void
    {
        $file = self::file($uid); $f = $file && is_file($file) ? @fopen($file, 'r+b') : false; if (!$f) return;
        flock($f, LOCK_EX); ftruncate($f, 0); @unlink($file); fclose($f);
    }

    /** Anything left behind by a session that is over. @param list<string> $open */
    public static function sweep(array $open): int
    {
        if (!($d = self::folder())) return 0;
        $keep = array_map(fn ($u) => substr(hash('sha256', $u), 0, 40), $open); $n = 0;
        foreach (scandir($d) ?: [] as $name) {
            $at = "$d/$name";
            if ($name[0] === '.' || in_array($name, $keep, true) || !is_file($at) || time() - filemtime($at) < 30) continue;
            if ($f = @fopen($at, 'r+b')) { flock($f, LOCK_EX); ftruncate($f, 0); fclose($f); }
            @unlink($at); $n++;
        }
        return $n;
    }
}
