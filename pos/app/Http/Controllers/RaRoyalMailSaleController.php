<?php
namespace App\Http\Controllers;

use App\Services\{RaRetailDocuments, RaRoyalMailPurchase};
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule, ValidationException};

final class RaRoyalMailSaleController extends RaOperationsController
{
    private function sales(Request $request, int $id)
    {
        $branches=$this->branches($request, ['owner','manager']);
        return DB::table('ra_sales')->where('ra_shop_id',$request->user()->ra_shop_id)
            ->whereIn('ra_branch_id',$branches->pluck('id'))->where('id',$id);
    }

    private function shipments(int $id)
    {
        return DB::table('ra_royal_mail_sale_shipments')->where('ra_sale_id',$id);
    }

    private function services(?object $connection): array
    {
        $result=[];
        foreach (json_decode($connection->services??'[]',true,512,JSON_THROW_ON_ERROR) as $service) {
            $result[hash('sha256',$service['account']."\0".$service['code'])]=$service;
        }
        return $result;
    }

    private function key(?object $connection): string
    {
        if (!$connection) throw ValidationException::withMessages(['connection'=>'Ask the shop owner to connect Royal Mail in Manage Features.']);
        try { return Crypt::decryptString($connection->encrypted_key); }
        catch (DecryptException) { throw ValidationException::withMessages(['connection'=>'The owner must reconnect the shop’s Royal Mail account.']); }
    }

    public function show(Request $request, int $id)
    {
        $sale=$this->sales($request,$id)->first();
        abort_unless($sale,404);
        $shipment=$this->shipments($id)->first();
        $connection=DB::table('ra_royal_mail_connections')->where('ra_shop_id',$sale->ra_shop_id)->first(['services']);
        $services=$this->services($connection);
        return response()->view('ra.operations.royal_mail_sale',compact('sale','shipment','services'))->header('Cache-Control','private, no-store');
    }

    public function submit(Request $request, int $id, RaRoyalMailPurchase $client)
    {
        $sales=$this->sales($request,$id);
        abort_unless($sales->exists(),404);
        $input=$request->validate([
            'recipient'=>'required|string|max:210', 'address_line1'=>'required|string|max:100',
            'address_line2'=>'nullable|string|max:100','city'=>'required|string|max:100',
            'postcode'=>['required','string','regex:/^(?!BT|GY|JE|IM|BF)(?:GIR\s?0AA|[A-Z]{1,2}\d[A-Z0-9]?\s?\d[A-Z]{2})$/iD'],
            'weight'=>'required|integer|min:1|max:30000', 'format'=>['required',Rule::in(['largeLetter','smallParcel','mediumParcel','parcel'])],
            'service'=>'required|string|size:64', 'confirmed'=>'accepted',
        ],['postcode.regex'=>'Enter a postal address in England, Scotland or Wales for this service.']);
        $input['postcode']=strtoupper(preg_replace('/\s+/','', $input['postcode']));
        $input['postcode']=substr($input['postcode'],0,-3).' '.substr($input['postcode'],-3);
        $dispatch=DB::transaction(function () use ($sales,$id,$input,$request) {
            $sale=$sales->lockForUpdate()->first();
            abort_unless($sale,404);
            $ship=$this->shipments($id)->lockForUpdate()->first();
            if ($ship && $ship->status!=='rejected') return null;
            abort_unless($sale->status==='completed' && $sale->created_at && (int)$sale->total_pence<=99999900,409,'This sale is unavailable for postal export.');
            abort_if(DB::table('ra_sale_returns')->where('ra_sale_id',$id)->exists(),409,'Review the return on this sale before arranging postage.');
            $document=app(RaRetailDocuments::class)->saleForDisplay($sale->ra_shop_id,$id);
            abort_unless(!empty($document['lines']),409,'The sale has no items to dispatch.');
            $connection=DB::table('ra_royal_mail_connections')->where('ra_shop_id',$sale->ra_shop_id)->first();
            $key=$this->key($connection);
            $service=$this->services($connection)[$input['service']]??null;
            if (!$service) throw ValidationException::withMessages(['service'=>'Choose one of the currently connected shop’s services.']);
            $reference=$ship->reference??('RA-'.Str::ulid());
            $values=['status'=>'sending','account'=>$service['account'],'service_code'=>$service['code'],
                'submitted_by'=>$request->user()->id,'last_issue'=>null,'updated_at'=>now()];
            if ($ship) $this->shipments($id)->update($values);
            else DB::table('ra_royal_mail_sale_shipments')->insert($values+['ra_sale_id'=>$id,'reference'=>$reference,'created_at'=>now()]);
            return [$key,$reference,$sale,$service,$document['totals']];
        },3);
        if ($dispatch) {
            [$key,$ref,$sale,$service,$totals]=$dispatch;
            $result=$client->export($key,$ref,$sale,$input,$service,$totals);
            $this->shipments($id)->where('status','sending')->update($result+['updated_at'=>now()]);
        }
        return to_route('ra.royal-mail.sale',$id);
    }

    public function refresh(Request $request, int $id, RaRoyalMailPurchase $client)
    {
        $sale=$this->sales($request,$id)->first();
        abort_unless($sale,404);
        $shipment=$this->shipments($id)->first();
        abort_unless($shipment && $shipment->status!=='rejected',409,'Submit an order first.');
        $connection=DB::table('ra_royal_mail_connections')->where('ra_shop_id',$sale->ra_shop_id)->first();
        $result=$client->lookup($this->key($connection),$shipment);
        $this->shipments($id)->where('status',$shipment->status)->update($result+['updated_at'=>now()]);
        return to_route('ra.royal-mail.sale',$id);
    }
    public function label(Request $request, int $id, RaRoyalMailPurchase $client)
    {
        $sale = $this->sales($request, $id)->first();
        abort_unless($sale, 404);
        $shipment = $this->shipments($id)->first();
        abort_unless($shipment && $shipment->status === 'exported' && $shipment->provider_order_id, 409, 'Check the registered Royal Mail order first.');
        $connection = DB::table('ra_royal_mail_connections')->where('ra_shop_id', $sale->ra_shop_id)->first();
        try {
            $bytes = $client->label($this->key($connection), $shipment);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) throw $e;
            return to_route('ra.royal-mail.sale', $id)->withErrors($e->errors());
        }
        return response($bytes, 200, ['Content-Type'=>'application/pdf', 'Content-Disposition'=>'attachment; filename="royal-mail-sale-'.$id.'.pdf"',
            'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff']);
    }

}
