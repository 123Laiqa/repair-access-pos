<?php
declare(strict_types=1);
// Pure metadata fixtures. Never dispatch the native action or open PDO.
require __DIR__.'/crm-preflight.php';
set_error_handler(static function () { throw new RuntimeException(); });
function rejects(callable $fn): void {
    try { $fn(); } catch (Throwable) { return; }
    throw new LogicException('unexpected pass');
}
$local = ['driver'=>'mysql','host'=>'localhost','port'=>3306,'database'=>'synthetic'];
$dsn = fn($options) => CrmPreflight::dsn(['default'=>'mysql','connections'=>['mysql'=>$options + $local]]);
if ($dsn([]) !== 'mysql:host=localhost;port=3306;dbname=synthetic') exit(1);
foreach (['host'=>'other.invalid','port'=>3307,'database'=>'x;host=other','url'=>'url',
          'unix_socket'=>'/unreviewed','prefix'=>'p_','read'=>[1],'write'=>[1],'options'=>[1]] as $k=>$v) {
    rejects(fn() => $dsn([$k=>$v]));
}
$tables = $columns = [];
$indexes = [['clients','one','uuid',null],['pos_installations','two','key',null],
    ['pos_mappings','three','pos_installation_id',null],['pos_mappings','three','pos_shop_id',null]];
$fields = (new ReflectionClass(CrmPreflight::class))->getConstant('FIELDS');
foreach ($fields as $table=>$list) {
    $tables[$table] = 'InnoDB';
    foreach (explode(' ', $list) as $col) {
        $length = ['uuid'=>36,'source_id'=>36,'kind'=>24,'result'=>24,'fingerprint'=>64,'summary'=>65535][$col] ?? 255;
        $nullable = in_array("$table.$col", ['contacts.phone','clients.trading_name','sales_intake_events.client_id',
            'sales_intake_events.shop_id','sales_intake_events.review_payload'], true);
        $type = match ($col) {
            'uuid','source_id' => 'char', 'review_payload','summary'=>'text',
            'id','client_id','shop_id','installation_id','task_id'=>'bigint', default=>'varchar',
        };
        $columns["$table.$col"] = [$table,$col,$type,$length,$nullable ? 'YES':'NO',1,
            $col === 'id' ? 'auto_increment':'',$type === 'bigint' ? 'bigint unsigned':$type];
    }
    if ($table === 'activities') {
        $base = [$tables,$columns,$indexes];
        $digest = CrmPreflight::evaluate('before534', ...$base);
        if (strlen($digest) !== 64) exit(1);
        rejects(fn() => CrmPreflight::evaluate('before535', ...$base));
    }
}
$indexes[] = ['sales_intake_events','PRIMARY','id',null];
$indexes[] = ['sales_intake_events','four','installation_id',null];
$indexes[] = ['sales_intake_events','four','source_id',null];
$indexes[] = ['sales_intake_onboarding','five','client_id',null];
$indexes[] = ['sales_intake_onboarding','six','task_id',null];
$after = CrmPreflight::evaluate('after534',$tables,$columns,$indexes);
if ($after === $digest || $after !== CrmPreflight::evaluate('before535',$tables,$columns,$indexes)) exit(1);
rejects(fn() => CrmPreflight::evaluate('before534',$tables,$columns,$indexes));
rejects(fn() => CrmPreflight::evaluate('other',$tables,$columns,$indexes));
foreach ([['clients.uuid',4,'YES'],['clients.uuid',3,32],['clients.uuid',2,'binary'],
          ['clients.status',2,'enum'],['contacts.phone',4,'NO'],['work_tasks.title',0,'unexpected'],
          ['sales_intake_events.fingerprint',3,32],['sales_intake_events.review_payload',4,'NO']] as [$name,$i,$v]) {
    $bad = $columns;
    $bad[$name][$i] = $v;
    rejects(fn() => CrmPreflight::evaluate('after534',$tables,$bad,$indexes));
}
$bad = $columns;
$bad[] = ['clients','mandatory','varchar',10,'NO',1,'','varchar'];
rejects(fn() => CrmPreflight::evaluate('after534',$tables,$bad,$indexes));
foreach ([array_slice($indexes,1), array_slice($indexes,0,-1), [...$indexes,['clients','one','id',null]],
          [['clients','one','uuid',10],...array_slice($indexes,1)]] as $bad) {
    rejects(fn() => CrmPreflight::evaluate('after534',$tables,$columns,$bad));
}
echo "Offline CRM metadata checks passed\n";
