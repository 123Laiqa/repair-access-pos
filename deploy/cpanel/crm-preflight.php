<?php
declare(strict_types=1);

// CLI only. No kernel, provider boot, Artisan, customer rows or selectable target.
if (PHP_SAPI !== 'cli') exit(1);

final class CrmPreflight
{
    private const TABLES = "('users','clients','contacts','pos_installations','pos_mappings','work_tasks','activities','sales_intake_events','sales_intake_onboarding')";
    private const FIELDS = [
        'users' => 'id status email',
        'clients' => 'id uuid legal_name trading_name status account_owner_id timezone created_at updated_at',
        'contacts' => 'client_id name email phone preferred_channel marketing_consent created_at updated_at',
        'pos_installations' => 'id key active shared_secret',
        'pos_mappings' => 'client_id pos_installation_id pos_shop_id portal_enabled created_at updated_at',
        'work_tasks' => 'id client_id kind title instructions owner_user_id due_at status created_at updated_at',
        'activities' => 'client_id type visibility summary actor_label subject_type subject_id created_at updated_at',
        'sales_intake_events' => 'id installation_id source_id kind fingerprint result client_id shop_id review_payload created_at updated_at',
        'sales_intake_onboarding' => 'client_id task_id',
    ];

    private static function check(bool $ok): void
    {
        if (!$ok) throw new RuntimeException();
    }

    public static function dsn(array $config): string
    {
        $driver = $config['default'];
        self::check(in_array($driver, ['mysql','mariadb'], true));
        $db = $config['connections'][$driver];
        self::check($db['driver'] === $driver && preg_match('/^[A-Za-z0-9_]{1,64}$/D', $db['database']) === 1);
        foreach (['url','read','write','options','prefix'] as $key) {
            self::check(in_array($db[$key] ?? null, [null, '', []], true));
        }
        self::check(in_array($db['host'], ['localhost','127.0.0.1'], true) && (string)$db['port'] === '3306');
        $socket = $db['unix_socket'] ?? '';
        self::check(in_array($socket, ['', '/var/lib/mysql/mysql.sock', '/var/run/mysqld/mysqld.sock', '/tmp/mysql.sock'], true));
        return 'mysql:'.($socket === '' ? 'host='.$db['host'].';port=3306' : 'unix_socket='.$socket).';dbname='.$db['database'];
    }

    public static function inspect(string $phase): string
    {
        self::check(!getenv('APP_CONFIG_CACHE'));
        $file = '/home/phonelabs/soft-access-crm/bootstrap/cache/config.php';
        self::check(realpath($file) === $file && is_file($file));
        $config = (require $file)['database'];
        $dsn = self::dsn($config);
        $db = $config['connections'][$config['default']];
        $pdo = new PDO($dsn, $db['username'], $db['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        ]);
        $filter = ' WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN '.self::TABLES;
        $tables = $pdo->query('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES'.$filter.
            ' ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_KEY_PAIR);
        $columns = $pdo->query('SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,CHARACTER_MAXIMUM_LENGTH,IS_NULLABLE,
            COLUMN_DEFAULT IS NULL,EXTRA,COLUMN_TYPE FROM information_schema.COLUMNS'.$filter.
            ' ORDER BY TABLE_NAME,ORDINAL_POSITION')->fetchAll(PDO::FETCH_NUM);
        $indexes = $pdo->query('SELECT TABLE_NAME,INDEX_NAME,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS'.
            $filter.' AND NON_UNIQUE=0 ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX')->fetchAll(PDO::FETCH_NUM);
        return self::evaluate($phase, $tables, $columns, $indexes);
    }

    public static function evaluate(string $phase, array $tables, array $columns, array $indexes): string
    {
        self::check(in_array($phase, ['before534','after534','before535'], true));
        $fields = self::FIELDS;
        if ($phase === 'before534') unset($fields['sales_intake_events'], $fields['sales_intake_onboarding']);
        self::check(count($tables) === count($fields));
        $map = $keys = [];
        foreach ($columns as [$table,$col,$type,$length,$nullable,$noDefault,$extra,$definition]) {
            self::check(isset($fields[$table]));
            $map[$table][$col] = [$type,(int)$length,$nullable,$extra,$definition];
            if (!in_array($table, ['users','pos_installations'], true) && $nullable === 'NO' && $noDefault
                && !str_contains($extra, 'auto_increment') && !str_contains($extra, 'GENERATED')) {
                self::check(in_array($col, explode(' ', $fields[$table]), true) && $col !== 'trading_name');
            }
        }
        foreach ($fields as $table => $list) {
            self::check(($tables[$table] ?? '') === 'InnoDB');
            self::check(!array_diff(explode(' ', $list), array_keys($map[$table] ?? [])));
        }
        foreach ($indexes as [$table,$index,$col,$prefix]) {
            $keys[$table][$index][] = $prefix === null ? $col : null;
        }
        $unique = static fn($table,$cols) => in_array($cols, $keys[$table] ?? [], true);
        [$type,$len,$nullable,$extra] = $map['clients']['uuid'];
        self::check($nullable === 'NO' && $extra === '' && $unique('clients',['uuid']));
        self::check(($type === 'uuid') || (in_array($type,['char','varchar'],true) && $len >= 36));
        self::check($unique('pos_installations',['key']) && $unique('pos_mappings',['pos_installation_id','pos_shop_id']));
        self::check($map['contacts']['phone'][2] === 'YES');
        foreach (['clients','work_tasks'] as $table) self::check(str_contains($map[$table]['id'][3], 'auto_increment'));
        foreach (['clients.legal_name'=>160, 'contacts.name'=>100, 'contacts.email'=>190,
                  'contacts.phone'=>40, 'activities.summary'=>1530, 'work_tasks.instructions'=>110] as $field => $min) {
            [$table,$col] = explode('.', $field);
            self::check($map[$table][$col][1] >= $min);
        }
        foreach (['users.status'=>['active'], 'clients.status'=>['prospect','onboarding'],
                  'work_tasks.kind'=>['other'], 'work_tasks.status'=>['todo'], 'contacts.preferred_channel'=>['email'],
                  'activities.visibility'=>['internal']] as $field => $values) {
            [$table,$col] = explode('.', $field);
            [$type,$len,,,$definition] = $map[$table][$col];
            foreach ($values as $v) self::check($type === 'enum' ? str_contains($definition, "'".$v."'")
                : in_array($type,['char','varchar','text'],true) && $len >= strlen($v));
        }
        if ($phase !== 'before534') {
            $events = $map['sales_intake_events'];
            self::check($unique('sales_intake_events',['installation_id','source_id'])
                && $unique('sales_intake_onboarding',['client_id']) && $unique('sales_intake_onboarding',['task_id']));
            self::check(str_contains($events['id'][3], 'auto_increment') && $unique('sales_intake_events',['id']));
            foreach (['id','installation_id','client_id','shop_id'] as $col) {
                self::check(in_array($events[$col][4], ['bigint unsigned','bigint(20) unsigned'], true));
            }
            foreach (['id','installation_id'] as $col) self::check($events[$col][2] === 'NO');
            foreach (['client_id','task_id'] as $col) self::check($map['sales_intake_onboarding'][$col][2] === 'NO');
            foreach (['source_id'=>36,'kind'=>24,'result'=>24,'fingerprint'=>64] as $col => $len) {
                self::check($events[$col][2] === 'NO' && ((in_array($events[$col][0], ['char','varchar'], true) && $events[$col][1] === $len) || ($col === 'source_id' && $events[$col][0] === 'uuid')));
            }
            foreach (['client_id','shop_id','review_payload'] as $col) self::check($events[$col][2] === 'YES');
            self::check($events['review_payload'][0] === 'text');
            foreach (['client_id','task_id'] as $col) self::check($map['sales_intake_onboarding'][$col][4] === 'bigint unsigned'
                || $map['sales_intake_onboarding'][$col][4] === 'bigint(20) unsigned');
        }
        return hash('sha256', json_encode([$tables,$columns,$indexes], JSON_THROW_ON_ERROR));
    }
}
