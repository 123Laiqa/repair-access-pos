<?php

namespace App\Services\Phones;

/** A small A4 PDF writer: text, lines and one table. Uses the fonts every PDF reader already has, so files stay tiny. */
final class PhonePdf
{
    private const REG = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];
    private array $pages = [];
    private string $p = '';
    public float $y = 800;
    /** One JPEG, such as the shop's logo. */
    private ?array $img = null;

    /** $lang: write the known words in this language. Null is English. */
    public function __construct(private string $foot = '', private ?string $lang = null)
    {
    }

    /** PDF text is Windows-1252; anything it can't show becomes a question mark. */
    private static function raw(string $s): string
    {
        $s = strtr($s, ["\u{2018}" => "'", "\u{2019}" => "'", "\u{2013}" => '-', "\u{2014}" => '-', "\u{00a0}" => ' ']);
        return mb_convert_encoding(preg_replace('/[\p{Cc}\p{Cf}]/u', '', $s) ?? '', 'Windows-1252', 'UTF-8');
    }

    public static function width(string $s, float $size, bool $bold = false): float
    {
        $w = 0;
        foreach (str_split(self::raw($s)) as $c) { $o = ord($c) - 32; $w += self::REG[$o] ?? 556; }
        return $w * $size / 1000 * ($bold ? 1.07 : 1);
    }

    public function text(float $x, float $y, string $s, float $size = 9, bool $bold = false, string $align = 'l', float $grey = 0.1): void
    {
        if ($s === '') return;
        if ($this->lang) $s = Words::say($this->lang, $s);
        if ($align === 'r') $x -= self::width($s, $size, $bold);
        $this->p .= sprintf("BT /F%d %.2F Tf %.2F g %.2F %.2F Td (%s) Tj ET\n", $bold ? 2 : 1, $size, $grey, $x, $y, addcslashes(self::raw($s), '\\()'));
    }

    public function line(float $y, float $x1 = 40, float $x2 = 555, float $grey = 0.8): void
    {
        $this->p .= sprintf("%.2F G 0.6 w %.2F %.2F m %.2F %.2F l S\n", $grey, $x1, $y, $x2, $y);
    }

    /** A JPEG of $pw by $ph pixels, drawn $w by $h with its bottom left corner at $x, $y. */
    public function picture(string $jpg, int $pw, int $ph, float $x, float $y, float $w, float $h): void
    {
        $this->img = [$jpg, $pw, $ph];
        $this->p .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /L Do Q\n", $w, $h, $x, $y);
    }

    /** @return list<string> */
    public static function wrap(string $s, float $max, float $size, bool $bold = false): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $s) as $para) {
            $now = '';
            foreach (preg_split('/ +/', trim($para)) as $w) {
                while (self::width($w, $size, $bold) > $max && mb_strlen($w) > 1) { // one very long word
                    $n = mb_strlen($w);
                    while ($n > 1 && self::width(mb_substr($w, 0, $n), $size, $bold) > $max) $n--;
                    if ($now !== '') { $out[] = $now; $now = ''; }
                    $out[] = mb_substr($w, 0, $n);
                    $w = mb_substr($w, $n);
                }
                $try = $now === '' ? $w : "$now $w";
                if (self::width($try, $size, $bold) > $max) { $out[] = $now; $now = $w; } else $now = $try;
            }
            $out[] = $now;
        }
        return $out;
    }

    public function room(float $need): bool
    {
        if ($this->y - $need > 50) return false;
        $this->page();
        return true;
    }

    public function page(): void
    {
        if ($this->p !== '') $this->pages[] = $this->p;
        $this->p = '';
        $this->y = 800;
    }

    /** Text that wraps and moves down the page. */
    public function para(string $s, float $size = 9, bool $bold = false, float $x = 40, float $max = 515): void
    {
        if ($this->lang) $s = implode("\n", array_map(fn ($l) => Words::say($this->lang, $l), explode("\n", $s)));
        foreach (self::wrap($s, $max, $size, $bold) as $l) { $this->room($size + 4); $this->text($x, $this->y, $l, $size, $bold); $this->y -= $size + 4; }
    }

    /** @param list<array{0: string, 1: float, 2?: string}> $cols heading, width, align @param iterable<list<string>> $rows */
    public function table(array $cols, iterable $rows, float $size = 8.5): void
    {
        $head = function () use ($cols) {
            $x = 40;
            foreach ($cols as $c) { $r = ($c[2] ?? 'l') === 'r'; $this->text($r ? $x + $c[1] - 4 : $x, $this->y, $c[0], 8, true, $r ? 'r' : 'l', 0.35); $x += $c[1]; }
            $this->line($this->y - 5, 40, 555, 0.5);
            $this->y -= 17;
        };
        $this->room(60); $head();
        foreach ($rows as $row) {
            $cells = array_map(fn ($v, $c) => self::wrap($this->lang ? implode("\n", array_map(fn ($l) => Words::say($this->lang, $l), explode("\n", (string) $v))) : (string) $v, $c[1] - 6, $size), $row, $cols);
            $h = max(array_map('count', $cells)) * ($size + 2.5) + 5;
            if ($this->room($h)) $head();
            $x = 40;
            foreach ($cells as $i => $lines) {
                $r = ($cols[$i][2] ?? 'l') === 'r';
                foreach ($lines as $n => $l) $this->text($r ? $x + $cols[$i][1] - 4 : $x, $this->y - $n * ($size + 2.5), $l, $size, false, $r ? 'r' : 'l');
                $x += $cols[$i][1];
            }
            $this->y -= $h;
            $this->line($this->y + $size + 1, 40, 555, 0.9);
        }
        $this->y -= 4;
    }

    public static function report(string $file, string $title, string $period, array $columns, iterable $rows)
    {
        $pdf = new self($title);
        $pdf->para($title, 15, true);
        $pdf->para($period);
        $pdf->table($columns, $rows);
        return response($pdf->out(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$file.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function out(): string
    {
        $this->page();
        $n = count($this->pages);
        $obj = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>', 4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
        $kids = []; $pic = 5 + $n * 2;
        if ($this->img) $obj[$pic] = '<< /Type /XObject /Subtype /Image /Width '.$this->img[1].' /Height '.$this->img[2].' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($this->img[0])." >>\nstream\n".$this->img[0]."\nendstream";
        foreach ($this->pages as $i => $body) {
            $this->p = $body;
            $this->text(40, 28, $this->foot, 7.5, false, 'l', 0.45);
            if ($n > 1) $this->text(555, 28, 'Page '.($i + 1)." of $n", 7.5, false, 'r', 0.45);
            $id = 5 + $i * 2;
            $kids[] = "$id 0 R";
            $obj[$id] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>'.($this->img ? " /XObject << /L $pic 0 R >>" : '').' >> /Contents '.($id + 1).' 0 R >>';
            $z = gzcompress($this->p);
            $obj[$id + 1] = '<< /Length '.strlen($z)." /Filter /FlateDecode >>\nstream\n$z\nendstream";
        }
        $obj[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids)."] /Count $n >>";
        ksort($obj);
        $out = "%PDF-1.4\n"; $at = [];
        foreach ($obj as $i => $o) { $at[] = strlen($out); $out .= "$i 0 obj\n$o\nendobj\n"; }
        $x = strlen($out);
        $out .= "xref\n0 ".(count($obj) + 1)."\n0000000000 65535 f \n".implode('', array_map(fn ($a) => sprintf("%010d 00000 n \n", $a), $at));
        return $out.'trailer << /Size '.(count($obj) + 1)." /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
    }
}
