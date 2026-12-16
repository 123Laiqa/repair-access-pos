<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Every Blade view compiles to valid PHP (catches "@endif@if" style typos before a page returns a server error). */
class RaBladeCompilesTest extends TestCase
{
    public function test_every_view_compiles_to_valid_php(): void
    {
        $dir = sys_get_temp_dir().'/ra-blade-lint-'.bin2hex(random_bytes(4));
        mkdir($dir);
        $bad = [];
        try {
            foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
                $out = $dir.'/'.md5($file->getPathname()).'.php';
                file_put_contents($out, Blade::compileString($file->getContents()));
                exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($out).' 2>&1', $lines, $code);
                if ($code !== 0) $bad[] = $file->getRelativePathname();
                $lines = [];
            }
        } finally {
            array_map('unlink', glob($dir.'/*.php'));
            rmdir($dir);
        }
        $this->assertSame([], $bad, 'These views do not compile to valid PHP.');
    }
}
