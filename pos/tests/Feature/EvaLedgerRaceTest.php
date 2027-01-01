<?php

namespace Tests\Feature;

use App\Services\BrowserAssist\EvaLedger;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class EvaLedgerRaceTest extends TestCase
{
    public static function lanes(): array
    {
        return [['browser'], ['crm'], ['shared-shop']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('lanes')]
    public function test_two_processes_share_one_slot_and_restart_keeps_the_unsettled_hold(string $lane): void
    {
        $file = tempnam(sys_get_temp_dir(), 'eva-race-');
        $worker = fn ($op) => new Process([PHP_BINARY, base_path('tests/Support/eva-ledger-worker.php'), $file, $op, $lane], base_path(),
            ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array']);
        try {
            $worker('init')->mustRun();
            $a = $worker('1');
            $b = $worker('2');
            $a->start();
            $b->start();
            $a->wait();
            $b->wait();
            $this->assertEqualsCanonicalizing(['reserved', '429'], [$a->getOutput(), $b->getOutput()]);
            $this->assertSame('1/'.EvaLedger::HOLD, $worker('audit')->mustRun()->getOutput());
            $this->assertSame('429', $worker('1')->mustRun()->getOutput());
        } finally {
            unlink($file);
        }
    }
}
