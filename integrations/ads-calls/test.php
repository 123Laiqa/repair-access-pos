<?php
declare(strict_types=1);

namespace RepairAccess\CallerImport;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

if (PHP_SAPI !== "cli") exit(1);

// The reference remains private. Pin both files before loading any external PHP.
foreach ([
    'CallerImport.php' => 'bc440267661b9c690bb388ff0bad5ff3052c376ea5663dc653a10e800a351ec5',
    'DailyCallerImport.php' => 'bcfcc107de6e5f3ebbd3ec3a78f6fdac5476490640a56b7423357f4c63d273ba',
] as $file => $expected) {
    $path = ($argv[1] ?? '').'/'.$file;
    if (!is_file($path) || hash_file('sha256', $path) !== $expected) {
        throw new RuntimeException('Reviewed private reference required');
    }
}
require $path;
require __DIR__.'/ManualIntake.php';
require __DIR__.'/Coverage.php';

function check(bool $ok, string $label): void
{
    global $checks;
    ++$checks;
    if (!$ok) throw new RuntimeException($label);
}

final class Fixture implements Authority, DailyStore
{
    public ?string $actor = 'uploader';
    public ?Receipt $proof = null;
    public array $records = [];
    public array $done = [];
    public int $writes = 0;
    public array $ledger = [];

    public function __construct(public ?Scope $scope) {}
    public function current(DailyBinding $binding): ?Scope { return $this->scope; }
    public function operator(Scope $scope): ?string { return $this->actor; }
    public function receipt(string $uploadId): ?Receipt { return $this->proof; }
    public function claim(string $jobId, DailyBinding $binding, string $sourceId, string $digest, int $maxAttempts): string
    {
        return isset($this->done[$jobId]) ? 'completed' : 'claimed';
    }
    public function exactCalls(DailyBinding $binding, string $from, string $to): array
    {
        return $this->scope->exactCalls($this->records);
    }
    public function commit(string $jobId, DailyBinding $binding, ReportMetadata $report, array $ready, array $counts): array
    {
        foreach ($ready as $item) {
            $id = $item['resource_id'];
            if ($this->records[$id]['phone'] !== null) throw new RuntimeException('overwrite');
            $this->records[$id]['phone'] = $item['phone'];
            ++$this->writes;
        }
        $this->done[$jobId] = true;
        $this->ledger[] = ['scope'=>$this->scope, 'report'=>$report, 'revision'=>count($this->ledger)+1, 'counts'=>$counts];
        return ['committed'=>count($ready)];
    }
    public function finishNoChanges(string $jobId, DailyBinding $binding, ReportMetadata $report, array $counts): void
    {
        $this->done[$jobId] = true;
        $this->ledger[] = ['scope'=>$this->scope, 'report'=>$report, 'revision'=>count($this->ledger)+1, 'counts'=>$counts];
    }
    public function fail(string $jobId, string $reason, bool $retryable): void {}
    public function quarantine(DailyBinding $binding, string $sourceId, string $reason): void {}
    public function purgeExpired(DailyBinding $binding, DateTimeImmutable $at): void {}
}

function synthetic(string $value, string $cid): string
{
    $stream = fopen('php://memory', 'w+');
    fputcsv($stream, ['Start time','Duration (seconds)','Caller country code','Caller area code',
        'Caller phone number','Recording','Status','Call source','Call type','Campaign','Customer ID'], escape:'');
    fputcsv($stream, ['Dec 30, 2026, 9:00:00 AM',30,44,'',$value,'','','','','Synthetic',$cid], escape:'');
    rewind($stream);
    return stream_get_contents($stream);
}

$checks = 0;
$now = new DateTimeImmutable('2026-12-31 10:00 UTC');
$zone = new DateTimeZone('Europe/London');
$binding = new DailyBinding('tenant','branch','1112223333','v1','policy',$zone,true);
$scope = new Scope($binding,'shop','advertiser','report');
$store = new Fixture($scope);
$id = 'customers/'.$binding->cid.'/callViews/example';
$record = ['scope'=>$scope,'account_id'=>$binding->cid,'resource_id'=>$id,
    'start_epoch'=>strtotime('2026-12-30 09:00 UTC'),'duration'=>30,'phone'=>null];
$store->records[$id] = $record;
$run = function (string $bytes) use ($store,$binding,&$now): array {
    $intake = new ManualIntake($store, str_repeat('a',32), $bytes, $now);
    return (new DailyCallerImport($intake,$store))->run($binding,$now);
};
$approve = function (string $bytes, ?Scope $target=null, string $reviewer='reviewer',
                     string $day='2026-12-30', string $ttl='+2 days') use ($store,$scope,&$now): void {
    $store->proof = new Receipt($target ?? $scope,'uploader',$reviewer,$day,hash('sha256',$bytes),$now->modify($ttl));
};
// Generated reserved drama range only.
$number = fn(int $i) => sprintf('07700%06d',900000+$i);
$bytes = synthetic($number(1),$binding->cid);
check($run($bytes)['intake_failed'],'no receipt');
foreach (['tenant','branch','cid','version','policy','zone','shop','advertiser','report'] as $key) {
    $other = in_array($key,['shop','advertiser','report'],true) ? $binding : new DailyBinding(
        $key==='tenant'?'other':'tenant', $key==='branch'?'other':'branch',
        $key==='cid'?'9999999999':$binding->cid, $key==='version'?'v2':'v1',
        $key==='policy'?'other':'policy', $key==='zone'?new DateTimeZone('UTC'):$zone,true);
    $wrong = new Scope($other,$key==='shop'?'other':'shop',$key==='advertiser'?'other':'advertiser',
        $key==='report'?'other':'report');
    $approve($bytes,$wrong);
    check($run($bytes)['intake_failed'],$key);
}
$approve($bytes,reviewer:'uploader');
check($run($bytes)['intake_failed'],'self approval');
$approve($bytes,ttl:'-1 second');
check($run($bytes)['intake_failed'],'expired');
$approve($bytes,day:'2026-12-23');
check($run($bytes)['intake_failed'],'out of window');
$approve($bytes,day:'2026-12-29');
check($run($bytes)['quarantined']===1,'row date mismatch');
$approve($bytes);
$store->actor = null;
check($run($bytes)['intake_failed'],'restricted operator');
$store->actor = 'other';
check($run($bytes)['intake_failed'],'different operator');
$store->actor = 'uploader';
$store->scope = null;
check($run($bytes)['intake_failed'],'revoked');
$store->scope = $scope;
check($run($bytes.'!')['intake_failed'],'tampered');
$approve('https://example.invalid/');
check($run('https://example.invalid/')['quarantined']===1,'link only');
$bad = synthetic($number(1),'9999999999');
$approve($bad);
check($run($bad)['quarantined']===1,'row cid');
$approve($bytes);
foreach (['resource_id'=>'customers/9999999999/callViews/example','scope'=>$wrong,
          'duration'=>null,'start_epoch'=>null,'account_id'=>'9999999999'] as $field=>$value) {
    $store->records[$id][$field] = $value;
    check($run($bytes)['quarantined']===1,'invalid '.$field);
    $store->records[$id] = $record;
}
$second = $id.'2';
$store->records[$second] = ['resource_id'=>$second]+$record;
check($run($bytes)['unmatched_or_ambiguous']===1,'ambiguous');
unset($store->records[$second]);
foreach (['withheld','****'] as $value) {
    $missing = synthetic($value,$binding->cid);
    $approve($missing);
    check($run($missing)['missing_or_unusable']===1,'unavailable');
}
$summary = Coverage::summarize($scope,$now,$store->ledger);
check($summary['masked']===1 && $summary['withheld']===0,'latest verified revision only');
$prior = Coverage::summarize($scope,$now,array_slice($store->ledger,0,-1));
check($prior['withheld']===1 && $prior['masked']===0,'withheld separate');
check($summary['status']==='gaps' && count($summary['missing_days'])===6,'missing days');
check(Coverage::summarize($scope,$now,[])['status']==='pending','link only pending');
check($store->writes===0,'no unsafe writes');
$approve($bytes);
check($run($bytes)['skipped']===1,'same day replay');
$replayed = array_merge($store->ledger,array_reverse($store->ledger));
check(Coverage::summarize($scope,$now,$replayed)===$summary,'replay does not double count');
$now = $now->modify('+1 day');
$result = $run($bytes);
check($result['committed']===1 && $result['status']==='attention','late metadata and stale report');
check($result['window_from']==='2026-12-25' && $result['window_to']==='2026-12-31','rolling window');
check(!str_contains(json_encode($result),substr($number(1),2)),'redacted');
$restated = synthetic($number(2),$binding->cid);
$approve($restated);
check($run($restated)['stale_or_conflict']===1 && $store->writes===1,'restatement');
$summary = Coverage::summarize($scope,$now,$store->ledger);
check($summary['status']==='pending' && $summary['needs_review']===1,'stale and conflict');
check(Coverage::summarize($scope,$now->modify('+7 days'),$store->ledger)['latest_day']===null,'aged out');
try {
    Coverage::summarize($wrong,$now,$store->ledger);
    throw new RuntimeException('unexpected scope accepted');
} catch (\InvalidArgumentException $e) {
    check($e->getMessage()==='invalid_coverage','cross-scope ledger');
}
echo "PASS $checks adapter checks\n";
