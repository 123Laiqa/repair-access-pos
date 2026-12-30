<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** UK-local collection preference windows reserve real internal capacity, not exact appointments. */
final class RaCollectionWindows
{
    public const DEFAULTS = [
        ['id'=>'morning','label'=>'Morning','start'=>'09:00','end'=>'11:59'],
        ['id'=>'afternoon','label'=>'Afternoon','start'=>'12:00','end'=>'16:59'],
        ['id'=>'evening','label'=>'Evening','start'=>'17:00','end'=>'23:59'],
    ];
    public function __construct(private RaWebsiteSettings $site) {}
    public static function settingsEnabled(int $shop): bool
    {
        return (bool)config('ra_postcode.collection_windows_enabled')
            && (in_array($shop, RaCollectionRollout::pairs(), true)
                || (RaQuickModels::checkoutShop($shop) && in_array($shop,array_column(RaQuickModels::targets((string)config('ra_quick_models.targets','')),0),true)))
            && Schema::hasColumn('ra_shops','collection_windows');
    }
    public static function enabled(int $shop): bool
    {
        if (!config('ra_postcode.collection_windows_enabled')
            || !(RaCollectionOnlinePay::required($shop) || RaQuickModels::eligible($shop)) || !RaLocalPostcodeLookup::enabledFor($shop)) return false;
        abort_unless(Schema::hasColumn('ra_shops','collection_windows'),503,'Collection time settings are unavailable.');
        return true;
    }
    public function configured(int $shop): array
    {
        $value=DB::table('ra_shops')->where('id',$shop)->value('collection_windows');
        return $value===null?self::DEFAULTS:json_decode($value,true,512,JSON_THROW_ON_ERROR);
    }
    private static function reject(string $message,string $field='collection_windows'): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }
    public function save(int $shop,array $rows,?int $actor=null): void
    {
        abort_unless(self::settingsEnabled($shop),403);
        DB::transaction(function()use($shop,$rows,$actor){
            DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first(['id']);
            $existing=array_column($this->configured($shop),'id');
            if(count($rows)>12) self::reject('Add no more than 12 collection windows.');
            $clean=[];$labels=[];$ids=[];
            foreach($rows as $row){
                if(!is_array($row)) self::reject('Enter a name, start and end for each window.');
                foreach(['id','label','start','end'] as $k) if(isset($row[$k])&&!is_string($row[$k])) self::reject('Enter a name, start and end for each window.');
                $id=trim($row['id']??'');$label=trim($row['label']??'');$start=trim($row['start']??'');$end=trim($row['end']??'');
                if($label===''&&$start===''&&$end==='') continue;
                if($label===''||mb_strlen($label)>60||preg_match('/[<>\x00-\x1f]/u',$label)) self::reject('Use a plain window name of 1–60 characters.');
                $lower=mb_strtolower($label);
                if(isset($labels[$lower])) self::reject('Use a different name for each window.');
                if(!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$start)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$end)||$start>=$end)
                    self::reject('Start and end must be same-day UK times, with the end after the start.');
                if($id!==''&&!in_array($id,$existing,true)) self::reject('These settings have changed. Reload and try again.');
                $id=$id!==''?$id:'w-'.Str::lower(Str::random(20));
                if(isset($ids[$id])) self::reject('Each window must be unique.');
                $ids[$id]=true;$labels[$lower]=true;
                $clean[]=compact('id','label','start','end');
            }
            if(!$clean) self::reject('Add at least one collection window.');
            usort($clean,fn($a,$b)=>strcmp($a['start'],$b['start']));
            for($i=1;$i<count($clean);$i++) if($clean[$i]['start']<=$clean[$i-1]['end']) self::reject('Collection windows must not overlap.');
            DB::table('ra_shops')->where('id',$shop)->update(['collection_windows'=>json_encode($clean,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
            DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$actor,'action'=>'website.collection_windows_saved','details'=>json_encode(['windows'=>$clean],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
        });
    }
    private static function mins(string $t): int {return (int)substr($t,0,2)*60+(int)substr($t,3,2);}
    private function plan(int $shop,int $branch): array
    {
        $b=$this->site->branch($shop,$branch);$windows=$this->configured($shop);$hours=$this->site->hours($branch);
        $version=hash('sha256',json_encode([$shop,$branch,$windows,$hours,(int)$b->slot_minutes,(bool)$b->hours_structured],JSON_THROW_ON_ERROR));
        return compact('b','windows','hours','version');
    }
    private function day(array $plan,int $shop,int $branch,string $date): array
    {
        $b=$plan['b'];
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$date,new \DateTimeZone('Europe/London'));
        if(!$d||$d->format('Y-m-d')!==$date) self::reject('Choose a valid collection date.','visit');
        $h=$plan['hours'][(int)$d->format('N')];
        if(!$b->is_active||!$b->hours_structured||$h['closed']||!$h['opens']||!$h['closes']) return [];
        if(\App\Services\Website\RaAppointments::closedOn($shop,$branch,$date)) return [];
        $slots=$this->site->slots($shop,$branch,$date);$out=[];
        foreach($plan['windows'] as $w){
            $start=max($w['start'],substr($h['opens'],0,5));$end=min($w['end'],substr($h['closes'],0,5));
            if($start>=$end) continue;
            $candidate=null;
            foreach($slots as $s) if($s['available']&&$s['time']>=$start&&self::mins($s['time'])+(int)$b->slot_minutes<=self::mins($end)+1){$candidate=$s['time'];break;}
            $out[]=['id'=>$w['id'],'label'=>$w['label'],'start'=>$start,'end'=>$end,'available'=>$candidate!==null,'slot'=>$candidate];
        }
        return $out;
    }
    public function publicDays(int $shop,int $branch,string $from,int $days=7): array
    {
        abort_unless(self::enabled($shop),403);
        $plan=$this->plan($shop,$branch);$date=\DateTimeImmutable::createFromFormat('!Y-m-d',$from,new \DateTimeZone('Europe/London'));
        if(!$date||$date->format('Y-m-d')!==$from) self::reject('Choose a valid collection date.','from');
        $out=[];
        for($i=0;$i<$days;$i++,$date=$date->modify('+1 day')){
            $d=$date->format('Y-m-d');
            $out[$d]=array_map(function($w){unset($w['slot']);return $w;},$this->day($plan,$shop,$branch,$d));
        }
        return ['version'=>$plan['version'],'days'=>$out];
    }
    public function claim(int $shop,int $branch,string $date,string $id,?string $version): array
    {
        abort_unless(self::enabled($shop),403);
        DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first(['id']);
        $b=DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$branch)->whereNull('deleted_at')->lockForUpdate()->first();
        if(!$b||!$b->is_active||!$b->hours_structured) self::reject('Collection time is unavailable.','visit');
        $main=$this->site->mainBranchId($shop)??\App\Support\StorefrontTenant::branch();
        if((int)$main!==$branch) self::reject('The collection branch has changed. Choose a collection time again.','visit');
        $plan=$this->plan($shop,$branch);
        if(!$version||!hash_equals($plan['version'],$version)) self::reject('Collection time windows have changed. Please choose your collection time again.','visit');
        foreach($this->day($plan,$shop,$branch,$date) as $w){
            if($w['id']!==$id||!$w['available']) continue;
            $slot=$this->site->claimVisit($shop,$branch,$date.' '.$w['slot']);unset($w['slot'],$w['available']);
            return ['slot'=>$slot,'snapshot'=>$w+['date'=>$date,'timezone'=>'Europe/London','version'=>$version]];
        }
        self::reject('That collection time window is no longer available. Choose another.','visit');
    }
}
