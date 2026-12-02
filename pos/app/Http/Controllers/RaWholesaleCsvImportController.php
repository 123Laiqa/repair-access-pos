<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\QueryException;

/** Supplier-reported catalogue quantities only. Never updates POS stock. */
class RaWholesaleCsvImportController extends Controller
{
    private function shop(Request $request): int
    {
        $u = $request->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active' && !$u->trashed() && $u->ra_shop_id, 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status', 'approved')->exists(), 403);
        foreach (['ra_wholesale_products','ra_wholesale_supplier_applications','ra_wholesale_stock_revisions','ra_wholesale_csv_import_batches'] as $table) {
            abort_unless(Schema::hasTable($table), 503);
        }
        abort_unless(DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id', $shop)->where('status', 'approved')->exists(), 403);
        return $shop;
    }

    public function index(Request $request)
    {
        $shop = $this->shop($request);
        $batches = DB::table('ra_wholesale_csv_import_batches')->where('supplier_shop_id', $shop)->orderByDesc('id')->limit(20)->get();
        return view('ra.wholesale.w54-import', ['batches' => $batches, 'preview' => null, 'token' => null]);
    }

    public function preview(Request $request)
    {
        $shop = $this->shop($request);
        $input = $request->validate([
            'csv_text' => ['required','string','max:24000'],
            'reason' => ['required','string','min:8','max:220'],
        ]);
        $content = str_replace("\r\n", "\n", str_replace("\r", "\n", $input['csv_text']));
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $stream = fopen('php://temp','w+');
        fwrite($stream, $content); rewind($stream);
        $header = fgetcsv($stream);
        if ($header !== ['sku','expected_quantity','new_quantity']) {
            fclose($stream);
            return back()->withInput()->with('error', 'CSV header must be exactly: sku,expected_quantity,new_quantity');
        }
        $rows = []; $seen = []; $line = 1;
        while (($parts = fgetcsv($stream)) !== false) {
            $line++;
            if (count($parts) === 1 && trim((string)$parts[0]) === '') continue;
            if (count($parts) !== 3 || count($rows) >= 100) {
                fclose($stream);return back()->withInput()->with('error', 'Invalid CSV columns or more than 100 rows at line '.$line);
            }
            $sku = trim((string)$parts[0]);
            if ($sku === '' || strlen($sku) > 70 || isset($seen[$sku]) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $sku)) {
                fclose($stream);return back()->withInput()->with('error', 'Invalid or repeated SKU at line '.$line);
            }
            $numbers = [trim((string)$parts[1]),trim((string)$parts[2])];
            foreach ($numbers as $n) if (!preg_match('/^(0|[1-9][0-9]{0,6})$/D',$n) || (int)$n > 1000000) {
                fclose($stream);return back()->withInput()->with('error', 'Quantity must be a whole number 0–1000000 at line '.$line);
            }
            if ((int)$numbers[0] === (int)$numbers[1]) {
                fclose($stream);return back()->withInput()->with('error', 'Old and new quantities must differ at line '.$line);
            }
            $seen[$sku] = true;
            $rows[] = ['sku'=>$sku,'expected'=>(int)$numbers[0],'new'=>(int)$numbers[1]];
        }
        fclose($stream);
        if (!$rows) return back()->withInput()->with('error','CSV contains no change rows.');
        $products = DB::table('ra_wholesale_products')->where('ra_shop_id',$shop)->where('status','approved')->whereIn('sku',array_keys($seen))->get()->keyBy('sku');
        foreach ($rows as $row) {
            if (!isset($products[$row['sku']])) return back()->withInput()->with('error','SKU not in your approved supplier catalogue: '.$row['sku']);
            if ((int)$products[$row['sku']]->available_quantity !== $row['expected']) return back()->withInput()->with('error','Stale old quantity for '.$row['sku'].'. Refresh your quantities and preview again.');
        }
        // Encrypted, authenticated snapshot. No database writes during preview.
        $payload = ['shop'=>$shop,'user'=>(int)$request->user()->id,'iat'=>time(),'nonce'=>bin2hex(random_bytes(16)),'reason'=>$input['reason'],'rows'=>$rows];
        $token = Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR));
        $batches = DB::table('ra_wholesale_csv_import_batches')->where('supplier_shop_id',$shop)->orderByDesc('id')->limit(20)->get();
        return view('ra.wholesale.w54-import', ['batches'=>$batches,'preview'=>$rows,'token'=>$token]);
    }

    public function confirm(Request $request)
    {
        $shop = $this->shop($request);
        $d = $request->validate(['preview_token'=>['required','string','max:35000']]);
        try {$payload=json_decode(Crypt::decryptString($d['preview_token']),true,512,JSON_THROW_ON_ERROR);}catch (\Throwable $e){return redirect()->route('ra.wholesale.csv.index')->with('error','Preview token invalid or expired. Start a fresh preview.');}
        if (!is_array($payload) || ($payload['shop']??null)!==$shop || ($payload['user']??null)!==(int)$request->user()->id || !is_int($payload['iat']??null) || time()-$payload['iat']>900 || $payload['iat']>time()+30 || !is_array($payload['rows']??null) || count($payload['rows'])<1 || count($payload['rows'])>100 || !preg_match('/^[a-f0-9]{32}$/D',$payload['nonce']??'')) {
            return redirect()->route('ra.wholesale.csv.index')->with('error','Preview is invalid/expired or belongs to another session.');
        }
        $rows=$payload['rows'];$reason=(string)($payload['reason']??'');
        if (mb_strlen($reason)<8 || mb_strlen($reason)>220) return redirect()->route('ra.wholesale.csv.index')->with('error','Invalid reason.');
        $skus=[];
        foreach($rows as $row){
            if (!is_array($row)||!is_string($row['sku']??null)||!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,69}$/D',$row['sku'])||!is_int($row['expected']??null)||!is_int($row['new']??null)||$row['expected']<0||$row['expected']>1000000||$row['new']<0||$row['new']>1000000||$row['expected']===$row['new']||isset($skus[$row['sku']])) return redirect()->route('ra.wholesale.csv.index')->with('error','Malformed preview.');
            $skus[$row['sku']]=true;
        }
        try {
          $res=DB::transaction(function() use ($shop,$request,$payload,$rows,$reason,$skus){
            $tokenHash=hash('sha256',$payload['nonce']);
            if(DB::table('ra_wholesale_csv_import_batches')->where('token_hash',$tokenHash)->exists()) return 'replayed';
            $products=DB::table('ra_wholesale_products')->where('ra_shop_id',$shop)->where('status','approved')->whereIn('sku',array_keys($skus))->orderBy('id')->lockForUpdate()->get()->keyBy('sku');
            if($products->count()!==count($rows))return 'missing';
            foreach($rows as $row) if((int)$products[$row['sku']]->available_quantity!==$row['expected'])return 'stale';
            $batchId=DB::table('ra_wholesale_csv_import_batches')->insertGetId(['supplier_shop_id'=>$shop,'imported_by'=>$request->user()->id,'token_hash'=>$tokenHash,'row_count'=>count($rows),'reason'=>$reason,'created_at'=>now(),'updated_at'=>now()]);
            foreach ($rows as $row){
                $p=$products[$row['sku']];
                $affected=DB::table('ra_wholesale_products')->where('id',$p->id)->where('ra_shop_id',$shop)->where('status','approved')->where('available_quantity',$row['expected'])->update(['available_quantity'=>$row['new'],'updated_at'=>now()]);
                if($affected!==1)throw new \RuntimeException('A listing changed while applying the import. No rows were committed.');
                DB::table('ra_wholesale_stock_revisions')->insert(['product_id'=>$p->id,'supplier_shop_id'=>$shop,'changed_by'=>$request->user()->id,'previous_quantity'=>$row['expected'],'new_quantity'=>$row['new'],'reason'=>'CSV batch #'.$batchId.': '.$reason,'created_at'=>now(),'updated_at'=>now()]);
            }
            return 'ok';
          }, 3);
        } catch (QueryException $e) {
          if (in_array((string)$e->getCode(),['23000','23505','19'],true)) $res='replayed'; else throw $e;
        }
        catch (\RuntimeException $e){$res='stale';}
        $msg=match($res){'ok'=>'All supplier-reported quantities updated and W42 audit entries saved. NO POS inventory or stock reservation changed.','replayed'=>'This CSV preview was already submitted. Nothing was changed.','missing'=>'An approved product is missing. No rows updated.',default=>'One or more quantities changed. No rows updated. Preview a fresh CSV.'};
        return redirect()->route('ra.wholesale.csv.index')->with($res==='ok'?'success':'error',$msg);
    }
}
