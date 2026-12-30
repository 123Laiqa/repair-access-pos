<?php
namespace App\Http\Controllers;
use App\Services\StorefrontRequests as Store;
use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
class StorefrontInboxController extends Controller
{
    private function scope(Request $request) {
        return Store::visibleTo($request->user());
    }
    private function orderAlertsAllowed(Request $request): bool
    {
        return Schema::hasTable('ra_storefront_order_reads')
            && RaShopFeatures::allows((int) $request->user()->ra_shop_id, 'website-order-alerts');
    }

    private function unreadOrders(Request $request)
    {
        return $this->scope($request)->where('kind', 'buy')->where('status', 'pending')
            ->whereRaw('NOT EXISTS (
                SELECT 1 FROM ra_storefront_order_reads AS marker
                WHERE marker.ra_shop_id = ra_storefront_requests.ra_shop_id
                  AND marker.request_id = ra_storefront_requests.id
                  AND marker.user_id = ?
            )', [$request->user()->id]);
    }

    public function orderAlerts(Request $request)
    {
        $query = $this->unreadOrders($request);
        $audience = $request->header('X-Order-Alert-Audience');
        $expectedAudience = $request->user()->ra_shop_id.'-'.$request->user()->id;
        abort_if($audience !== null && $audience !== $expectedAudience, 409);
        abort_unless($this->orderAlertsAllowed($request), 403);
        abort_unless(Schema::hasTable('ra_storefront_requests'), 503);
        $summary = $query->selectRaw('COUNT(*) AS unread, MAX(id) AS latest')->first();
        return response()->json(['unread' => (int) $summary->unread, 'latest' => (int) $summary->latest])
            ->header('Cache-Control', 'private, no-store');
    }

    public function markOrderRead(Request $request, int $id)
    {
        $query = $this->scope($request);
        abort_unless($this->orderAlertsAllowed($request), 403);
        $order = $query->where('kind', 'buy')->where('status', 'pending')->where('id', $id)->first(['id', 'ra_shop_id']);
        abort_unless($order, 404);
        DB::table('ra_storefront_order_reads')->insertOrIgnore([
            'ra_shop_id' => $order->ra_shop_id, 'user_id' => $request->user()->id,
            'request_id' => $order->id, 'read_at' => now(),
        ]);
        return back()->with('status', 'Website order marked as read.');
    }

    public function index(Request $request) {
        $query = $this->scope($request);
        $alertsReady = $this->orderAlertsAllowed($request);
        $onlyUnread = $request->boolean('unread');
        if ($onlyUnread) {
            abort_unless($alertsReady, 403);
            $query = $this->unreadOrders($request);
        }
        $rows = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(25)->withQueryString();
        $unreadIds = collect();
        if ($alertsReady && $rows->isNotEmpty()) {
            $unreadIds = $this->unreadOrders($request)->whereIn('id', $rows->pluck('id'))->pluck('id')->flip();
        }
        $ids=$rows->getCollection()->where('kind','buy')->where('status','pending')->flatMap(
            fn($row)=>array_column(json_decode($row->details,true)['items']??[], 'product_id')
        )->unique();
        $serialized=DB::table('ra_products')->where('ra_shop_id',$request->user()->ra_shop_id)
            ->whereIn('id',$ids)->where('serialized',true)->pluck('id')->flip();
        $samples=$onlyUnread ? collect() : \App\Services\RaTestSamples::forStaff($request->user());
        $bankIds=\App\Services\RaExchangePayouts::ready() ? DB::table(\App\Services\RaExchangePayouts::TABLE)
            ->where('ra_shop_id',$request->user()->ra_shop_id)->whereIn('request_id',$rows->pluck('id'))->pluck('request_id')->flip() : collect();
        return view('ra.storefront-inbox',compact('samples','rows','serialized','alertsReady','onlyUnread','unreadIds','bankIds'));
    }
    public function update(Request $request,int $id) {
        $action=$request->validate(['decision'=>['required',Rule::in(['cancelled','at_counter','retry_email','complete_collection','confirm_inspection','settle_exchange','verify_exchange','show_bank_details'])]])['decision'];
        $r=$this->scope($request)->where('id',$id)->first();abort_unless($r,404);
        if ($action==='complete_collection') return $this->collect($request,$id);
        abort_if($request->user()->ra_role==='cashier',403);
        $exchangeActions = ['confirm_inspection','settle_exchange','verify_exchange','show_bank_details'];
        abort_if(in_array($action,$exchangeActions,true) && $r->kind !== 'exchange',422);
        if ($r->kind === 'exchange') {
            abort_unless(in_array($request->user()->ra_role,['owner','manager'],true),403);
            abort_unless(in_array($action,[...$exchangeActions,'cancelled'],true),422);
            if ($action === 'show_bank_details') {
                // A page of its own: not in the POS frame Eva can open, never stored by the browser, never flashed to the session.
                $bank = \App\Services\RaExchangePayouts::open($r,(int)$request->user()->id);
                if (!$bank) throw ValidationException::withMessages(['exchange'=>'There are no bank details to show for this exchange. Ask the customer how to pay them.']);
                return response()->view('ra.storefront-payout',['row'=>$r,'bank'=>$bank,'pence'=>-(int)json_decode($r->details,true)['net_pence']])
                    ->header('Cache-Control','private, no-store')->header('X-Frame-Options','DENY')->header('Referrer-Policy','same-origin')
                    ->header('Content-Security-Policy',"default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
            }
            if ($action === 'verify_exchange') {
                app(\App\Services\RaExchangeCheckout::class)->reconcile((int)$r->ra_shop_id,$r->reference);
                return back()->with('status','Exchange payment status checked. Review the current state before handover.');
            }
            // Never call Stripe under a transaction lock. Require a fresh check before handing over a paid order.
            $rechecked = $action === 'settle_exchange' && $r->status === 'payment_verified';
            if ($rechecked) app(\App\Services\RaExchangeCheckout::class)->reconcile((int)$r->ra_shop_id,$r->reference,true);
            $sale = DB::transaction(function () use ($request,$id,$action,$rechecked,$r) {
                $locked = $this->scope($request)->where('id',$id)->where('kind','exchange')->lockForUpdate()->first();
                abort_unless($locked,404);
                if ($action === 'settle_exchange' && $locked->status === 'payment_verified') {
                    abort_unless($rechecked && $locked->details === $r->details,409);
                }
                if ($action === 'settle_exchange') return \App\Services\RaExchangePosting::post($request,$locked);
                if ($action === 'confirm_inspection') {
                    $input = $request->validate(['serial'=>'required|string|max:120','id_checked'=>'accepted',
                        'agreed_price'=>['nullable','regex:/^\d{1,6}(\.\d{1,2})?$/D'],'receive_by'=>'nullable|in:cash,bank,credit'],
                        ['agreed_price.regex'=>'Enter the agreed price in pounds, for example 75 or 75.50.']);
                    $agreed = ($input['agreed_price'] ?? '') === '' ? null : (int)round((float)$input['agreed_price'] * 100);
                    if ($agreed !== null && $agreed !== (int)json_decode($locked->details,true)['trade_pence']) {
                        $request->validate(['price_agreed'=>'accepted'],['price_agreed.accepted'=>'Tick that the customer agreed the new price.']);
                    }
                    \App\Services\RaPilotExchange::inspect($locked,$request->user()->id,$input['serial'],$agreed,$input['receive_by'] ?? null);
                } else {
                    \App\Services\RaPilotExchange::cancel($locked,$request->user()->id);
                }
                return null;
            },3);
            return $sale ? redirect()->route('ra.sales.show',$sale) : back()->with('status','Exchange reviewed.');
        }
        if($action==='retry_email') Store::email($r,true);
        else DB::transaction(function()use($request,$id,$action){
            $r=$this->scope($request)->where('id',$id)->lockForUpdate()->first();abort_unless($r,404);
            Store::review($r,$action,$request->user()->id);
        },3);
        return back()->with('status','Website request updated.');
    }

    private function collect(Request $request, int $id)
    {
        abort_unless(in_array($request->user()->ra_role,['owner','manager','cashier'],true),403);
        $payment = $request->validate([
            'payment_received'=>'accepted','checkout_token'=>'prohibited','customer_id'=>'prohibited',
            'branch_id'=>'prohibited','items'=>'prohibited','total'=>'prohibited',
            'tenders'=>'prohibited','allow_balance_due'=>'prohibited',
            'payment_method'=>['required',Rule::in(['cash','card_recorded','bank_transfer_recorded'])],
            'tendered'=>'nullable|regex:/^\d{1,8}(\.\d{1,2})?$/', 'serials'=>'nullable|array','serials.*'=>'nullable|string|max:120',
        ]);

        return DB::transaction(function () use ($request,$id,$payment) {
            $row=$this->scope($request)->where('id',$id)->where('kind','buy')
                ->lockForUpdate()->first();
            abort_unless($row,404);
            $details=json_decode($row->details,true,512,JSON_THROW_ON_ERROR);
            // Paid online on the website (Stripe): no money is taken at the counter; the sale is recorded as card paid.
            if (($details['online_payment']['status']??null)==='paid') { $payment['payment_method']='card_recorded'; $payment['tendered']=null; }
            $delivery=($details['method']??'store')==='delivery';
            if ($delivery && $row->status==='pending') {
                $request->validate(['tracking'=>'required|string|max:150']);
                if (!in_array($payment['payment_method'],['card_recorded','bank_transfer_recorded'],true)) throw ValidationException::withMessages(['payment_method'=>'Choose card or bank transfer for a delivery order.']);
                $details['tracking_reference']=$request->input('tracking');
            }
            if (in_array($row->status,['collected','dispatched'],true) && isset($details['collection_sale_id'])) {
                $sale=DB::table('ra_sales')->where('id',$details['collection_sale_id'])
                    ->where('ra_shop_id',$row->ra_shop_id)->where('ra_branch_id',$row->ra_branch_id)->first();
                abort_unless($sale,409,'The original receipt could not be verified.');
                return redirect()->route('ra.sales.show',$sale->id)->with('message','Collection already completed. This is its original receipt.');
            }
            if ($row->status!=='pending') throw ValidationException::withMessages(['decision'=>'This request has already been reviewed.']);
            $lines=collect($details['items']??[])->sortBy('product_id')->values();
            $ids=$lines->pluck('product_id');
            if (!$lines->count() || $ids->unique()->count()!==$ids->count() || $lines->count()>30) {
                throw ValidationException::withMessages(['items'=>'The stored order lines could not be verified.']);
            }
            $products=DB::table('ra_products')->where('ra_shop_id',$row->ra_shop_id)->whereIn('id',$ids)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $prices=[]; $items=[]; $total=0;
            foreach ($lines as $line) {
                $product=$products->get($line['product_id']);
                if (!$product || !is_int($line['qty']) || $line['qty']<1 || $line['qty']>5
                    || !is_int($line['unit_pence']) || $line['unit_pence']<0) {
                    throw ValidationException::withMessages(['items'=>'The stored collection details could not be verified.']);
                }
                if ($product->serialized && $line['qty']!==1) {
                    throw ValidationException::withMessages(['items'=>'Each tracked product needs one serial per unit. The reservation has been retained for shop review.']);
                }
                $prices[$product->id]=$line['unit_pence'];
                $total+=$line['unit_pence']*$line['qty'];
                $items[]=['product_id'=>$product->id,'quantity'=>$line['qty'],'serial'=>$payment['serials'][$product->id]??''];
            }
            if ($total!==(int)$row->total_pence) throw ValidationException::withMessages(['items'=>'The saved order total does not match its lines.']);
            // The web reservation reduced branch quantity on submission. Credit it only
            // inside the same transaction that consumes it in normal checkout.
            $postageId=$delivery && !empty($details['postage_product_id']) ? (int)$details['postage_product_id'] : null;
            foreach ($items as $item) {
                if ($postageId===(int)$item['product_id']) continue;
                $changed=Store::stock($item['product_id'],(int)$row->ra_shop_id,(int)$row->ra_branch_id)->increment('quantity',$item['quantity'],['updated_at'=>now()]);
                if($changed!==1)throw ValidationException::withMessages(['items'=>'The reserved stock row could not be verified.']);
            }
            $token=(string)Str::uuid();
            $native=Request::create($request->getPathInfo(),'POST',[
                'checkout_token'=>$token,'branch_id'=>$row->ra_branch_id, 'items'=>$items,
                'payment_method'=>$payment['payment_method'],'tendered'=>$payment['tendered']??null,
            ]);
            $native->setUserResolver($request->getUserResolver());
            $response=app(RaOperationsController::class)->completeReservedSale($native,$prices,$postageId);
            $saleId=DB::table('ra_checkout_requests')->where('ra_shop_id',$row->ra_shop_id)->where('ra_branch_id',$row->ra_branch_id)
                ->where('user_id',$request->user()->id)->where('token',$token)->value('ra_sale_id');
            $sale=DB::table('ra_sales')->where('id',$saleId)->where('ra_shop_id',$row->ra_shop_id)->where('ra_branch_id',$row->ra_branch_id)->first();
            if (!$sale || (int)$sale->total_pence!==$total) throw new \RuntimeException('Linked sale could not be verified');
            $details['collection_sale_id']=(int)$sale->id;
            Store::table()->where('id',$id)->update(['status'=>$delivery?'dispatched':'collected','details'=>json_encode($details,JSON_THROW_ON_ERROR),
                'reviewed_by'=>$request->user()->id,'updated_at'=>now()]);
            if ($delivery) {
                \App\Services\StorefrontDispatchNotice::queue((int) $row->ra_shop_id, (int) $id);
            } else {
                \App\Services\StorefrontInvoiceNotice::queue((int) $row->ra_shop_id, (int) $id);
            }
            return $response;
        },3);
    }
}
