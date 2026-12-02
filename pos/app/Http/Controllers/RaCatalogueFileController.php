<?php

namespace App\Http\Controllers;

use App\Services\RaRetailProductSheet;
use App\Services\RaRetailRateSheet;
use App\Support\RaSpreadsheetFormActions;
use App\Support\RaStockSpreadsheet;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RaCatalogueFileController extends RaOperationsController
{
    use RaSpreadsheetFormActions;

    private const ROLES = ['owner','manager'];
    private const SECTIONS = [
        'buy'=>['Buy From Us','ra.retail.index'],
        'accessories'=>['Accessories','ra.accessory.manage'],
        'repair'=>['Repair Services','ra.catalog2.repairs'],
        'trade'=>['Sell To Us','ra.sell.index'],
    ];

    protected function fileIndexUrl(Request $request): string
    {
        return route('ra.catalog-files.index', $request->route('kind'));
    }

    private function adapter(string $kind): RaRetailProductSheet|RaRetailRateSheet
    {
        abort_unless(isset(self::SECTIONS[$kind]),404);
        return app(in_array($kind,['buy','accessories'],true) ? RaRetailProductSheet::class : RaRetailRateSheet::class);
    }

    private function page(string $kind, array $data = [])
    {
        return view('ra.catalog-files.index', $data + ['kind'=>$kind,'label'=>self::SECTIONS[$kind][0],
            'backRoute'=>self::SECTIONS[$kind][1],'step'=>'start']);
    }

    public function index(Request $request, string $kind)
    {
        $this->member($request, self::ROLES);
        return $this->page($kind);
    }

    public function template(Request $request, string $kind, RaStockSpreadsheet $sheet)
    {
        $this->member($request,self::ROLES);
        return $sheet->download('csv',$kind.'-catalogue-template',[$this->adapter($kind)->headings($kind)]);
    }

    public function download(Request $request, string $kind, RaStockSpreadsheet $sheet)
    {
        $shop=$this->member($request,self::ROLES);
        $adapter=$this->adapter($kind);
        $headings=$adapter->headings($kind);
        return $sheet->streamCsv($kind.'-catalogue',function ($write) use ($shop,$kind,$adapter,$headings) {
            $write($headings);
            foreach ($adapter->rows($kind,$shop) as $record) {
                $write(array_map(fn($field)=>$record[$field] ?? '',$headings));
            }
        });
    }

    private function seal(Request $request,int $shop,string $kind,string $stage,array $data): string
    {
        $json=json_encode([
            'purpose'=>'retail-catalogue-csv','shop'=>$shop,'actor'=>(int)$request->user()->id,
            'kind'=>$kind,'stage'=>$stage,'expires'=>now()->addMinutes(30)->timestamp,'data'=>$data,
        ],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $token=Crypt::encryptString(gzencode($json, 3));
        if (strlen($token)>1800000) {
            throw ValidationException::withMessages(['file'=>'This preview contains too much data. Split the CSV into smaller files.']);
        }
        return $token;
    }

    private function unseal(Request $request,int $shop,string $kind,string $stage): array
    {
        $request->validate(['token'=>'required|string|max:1800000']);
        try {
            $payload=Crypt::decryptString($request->input('token'));
            // Continue to accept previews created before compression was enabled.
            $json=str_starts_with($payload, "\x1f\x8b") ? gzdecode($payload, 4000000) : $payload;
            $p=json_decode((string)$json,true,512,JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException $e) {
            throw ValidationException::withMessages(['token'=>'This preview could not be read. Upload the CSV again.']);
        }
        abort_unless(($p['purpose'] ?? null)==='retail-catalogue-csv' && ($p['shop'] ?? null)===$shop
            && ($p['actor'] ?? null)===(int)$request->user()->id && ($p['stage'] ?? null)===$stage && ($p['kind'] ?? null)===$kind,403);
        if ($p['expires'] <= now()->timestamp) {
            throw ValidationException::withMessages(['token'=>'This preview expired. Upload the CSV again.']);
        }
        return $p['data'];
    }

    public function columns(Request $request,string $kind,RaStockSpreadsheet $sheet)
    {
        $shop=$this->member($request,self::ROLES);
        $request->validate(['file'=>'required|file|max:2048']);
        $file=$request->file('file');
        if (strtolower($file->getClientOriginalExtension())!=='csv') {
            throw ValidationException::withMessages(['file'=>'Choose a UTF-8 CSV file.']);
        }
        $lines=$sheet->read($file,4096);
        $columns=array_shift($lines);
        $fields=$this->adapter($kind)->headings($kind);
        $normalised=array_map(fn($s)=>str_replace(' ','_',strtolower(trim($s))),$columns);
        $map=[];
        foreach ($fields as $field) {
            $matches=array_keys($normalised,$field,true);
            if (count($matches)===1) $map[$field]=$matches[0];
        }
        if ($kind==='trade' && !in_array('condition',$normalised,true)) {
            $legacy=array_keys($normalised,'grade',true);
            if (count($legacy)===1) $map['condition']=$legacy[0];
        }
        return $this->page($kind,['step'=>'columns','columns'=>$columns,'fields'=>$fields,'map'=>$map,
            'token'=>$this->seal($request,$shop,$kind,'columns',['columns'=>$columns,'rows'=>$lines])]);
    }

    public function preview(Request $request,string $kind)
    {
        $shop=$this->member($request,self::ROLES);
        $data=$this->unseal($request,$shop,$kind,'columns');
        $adapter=$this->adapter($kind);
        $fields=$adapter->headings($kind);
        $last=count($data['columns'])-1;
        $allowed=$kind==='trade' ? [...$fields,'grade'] : $fields;
        $request->validate(['map'=>['required','array:'.implode(',',$allowed)],'map.*'=>"nullable|integer|min:0|max:$last"]);
        $map=array_filter($request->input('map'),fn($col)=>$col!==null && $col!=='');
        $legacyGrade=null;
        if ($kind==='trade') {
            $headers=array_map(fn($s)=>strtolower(trim($s)), $data['columns']);
            $old=array_keys($headers,'grade',true);
            if (count($old)>1) throw ValidationException::withMessages(['map'=>'Keep one grade column in an older Sell To Us file, or download the current template.']);
            $legacyGrade=$map['grade'] ?? ($old[0] ?? null);
            unset($map['grade']);
            if ($legacyGrade!==null && !in_array('condition',$headers,true)) $map['condition']??=$legacyGrade;
            if ($old && in_array('condition',$headers,true) && (!isset($map['condition']) || (int)$map['condition']===(int)$old[0]))
                throw ValidationException::withMessages(['map'=>'Match Condition to the condition column in this older file. To use a different condition, use the current template.']);
        }
        if (!$map || count(array_unique($map))!==count($map)) {
            throw ValidationException::withMessages(['map'=>'Match at least one column and choose a different CSV column for each field.']);
        }
        $rows=[]; $issues=[]; $keys=[]; $commands=[];
        foreach ($data['rows'] as $i=>$line) {
            if (!array_filter($line,fn($v)=>trim($v)!=='')) continue;
            $number=$i+2;
            $raw=[];
            foreach ($fields as $field) $raw[$field]=isset($map[$field]) ? ($line[$map[$field]] ?? '') : '';
            if ($legacyGrade!==null) $raw['grade']=$line[$legacyGrade] ?? '';
            try {
                $item=$adapter->preview($kind,$shop,$raw);
                if (isset($keys[$item['key']])) {
                    throw ValidationException::withMessages(['row'=>'This repeats row '.$keys[$item['key']].'. Keep one row per catalogue entry.']);
                }
                $keys[$item['key']]=$number;
                $rows[]=['line'=>$number,'label'=>$item['label'],'action'=>$item['action']];
                $commands[]=['line'=>$number,'row'=>$raw,'expected'=>$item['fingerprint']];
            } catch (ValidationException $error) {
                $issues[]=['line'=>$number,'reason'=>implode(' ',array_unique(collect($error->errors())->flatten()->all()))];
            }
        }
        if (!$rows && !$issues) $issues[]=['line'=>2,'reason'=>'Add at least one data row.'];
        $applyToken=$issues ? null : $this->seal($request,$shop,$kind,'apply',['batch'=>(string)Str::uuid(),'commands'=>$commands]);
        return $this->page($kind,['step'=>'preview','rows'=>$rows,'issues'=>$issues,'token'=>$applyToken,
            'mappingToken'=>$request->input('token'),'columns'=>$data['columns'],'fields'=>$fields,'map'=>$map]);
    }

    public function apply(Request $request,string $kind)
    {
        $shop=$this->member($request,self::ROLES);
        $data=$this->unseal($request,$shop,$kind,'apply');
        $adapter=$this->adapter($kind);
        $actor=(int)$request->user()->id;
        $action='catalogue_csv.'.$data['batch'];
        $applied=DB::transaction(function () use ($data,$actor,$shop,$kind,$adapter,$action) {
            DB::table('ra_shops')->where('id',$shop)->where('status','approved')->lockForUpdate()->sole();
            if (DB::table('ra_audit_logs')->where(['ra_shop_id'=>$shop,'actor_id'=>$actor,'action'=>$action])->lockForUpdate()->first()) return false;
            foreach ($data['commands'] as $command) {
                try {
                    $adapter->write($kind,$shop,$command['row'],$command['expected']);
                } catch (ValidationException $error) {
                    throw ValidationException::withMessages(['file'=>'Row '.$command['line'].'. '.implode(' ',collect($error->errors())->flatten()->all()).' Upload a fresh CSV to review the changes.']);
                }
            }
            DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$actor,'action'=>$action,
                'details'=>json_encode(['section'=>$kind,'rows'=>count($data['commands'])],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
            return true;
        },3);
        $message=$applied ? 'Catalogue CSV applied. '.count($data['commands']).' rows reviewed.' : 'This CSV preview was already applied.';
        return redirect()->route('ra.catalog-files.index',$kind)->with('message',$message);
    }
}
