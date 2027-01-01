<?php
// Independent SQL readback. Never rely on artisan output alone.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $e): never {
    fwrite(STDERR, "SQL readback failed: ".$e->getMessage().PHP_EOL);
    exit(1);
});
$db = DB::connection();
$config = $db->getConfig();
if ($app->configurationIsCached() || !in_array($config['driver'], ['mysql','mariadb'], true)
    || $config['driver'] !== getenv('DB_CONNECTION') || $config['host'] !== '127.0.0.1'
    || !empty($config['unix_socket']) || !empty($config['url']) || $config['database'] !== 'ra_ci'
    || $db->scalar('select database()') !== 'ra_ci') {
    throw new RuntimeException('Expected uncached disposable loopback ra_ci');
}
if ($argv[1] === 'guard') {
    echo 'Engine '.$db->scalar('select version()').PHP_EOL;
    exit;
}
$expected = array_map(fn ($p) => basename($p, '.php'), glob($argv[1].'/*.php'));
$actual = $db->table('migrations')->pluck('migration')->all();
sort($expected);
sort($actual);
if (!$expected || $expected !== $actual) {
    throw new RuntimeException('Migration mismatch '.json_encode([array_diff($expected,$actual),array_diff($actual,$expected),count($actual)]));
}
$tables = $db->select('select table_name as t, column_name as c, column_type as typ, is_nullable as nullable
    from information_schema.columns where table_schema=database() order by table_name, column_name');
$names = array_unique(array_column($tables,'t'));
if (!in_array('migrations',$names,true) || !in_array('users',$names,true)) {
    throw new RuntimeException('Missing core tables');
}
if (!file_put_contents($argv[2], json_encode($tables, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT))) {
    throw new RuntimeException('Schema snapshot failed');
}
echo 'SQL verified '.count($actual).' migrations, '.count($names).' tables, '.count($tables).' columns'.PHP_EOL;
