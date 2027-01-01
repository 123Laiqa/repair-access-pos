<?php
// Release only. Compare the complete ledger against the pinned migration set.
// Never infer "none pending" from empty or localised Artisan output.
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

[, $base, $source, $expected, $phase] = $argv;
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$files = glob($source.'/database/migrations/*.php');
$names = array_map(fn ($file) => basename($file, '.php'), $files);
$ran = DB::table('migrations')->pluck('migration')->all();
$pending = array_values(array_diff($names, $ran));
if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)
    || count($names) < 405 || array_diff($ran, $names)
    || count(array_unique($ran)) !== count($ran)
    || $pending !== ($phase === 'before' ? [$expected] : [])) {
    exit(1);
}
foreach ([
    '2027_01_01_090000_create_ra_sales_intake_outbox' => ['ra_sales_intake_outbox' => null],
    '2027_01_01_093500_create_crm_super_admin_handoffs' => ['ra_crm_super_admin_handoffs' => null],
    '2027_01_01_093000_verified_google_ads_shop_links' => [
        'ra_ads_agency_requests' => null, 'ra_marketing_connections' => ['ads_auth_context' => 20]],
    '2027_01_01_090800_bind_chatgpt_connector_resource' => ['ra_connector_links' => ['resource' => 300, 'scope' => 100]],
] as $migration => $tables) {
    $present = in_array($migration, $ran, true);
    foreach ($tables as $table => $columns) {
        if (Schema::hasTable($table) !== ($columns !== null || $present)) {
            exit(1);
        }
        foreach ($columns ?? [] as $column => $length) {
            $info = DB::selectOne('select IS_NULLABLE as nullable_flag, CHARACTER_MAXIMUM_LENGTH as size_val,
                DATA_TYPE as type_val from information_schema.columns
                where table_schema = database() and table_name = ? and column_name = ?', [$table, $column]);
            if (($info !== null) !== $present || ($info && ($info->nullable_flag !== 'YES'
                || $info->type_val !== 'varchar' || (int)$info->size_val !== $length))) {
                exit(1);
            }
        }
    }
}
if (isset($argv[5])) {
    // Matrix tmpfs only. Compare all table/column types and nullability, as in mysql-readback.php.
    if (getenv('APP_ENV') !== 'testing' || !preg_match('/^ra_synthetic_(fresh|upgrade)_[0-9]+$/D', DB::scalar('select database()'))
        || !in_array($argv[5], ['/tmp/fresh.json', '/tmp/upgrade.json'], true)) {
        exit(1);
    }
    $columns = DB::select('select table_name as t, column_name as c, column_type as typ, is_nullable as nullable
        from information_schema.columns where table_schema=database() order by table_name, column_name');
    if (!$columns || !file_put_contents($argv[5], json_encode($columns, JSON_THROW_ON_ERROR))) {
        exit(1);
    }
}
echo "SCHEMA_OK\n";
