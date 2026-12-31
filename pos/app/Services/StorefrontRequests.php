<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\StorefrontTenant;

final class StorefrontRequests
{
    /** Shop the current storefront request belongs to (resolved from the website's domain). */
    public static function shop(): int { return StorefrontTenant::shop(); }
    /** The website's main branch: online-shop stock and collection orders. */
    public static function branch(): int { return StorefrontTenant::branch(); }
    public static function table() { return DB::table('ra_storefront_requests'); }
    public static function visibleTo(?\App\Models\User $user): \Illuminate\Database\Query\Builder
    {
        abort_unless($user && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager', 'staff', 'cashier'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $user->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return self::table()->where('ra_shop_id', $user->ra_shop_id)->whereIn('ra_branch_id', self::branchesOf($user))
            ->when($user->ra_role === 'cashier', fn($rows) => $rows->where('kind', 'buy'));
    }

    /** The branches whose website requests this person may see. */
    public static function branchesOf(\App\Models\User $user): \Illuminate\Database\Query\Builder
    {
        $branches = DB::table('ra_branches')->where('ra_shop_id', $user->ra_shop_id)->where('is_active', true);
        if ($user->ra_role !== 'owner') {
            $branches->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $user->ra_shop_id)
                ->where('user_id', $user->id)->select('ra_branch_id'));
        }
        return $branches->select('id');
    }

    /** Repair options other than a store visit (storefront key => ra_workflow_service_methods method). */
    private const REPAIR_MODES = ['postal' => 'postal', 'collect' => 'collection', 'home' => 'on_site'];
    private const REPAIR_FULFILMENT = ['postal' => 'postal', 'collect' => 'collect_return', 'home' => 'at_home'];

    /**
     * Server quote for a postal / collect & return / at-home repair at the given address.
     * The browser never decides the charge: this is what submit() will charge.
     */
    public static function repairQuote(array $input): array
    {
        $method = (string) ($input['method'] ?? '');
        if (!\App\Services\RaWebsiteHome::repairModesEnabled() || !isset(self::REPAIR_MODES[$method])) self::reject('This repair option is not available.');
        $postcode = (string) ($input['address']['postcode'] ?? $input['postcode'] ?? '');
        $town = mb_substr(trim((string) ($input['address']['town'] ?? $input['town'] ?? '')), 0, 100);
        $shop = self::shop();
        $q = self::repairModeQuote($shop, self::REPAIR_MODES[$method], $postcode, $town, self::repairBranch($shop));
        $miles = RaLocalPostcodeLookup::enabledFor($shop) ? collect($q['snapshot']['parts'] ?? [])->firstWhere('type', 'distance_band')['miles'] ?? null : null;
        return ['available' => true, 'method' => $method, 'feePence' => $q['customer_fee'], 'feePayer' => $q['payer']] + ($miles === null ? [] : ['miles' => $miles]);
    }

    /** The shop's main branch handles postal / collect / at-home repairs; the storefront's own branch when none is set. */
    private static function repairBranch(int $shop): ?int
    {
        return \App\Services\RaQuickModels::repairBranch($shop) ?? \App\Support\StorefrontTenant::branch();
    }

    /** @return array{customer_fee:int,payer:string,snapshot:?array,postcode:string} */
    private static function repairModeQuote(int $shop, string $internal, string $postcode, string $town, ?int $branch): array
    {
        $postcode = WebsiteFulfilment::postcode($postcode, []);
        $cfg = DB::table('ra_workflow_service_methods')->where(['ra_shop_id' => $shop, 'workflow' => 'repair', 'method' => $internal])->first();
        if (!$cfg || !$cfg->enabled) self::reject('This repair option is not available.');
        $q = app(\App\Services\RaServiceQuote::class)->quote($shop, 'repair', $internal, ['postcode' => $postcode, 'town' => $town, 'branch_id' => $branch]);
        if (!$q['available']) self::reject($q['reason'] ?: 'This repair option is not available for this address.');
        $customer = $cfg->charge_enabled ? (int) $q['fee_pence'] : 0;
        return ['customer_fee' => $customer, 'payer' => $cfg->charge_enabled ? 'customer' : 'shop', 'snapshot' => $q['snapshot'], 'postcode' => $postcode];
    }

    public static function submit(array $input): array
    {
        // Newer storefront packages name Sell-by-post "postal" and send postagePence; keep one internal shape.
        if (($input['type'] ?? null) === 'sell' && ($input['method'] ?? null) === 'postal') {
            $input['method'] = 'post';
            if (!array_key_exists('postage', $input) && isset($input['postagePence'])) $input['postage'] = $input['postagePence'];
        }
        $repairMode = ($input['type'] ?? null) === 'repair' && isset(self::REPAIR_MODES[$input['method'] ?? '']) ? (string) $input['method'] : null;
        if ($repairMode !== null && !\App\Services\RaWebsiteHome::repairModesEnabled()) self::reject('This repair option is not available. Choose a store visit.');
        // Shops on the local postcode service ask for a collection time, from the branch's own free times.
        $collectTime = $repairMode==='collect' && RaLocalPostcodeLookup::enabledFor(self::shop());
        $collectionPayment = $repairMode === 'collect' && RaCollectionOnlinePay::required(self::shop());
        $retailPilot=($input['type']??null)==='buy' && RaCollectionOnlinePay::normalEnabled(self::shop());
        $normalRepair = ($input['type']??null)==='repair' && in_array($input['method']??null,['store','postal','home'],true);
        $normalPaymentEnabled = $normalRepair && RaCollectionOnlinePay::normalEnabled(self::shop());
        $versionedWindows = $collectionPayment && RaCollectionWindows::enabled(self::shop());
        $listedAllowed = $collectionPayment || ($repairMode!==null
            && RaQuickModels::eligible(self::shop()) && RaLocalPostcodeLookup::enabledFor(self::shop()));
        $listed = $listedAllowed && (($input['address']['listed']??null)===true);
        if ($collectionPayment && !app(RaCollectionOnlinePay::class)->available(self::shop())) self::reject('Online payment is not available for collection right now. Please choose a store visit or postal repair.');
        $d = Validator::make($input, [
            'key'=>'required|uuid','type'=>['required',Rule::in(['buy','repair','sell'])],
            'name'=>'required|string|min:2|max:160','email'=>'required|email:rfc|max:200',
            'phone'=>['required','string','regex:/^[+0-9() .-]{7,32}$/'],
            'notes'=>'nullable|string|max:1000','terms'=>'accepted','ownership'=>'required_if:type,sell|accepted_if:type,sell',
            'method'=>['required',Rule::in($repairMode ? [$repairMode] : ['store','delivery','post'])],
            'fulfilment'=>$repairMode ? 'required|array' : 'sometimes|array','fulfilment.mode'=>$repairMode ? ['required',Rule::in([self::REPAIR_FULFILMENT[$repairMode]])] : 'sometimes|string|max:20',
            'fulfilment.serviceKey'=>$repairMode==='postal' ? ['required',Rule::in(['standard'])] : 'sometimes|nullable|string|max:20','postage'=>'sometimes|nullable|integer|min:0|max:100000','total'=>'required|integer|min:0|max:100000000',
            'items'=>'required_if:type,buy|array|max:30','items.*.id'=>['required','distinct','regex:/^stock-[1-9][0-9]*$/'],
            'items.*.qty'=>'required|integer|min:1|max:5','items.*.price'=>'required|integer|min:0|max:100000000',
            'model'=>'required_unless:type,buy|string|max:32','service'=>'required_if:type,repair|string|max:160',
            'addons'=>'sometimes|prohibited_unless:type,repair|array|max:2',
            'addons.*'=>['required','string','distinct',Rule::in(array_keys(RepairBookingOffers::NAMES))],
            'hosted_klarna'=>'sometimes|required|boolean',
            'retail_payment'=>$retailPilot?['sometimes','required',Rule::in(['online','pay_at_store'])]:'prohibited',
            'repair_payment' => $normalRepair ? ['sometimes','required',Rule::in(['online','pay_at_store','pay_later'])] : 'prohibited',
            'repair_payment_method' => ($normalRepair || $collectionPayment) ? ['sometimes','required',Rule::in(['card','klarna','apple_pay','google_pay'])] : 'prohibited',
            'collection_payment' => $collectionPayment ? ['required', Rule::in(['deposit','full'])] : 'prohibited',
            'collection_window' => $collectionPayment ? ['required', 'string', 'regex:/^[a-z][a-z0-9-]{0,39}$/D'] : 'prohibited',
            'collection_window_version' => $collectionPayment ? ['sometimes','required','regex:/^[a-f0-9]{64}$/D'] : 'prohibited',
            'condition_id'=>'sometimes|integer|min:1','offer_version'=>'sometimes|regex:/^[a-f0-9]{64}$/D',
            'payout'=>['required_if:type,sell',Rule::in(['cash','bank','credit'])],
            'visit'=>[Rule::requiredIf(fn()=>($input['type']??'')!=='buy' && ($input['method']??'')!=='post' && !$repairMode),Rule::prohibitedIf(fn()=>($input['method']??'')==='post' || ($repairMode!==null && !$collectTime)),'string','max:20'],
            'address'=>'required_if:method,delivery,post,postal,collect,home|array:house,street,town,postcode,extra,listed',
            'address.listed'=>$listedAllowed ? 'sometimes|boolean' : 'prohibited',
            'address.house'=>$listed?'nullable|string|max:100':'required_if:method,delivery,post,postal,collect,home|string|max:100','address.street'=>$listed?'required|string|max:300':'required_if:method,delivery,post,postal,collect,home|string|max:160',
            'address.town'=>$listed?'nullable|string|max:200':'required_if:method,delivery,post,postal,collect,home|string|max:100','address.postcode'=>'required_if:method,delivery,post,postal,collect,home|string|max:12',
            'address.extra'=>'nullable|string|max:160','branch'=>'sometimes|nullable|integer|min:1',
            // Accessories theme website promo codes (RA_ACCESSORIES_THEME_ENABLED). Not read at all while the flag is off.
            ...(\App\Services\RaAccessoriesTheme::promosReady() ? ['promo_code'=>'sometimes|nullable|prohibited_unless:type,buy|string|max:30'] : []),
        ])->validate();
        if ($listed) {
            $d['address']['house'] = (string)($d['address']['house']??'');
            $d['address']['town'] = (string)($d['address']['town']??'');
        }
        $delivery=$d['method']==='delivery';
        $post=$d['method']==='post';
        if ($delivery && ($d['type']!=='buy' || isset($d['branch']))) self::reject('Choose UK delivery without a collection branch.');
        if ($post && ($d['type']!=='sell' || isset($d['branch']))) self::reject('Send by post is only for Sell to Us, without a branch.');
        if ($repairMode && isset($d['branch'])) self::reject('Choose this repair option without a branch.');
        if (!$delivery && !$post && !$repairMode && isset($d['address'])) self::reject('Delivery address is only accepted for delivery orders.');
        $shop=self::shop();
        $prior=($delivery || $post || $repairMode) ? self::table()->where('ra_shop_id',$shop)->where('request_key',$d['key'])->first(['ra_branch_id']) : null;
        $settings=WebsiteFulfilment::settings($shop);
        $postal=WebsiteFulfilment::sellPostal($settings);
        // Address-based repairs: POS picks the responsible branch (the shop's main public branch); never the browser.
        $branch=$repairMode ? (int)($prior->ra_branch_id ?? self::repairBranch($shop))
            : ($delivery ? (int)($prior->ra_branch_id ?? $settings?->dispatch_branch_id)
            : ($post ? (int)($prior->ra_branch_id ?? ($postal['branch'] ?: $settings?->dispatch_branch_id)) : (int)($d['branch'] ?? self::branch())));
        // A retired branch can still own a receipt. New requests require an active branch below.
        if (!DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$branch)->exists()
            || (!$delivery && !$post && !$repairMode && !$prior && !\App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$branch))->exists())) {
            self::reject('Choose an active branch for this shop.');
        }
        unset($d['branch']);
        $d['email']=strtolower(trim($d['email']));
        $fingerprint=hash('sha256',json_encode($d,JSON_THROW_ON_ERROR));
        $normalOnline=$normalPaymentEnabled && ($d['repair_payment']??null)==='online';
        $paymentHold=$collectionPayment || $normalOnline || ($retailPilot && ($d['retail_payment']??'')==='online');
        // Reject a missing Elements request before reserving capacity. Resolve provider identity outside row locks.
        if ($paymentHold && RaTestwebPaymentReview::signed($shop)
            && (!in_array(!empty($d['hosted_klarna'])?'klarna':'card',app(RaTestwebPaymentReview::class)->methods($shop,$d['type']),true)
                || ($input['inline_elements']??false)!==true || $branch!==StorefrontTenant::branch()
                || !app(RaInlineRepairCheckout::class)->canOffer($shop,$d['type']))) {
            self::reject('Secure checkout is unavailable for this selection.');
        }
        if (isset($d['hosted_klarna']) && ($d['hosted_klarna']!==true || !$paymentHold
            || ($input['inline_elements']??false)!==true || isset($d['repair_payment_method'])
            || !app(RaInlineRepairCheckout::class)->canOfferKlarna($shop,$d['type']))) self::reject('Klarna is unavailable for this selection.');
        $record=DB::transaction(function () use($d,$fingerprint,$shop,$branch,$delivery,$post,$settings,$repairMode,$collectTime,$collectionPayment,$versionedWindows,$normalPaymentEnabled,$normalOnline,$paymentHold,$retailPilot) {
            $reference=['buy'=>'ORD','repair'=>'REP','sell'=>'TRD'][$d['type']].'-'.strtoupper(bin2hex(random_bytes(6)));
            $new=self::table()->insertOrIgnore(['ra_shop_id'=>$shop,'ra_branch_id'=>$branch,
                'request_key'=>$d['key'],'fingerprint'=>$fingerprint,'reference'=>$reference,'kind'=>$d['type'],
                'customer_name'=>$d['name'],'customer_email'=>$d['email'],'customer_phone'=>$d['phone'],
                'details'=>'{}','created_at'=>now(),'updated_at'=>now()]);
            $r=self::table()->where('ra_shop_id',$shop)->where('request_key',$d['key'])->lockForUpdate()->first();
            if (!$r || (int)$r->ra_branch_id !== $branch || !hash_equals($r->fingerprint,$fingerprint)) self::reject('Start a new request for these changed details.');
            if (!$new) return $r;
            if ($retailPilot) {
                $choice=$d['retail_payment']??null;
                $options=app(RaCollectionOnlinePay::class)->retailOptions($shop);
                if (!(($choice==='pay_at_store' && !$delivery && $d['method']==='store' && $options['payAtStore'])
                    || ($choice==='online' && $options['online']))) self::reject('Choose an available payment method for this basket.');
            }
            if ($d['type']==='repair' && $d['method']==='store' && RaWebsiteHome::repairModesEnabled()) {
                $methods=DB::table('ra_workflow_service_methods')->where('ra_shop_id',$shop)->where('workflow','repair');
                // No legacy configuration keeps existing store visits. Once configured, an explicit
                // disabled (or omitted) store method must not be turned back on by the website.
                if ((clone $methods)->exists() && !$methods->where('method','in_store')->where('enabled',true)->exists()) {
                    self::reject('This repair option is not available. Please choose another or contact the shop.');
                }
            }

            // Apply current payment policy only to a NEW request. Old committed receipts retain their snapshot and key.
            if ($normalPaymentEnabled) {
                app(RaCollectionOnlinePay::class)->assertNormalChoice($shop,$d['method'],$d['repair_payment']??null,$d['repair_payment_method']??null);
            } elseif (isset($d['repair_payment'])) self::reject('Choose an available payment option for this repair.');
            if (isset($d['repair_payment_method']) && !$normalPaymentEnabled) {
                if (!$collectionPayment || !RaCollectionOnlinePay::normalEnabled($shop)
                    || !in_array($d['repair_payment_method'],app(RaCollectionOnlinePay::class)->preferredMethods($shop),true))
                    self::reject('Choose an available payment option for this repair.');
            }
            // An identical committed booking was returned above, even after its appointment time.
            // A new visit must be a free time in this branch's own opening hours (same service as the picker).
            $slot=null; $windowSnapshot=null;
            if ($collectTime && in_array($d['visit']??'',['','walk-in'],true)) self::reject('Choose a collection time.');
            if ($d['type']!=='buy' && !$post && (!$repairMode || $collectTime) && ($d['visit']??'')!=='walk-in') {
                DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first(['id']);
                if ($collectionPayment) {
                    $window = $d['collection_window'];
                    $date = (string)$d['visit'];
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) self::reject('Choose a valid collection date.');
                    if ($versionedWindows) {
                        $claim=app(RaCollectionWindows::class)->claim($shop,$branch,$date,$window,$d['collection_window_version']??null);
                        $slot=$claim['slot']; $windowSnapshot=$claim['snapshot'];
                    } else {
                        if (isset($d['collection_window_version']) || !in_array($window,['morning','afternoon','evening'],true)) self::reject('Choose a valid collection time window.');
                        $slot=app(RaWebsiteSettings::class)->claimCollectionWindow($shop,$branch,$date,$window);
                    }
                } else $slot=app(RaWebsiteSettings::class)->claimVisit($shop,$branch,(string)$d['visit']);
            }
            $recipientKey='storefront-receipts:'.hash('sha256',$d['email']);
            $recipientLimit=self::receiptLimit($shop,$d['type']);
            if ($recipientLimit>8) {
                // Serialize same-shop checks, including walk-ins, under the existing shop row lock.
                DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first(['id']);
                $shopRequests=self::table()->where('ra_shop_id',$shop)->where('customer_email',$d['email'])
                    ->where('created_at','>=',now()->subHour())->where('id','<>',$r->id)->count();
                if ($shopRequests>=8) self::reject('Too many requests for this email at this shop. Please try again later.');
            }
            if (RateLimiter::tooManyAttempts($recipientKey,$recipientLimit)) self::reject('Too many requests for this email. Please contact the shop.');
            if ($d['type']!=='buy' || $delivery) {
                DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
            }
            $activeBranch=DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$branch)
                ->where('is_active',true)->whereNull('deleted_at')->sharedLock()->first();
            if (!$activeBranch) self::reject('This branch is no longer available.');
            $lines=$d['items']??[];
            $postageId=null;
            $profile=$delivery || $d['type']==='sell' ? WebsiteFulfilment::profile($shop) : null;
            if ($d['type']==='sell' && in_array($branch,$profile['tradeDisabled'],true)) self::reject('This branch no longer accepts trade-ins.');
            $postalDetails=null;
            if ($post) {
                $offer=$profile['sellPostal'];
                if (!$offer) self::reject('Sending your device by post is not available. Choose a branch visit instead.');
                $live=WebsiteFulfilment::sellPostal($settings);
                $receiving=$live['branch'] ?: (int)$settings->dispatch_branch_id;
                if ($receiving!==$branch) self::reject('Start a new request: the receiving branch has changed.');
                $fee=$offer['feePayer']==='customer' ? (int)$offer['feePence'] : 0;
                if ((int)($d['postage']??0)!==$fee) self::reject('The postage charge has changed. Please review it before sending.');
                $return=$d['address']; $return['postcode']=WebsiteFulfilment::postcode($return['postcode'],[]);
                $postalDetails=['service'=>$offer['service'],'eta'=>$offer['eta'],'fee_payer'=>$offer['feePayer'],'customer_postage_pence'=>$fee,
                    'shop_postage_pence'=>$offer['feePayer']==='shop' ? $live['fee_pence'] : 0,
                    // Owner decision 10 Dec: customer-paid postage is a separate charge, never deducted from the payout.
                    // Payment collection for it is not switched on yet, so it is recorded as not collected.
                    'settlement'=>$fee>0 ? 'separate_charge' : 'included','payment_status'=>$fee>0 ? 'not_collected' : null,'return_address'=>$return];
            }
            $channelRules=$d['type']==='buy' && !$delivery ? WebsiteFulfilment::channels($settings) : null;
            if ($delivery) {
                $policy=$profile['delivery'];
                if (!$policy || $branch!==$policy['branch']) self::reject('UK delivery is no longer available for this basket.');
                $address=$d['address'];
                $address['postcode']=WebsiteFulfilment::postcode($address['postcode'],$policy['excluded']);
                $early=collect(StorefrontCatalogue::items(false,$branch))->keyBy('id');
                $basketChannels=[];
                foreach ($lines as $line) {
                    $id=(int)substr($line['id'],6);
                    if (($policy['postage'] && $id===$policy['postage']) || (!$policy['all'] && !in_array($id,$policy['products'],true))) self::reject('An item is available for collection only.');
                    $ch=$early->get($line['id'])['channel']??null;
                    if ($ch!==null) {
                        if (empty($policy['channels'][$ch]['standard'])) self::reject('An item is available for collection only.');
                        $basketChannels[$ch]=true;
                    }
                }
                if (array_sum(array_column($lines,'qty'))>$policy['limit']) self::reject('This basket exceeds the configured Royal Mail parcel size.');
                // One shared parcel is charged once. The shop pays only when every channel in the basket is shop-paid.
                $charge=WebsiteFulfilment::parcelCharge($policy,array_keys($basketChannels));
                $postageId=$charge['customer']>0 ? $policy['postage'] : null;
                if ($charge['customer']>0 && !$postageId) self::reject('UK delivery is no longer available for this basket.');
                if (!$lines || ($postageId && count($lines)>=30)) self::reject('Update the basket before requesting delivery.');
                if ($postageId) $lines[]=['id'=>'stock-'.$postageId,'qty'=>1,'price'=>$charge['customer']];
            }
            if ($d['type']==='buy') {
                if (!$lines) self::reject('Add a product to your basket first.');
                usort($lines,fn($a,$b)=>intval(substr($a['id'],6))<=>intval(substr($b['id'],6)));
                foreach($lines as $line) {
                    $id=intval(substr($line['id'],6));
                    $product=DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)->lockForUpdate()->first();
                    if ($postageId && $id===$postageId) {
                        if (!$product || !$product->is_active || $product->serialized || $product->publish_website) self::reject('The postage charge configuration has changed.');
                        continue;
                    }
                    if ($product && $product->serialized && (int)$line['qty']>1) {
                        self::reject('Order one unit of each serial-tracked product per collection request. Use separate requests for additional units.');
                    }
                    $stock=self::stock($id,$shop,$branch)->lockForUpdate()->first();
                    $held=DB::table('ra_stripe_stock_reservations')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)
                        ->where('ra_product_id',$id)->where('status','reserved')->lockForUpdate()->get(['quantity'])->sum('quantity')
                        + \App\Support\RaStockRequestHolds::held((int)$shop,(int)$branch,(int)$id);
                    if (!$stock || (int)$stock->quantity-$held < (int)$line['qty'])
                        self::reject('This branch cannot supply the whole basket. Refresh and choose another branch.');
                }
            }
            $catalog=$d['type']==='sell' ? null : collect(StorefrontCatalogue::items(false,$branch))->keyBy('id');
            $details=['notes'=>$d['notes']??'','terms_accepted'=>true,'policies'=>RaWebsiteSettings::policies($shop),'method'=>$d['method'],'items'=>[]];
            if ($delivery) $details+=['address'=>$address,'shipping_pence'=>$charge['customer'],'shop_shipping_pence'=>$charge['shop'],'shipping_fee_payer'=>$charge['payer'],'delivery_estimate'=>$policy['estimate'],'delivery_service'=>$policy['service'],'postage_product_id'=>$postageId];
            $total=0;
            if ($d['type']==='buy') {
                foreach($lines as $line) {
                    $isPostage=$postageId && $line['id']==='stock-'.$postageId;
                    $p=$isPostage ? ['id'=>$line['id'],'stock'=>1,'name'=>$policy['service'],'price'=>$charge['customer']/100,'channel'=>'accessories'] : $catalog->get($line['id']);
                    if (!$p || !in_array($p['channel'],['buy','accessories'],true) || $p['stock']<$line['qty']) self::reject('An item is out of stock. Please update your basket.');
                    if ($channelRules && !$isPostage && !$channelRules[$p['channel']]['collection']) self::reject('Collection is not offered for an item in this basket. Choose UK delivery instead.');
                    $price=(int)round($p['price']*100);
                    if ($line['price']!=$price) self::reject('A price has changed. Please refresh your basket.');
                    $id=(int)substr($p['id'],6);
                    if (!$isPostage && self::stock($id,$shop,$branch)->where('quantity','>=',$line['qty'])->decrement('quantity',$line['qty'],['updated_at'=>now()]) !== 1) self::reject('Stock has changed at this branch. Refresh your basket.');
                    $total+=$price*$line['qty'];
                    $details['items'][]=['product_id'=>$id,'name'=>$p['name'],'qty'=>(int)$line['qty'],'unit_pence'=>$price];
                }
            } else {
                $p=$d['type']==='sell' ? StorefrontCatalogue::selectedTradeOffer($d['model']) : $catalog->get($d['model']);
                if (!$p || $p['channel']!==$d['type']) self::reject('This model is no longer available.');
                $details+=['model_id'=>$p['id'],'model'=>$p['name'],'brand'=>$p['brand'],'visit'=>$post ? null : ($d['visit']??null)];
                if ($postalDetails) $details['postal']=$postalDetails;
                if ($d['type']==='repair') {
                    $service=collect($p['services'])->first(fn($s)=>$s[0]===$d['service']);
                    if (!$service) self::reject('This service is no longer available for this model.');
                    $total=(int)round($service[1]*100);
                    $details['service']=$service[0];
                    $addons=RepairBookingOffers::selected($shop,(int)substr($p['id'],7),$d['addons']??[],$p['cat'],$p['name']);
                    $details['repair_addons']=$addons;
                    $total+=array_sum(array_column($addons,'price_pence'));
                    $addonText=implode(', ',array_map(fn($a)=>$a['name'].' £'.number_format($a['price_pence']/100,2),$addons));
                    $extra=[]; $where='Preferred UK visit: '.($d['visit']??'');
                    if ($repairMode) {
                        // Re-quoted here from the shop's own settings; the browser amount is only compared.
                        $internal=self::REPAIR_MODES[$repairMode];
                        $q=self::repairModeQuote($shop,$internal,$d['address']['postcode'],$d['address']['town'],$branch);
                        $address=$d['address']; $address['postcode']=$q['postcode'];
                        if (($address['listed']??false)===true) {
                            $known=app(RaLocalPostcodeLookup::class)->address($address['postcode'],$shop);
                            $same=$known['postcode_verified'] && $address['house']==='' && collect($known['addresses'])->contains(
                                fn($a)=>trim($a['line1'])===$address['street'] && trim($a['town'])===$address['town']);
                            if (!$same) self::reject('Choose a listed repair address again, or enter your address manually.');
                        }
                        $total+=$q['customer_fee'];
                        if ($total!=$d['total']) self::reject($q['customer_fee']>0 ? 'The charge for this repair option at your address is £'.number_format($q['customer_fee']/100,2).'. Please review the total and confirm again.' : 'There is no charge for this repair option at your address. Please review the total and confirm again.');
                        $details['repair_fulfilment']=['mode'=>self::REPAIR_FULFILMENT[$repairMode],'service_method'=>$internal,'service_key'=>$repairMode==='postal'?'standard':null,
                            'fee_payer'=>$q['payer'],'customer_fee_pence'=>$q['customer_fee'],'quote'=>$q['snapshot'],'address'=>$address,
                            // No online payment for repair bookings yet: a customer charge is recorded, not taken.
                            'payment_status'=>$q['customer_fee']>0 ? 'not_collected' : null];
                        $extra=array_filter(['service_method'=>$internal,'fee_pence'=>$q['customer_fee'],'fee_snapshot'=>json_encode($q['snapshot']),
                            // Existing booking vocabulary (12 chars max): 'due' = owed, not taken online.
                            'payment_state'=>$q['customer_fee']>0 ? 'due' : null],fn($v)=>$v!==null);
                        $extra=array_intersect_key($extra,array_flip(array_filter(array_keys($extra),fn($c)=>\Illuminate\Support\Facades\Schema::hasColumn('ra_public_repair_requests',$c))));
                        $where=\App\Services\RaWebsiteHome::METHOD_LABELS[$internal].': '.implode(', ',array_filter([$address['house'],$address['street'],$address['town'],$address['postcode']]));
                        if ($collectionPayment) {
                            $due = RaCollectionOnlinePay::amount($total, $d['collection_payment']);
                            if ($due < 30) self::reject('This amount is below the online payment minimum. Please choose full payment or contact the shop.');
                            $details['collection_payment'] = ['choice'=>$d['collection_payment'],'amount_pence'=>$due,'status'=>'awaiting_payment','mode'=>(string)config('ra_stripe.mode'),'host'=>StorefrontTenant::domain()];
                            if (isset($d['repair_payment_method'])) $details['collection_payment']['preferred_method']=$d['repair_payment_method'];
                            $details['repair_fulfilment']['payment_status'] = 'awaiting_payment';
                            $extra['payment_state'] = 'awaiting';
                        }
                        if ($slot) {
                            $requested = $d['visit'].($collectionPayment?' '.ucfirst($d['collection_window']):'');
                            if ($windowSnapshot) {
                                $requested=$windowSnapshot['date'].' '.$windowSnapshot['label'].' ('.$windowSnapshot['start'].'–'.$windowSnapshot['end'].' UK time)';
                                $details['repair_fulfilment']['collection_window']=$windowSnapshot;
                            }
                            $details['repair_fulfilment']['requested_time']=$requested;
                            if ($collectionPayment) $details['visit']=$requested;
                            $where.=' | Collection time asked for, not confirmed: '.$requested;
                        }
                    }
                    // A shop that has not chosen its payment methods yet takes a plain store request: no payment choice is sent.
                    if ($normalPaymentEnabled && isset($d['repair_payment'])) {
                        $details['repair_payment_choice']=$d['repair_payment'];
                        if ($normalOnline) {
                            if ($total<30) self::reject('This amount is below the online payment minimum. Choose a different payment option or contact the shop.');
                            $details['repair_payment']=['choice'=>'full','method'=>$d['method'],'preferred_method'=>$d['repair_payment_method']??null,
                                'amount_pence'=>$total,'status'=>'awaiting_payment','mode'=>(string)config('ra_stripe.mode'),'host'=>StorefrontTenant::domain()];
                            if (isset($details['repair_fulfilment'])) $details['repair_fulfilment']['payment_status']='awaiting_payment';
                            $extra['payment_state']='awaiting';
                        } else {
                            $extra['payment_state']='due';
                            if ($d['method']!=='store') $where.=' | Payment to be arranged with shop.';
                        }
                    }
                    DB::table('ra_public_repair_requests')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$branch,
                        'reference'=>$reference,'customer_name'=>$r->customer_name,'customer_phone'=>$r->customer_phone,'customer_email'=>$r->customer_email,
                        'device_brand'=>$p['brand'],'device_model'=>$p['name'],'issue'=>$service[0].($addonText!==''?' | '.$addonText:'').' | '.$where.' | '.($details['notes']),
                        'status'=>$paymentHold?'awaiting_payment':'pending','created_at'=>now(),'updated_at'=>now()]+$extra
                        +($slot ? ['service_method'=>'in_store','appointment_at'=>$slot->format('Y-m-d H:i:s')] : []));
                } else {
                    if ((isset($d['condition_id']) && (int)$d['condition_id']!==$p['conditionId'])
                        || (isset($d['offer_version']) && !hash_equals($p['offerVersion'],$d['offer_version']))) {
                        self::reject('This trade-in option has changed. Choose the current condition and offer.');
                    }
                    $total=(int)round($p['price']*100);
                    $details+=['payout'=>$d['payout'],'ownership_declared'=>true,'device_id'=>$p['modelId'],
                        'storage'=>$p['storage'],'memory'=>$p['memory'],'condition_id'=>$p['conditionId'],
                        'condition'=>$p['condition'],'condition_bullets'=>$p['conditionBullets'],'colour'=>$p['colour']];
                }
            }
            if ($d['type']==='buy' && ($d['promo_code'] ?? '')!=='') {
                $total=\App\Services\RaAccessoriesTheme::applyPromoToOrder($shop,(string)$d['promo_code'],$details,$postageId,$total);
            }
            if ($d['type']==='buy' && $total===0) self::reject('This basket has no payable total. Please contact the shop about collecting these items.');
            // One copy, to the first recipient of the branch (or of the shop when the branch has none).
            if (($shop===3 || RaTestwebPaymentReview::signed($shop)) && ($retailPilot || $normalPaymentEnabled || ($collectionPayment && RaCollectionOnlinePay::normalEnabled($shop)))) {
                $details['single_booking_copy']=true;
            }
            if ($retailPilot) {
                $details['retail_payment']=$d['retail_payment'];
                if ($paymentHold) {
                    if ($total<30) self::reject('The basket is below the online payment minimum.');
                    $details['online_payment']=['pilot'=>true,'choice'=>'full','method'=>$d['method'],'amount_pence'=>$total,
                        'status'=>'awaiting_payment','mode'=>(string)config('ra_stripe.mode'),'host'=>StorefrontTenant::domain()];
                }
            }
            if ($paymentHold && RaTestwebPaymentReview::scoped($shop)) {
                $paymentKey=$retailPilot?'online_payment':($collectionPayment?'collection_payment':'repair_payment');
                $details[$paymentKey]['signed_branch']=$branch;
            }
            if (!empty($d['hosted_klarna'])) {
                $paymentKey=$collectionPayment?'collection_payment':($normalOnline?'repair_payment':'online_payment');
                $due=$details[$paymentKey]['amount_pence'];
                // Conservative UK Pay Later / Pay in 3 range. Stripe and Klarna determine final eligibility.
                if ($due<100 || $due>800000) self::reject('Choose another payment method for this amount.');
                $details[$paymentKey]['hosted_klarna']=true;
            }
            if ($total!=$d['total']) self::reject('The total has changed. Please review the current price.');
            self::table()->where('id',$r->id)->update(['details'=>json_encode($details,JSON_THROW_ON_ERROR),'total_pence'=>$total]+($paymentHold?['status'=>'awaiting_payment']:[]));
            RateLimiter::hit($recipientKey,3600);
            return self::table()->find($r->id);
        },3);
        // A mandatory collection remains a capacity hold, not a confirmed request, until Stripe verifies payment.
        $paidDetails = json_decode($record->details,true);
        if (!isset($paidDetails['collection_payment']) && !isset($paidDetails['repair_payment']) && empty($paidDetails['online_payment']['pilot'])) self::notifyAccepted($record);
        $record=self::table()->find($record->id);
        return ['ref'=>$record->reference,'type'=>$record->kind,'total'=>$record->total_pence,'status'=>$record->status,'email'=>$record->email_state,'method'=>json_decode($record->details,true)['method']??'store','branch'=>DB::table('ra_branches')->where('id',$record->ra_branch_id)->where('ra_shop_id',$record->ra_shop_id)->value('name')];
    }

    private static function verifiedPaidRepair(object $record, ?array $payment): bool
    {
        // The scheduled worker has no request host. Use the verified payment snapshot.
        return $record->kind==='repair' && $payment && RaTestwebPaymentReview::recorded($record,$payment)
            && ($payment['mode']??null)==='live' && ($payment['status']??null)==='paid'
            && !empty($payment['stripe_account']) && isset($payment['paid_pence']);
    }

    public static function notifyAccepted(object $record): void
    {
        $p=RaCollectionOnlinePay::snapshot($record);
        if ($p && ($p['status']??null)!=='paid') return;
        self::email($record);
        $settlement=self::verifiedPaidRepair($record,$p) ? [
            'Paid online'=>'£'.number_format($p['paid_pence']/100,2),
            'Remaining balance'=>'£'.number_format(($record->total_pence-$p['paid_pence'])/100,2),
        ] : [];
        try {
            app(\App\Services\RaBookingCopies::class)->send((int)$record->ra_shop_id,(int)$record->ra_branch_id,'storefront',(int)$record->id,
                (string)$record->reference,(string)$record->kind,$record->customer_email,
                ['Customer'=>(string)$record->customer_name,'Phone'=>(string)$record->customer_phone,'Email'=>(string)$record->customer_email,
                 'Total'=>'£'.number_format(((int)$record->total_pence)/100,2)]+$settlement,
                !empty(json_decode($record->details,true)['single_booking_copy']),RaPaidReceiptRecovery::eligible($record));
        } catch (\Throwable $e) { report($e); }
    }
    /**
     * One email may send 8 requests an hour across every shop. For shops on the local postcode
     * service, on their own registered website, 8 counts that shop's requests, with 16 across every shop.
     */
    private static function receiptLimit(int $shop,string $type): int
    {
        $host=(string)StorefrontTenant::domain();
        if ($type!=='repair' || $host==='' || !RaLocalPostcodeLookup::enabledFor($shop)) return 8;
        return DB::table('ra_frontend_sites')->where('host',$host)->where('ra_shop_id',$shop)
            ->where('status','active')->where('storefront_enabled',true)->where('preview_only',false)->exists() ? 16 : 8;
    }
    public static function stock(int $id, ?int $shop = null, ?int $branch = null) { return DB::table('ra_stocks')->where('ra_shop_id',$shop ?? self::shop())->where('ra_branch_id',$branch ?? self::branch())->where('ra_product_id',$id); }
    private static function reject(string $text): never { throw ValidationException::withMessages(['request'=>$text]); }
    /**
     * Customer email for a website request. $paidNotice sends the extra "payment received" email after a website
     * order is paid online (RaStorefrontOnlinePay); it does not touch the original email's state.
     */
    public static function email(object $r,bool $retry=false,bool $paidNotice=false): void
    {
        $cp=RaCollectionOnlinePay::snapshot($r);
        if ($cp && ($cp['status']??null)!=='paid') return;
        $recover=!$paidNotice && RaPaidReceiptRecovery::eligible($r);
        $scope=self::table()->where('id',$r->id)->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id);
        $attempt=$recover?RaPaidReceiptRecovery::claim($scope,'email_state',$retry):null;
        if ($recover && $attempt===null) return;
        if (!$recover && !$paidNotice && !(clone $scope)->where('email_state',$retry?'failed':'pending')->update(['email_state'=>'sending'])) return;
        $begun=false;
        try {
            $preferences = WebsiteReceiptPreferences::forDelivery((int) $r->ra_shop_id, $r->kind);
            if (!$preferences['enabled']) {
                if ($recover) RaPaidReceiptRecovery::finish($scope,'email_state',$attempt,'disabled');
                elseif (!$paidNotice) (clone $scope)->where('email_state','sending')->update(['email_state'=>'disabled']);
                return;
            }
            if(!in_array(config('mail.mailers.'.config('mail.default').'.transport'),['smtp','sendmail','ses','postmark','mailgun','resend'],true)) throw new \RuntimeException('No delivery transport');
            $shop = DB::table('ra_branches as b')
                ->join('ra_shops as s', 's.id', '=', 'b.ra_shop_id')
                ->where('s.id', $r->ra_shop_id)
                ->where('b.id', $r->ra_branch_id)
                ->first(['s.name as shop_name', 'b.name as branch_name', 'b.address', 'b.city', 'b.postcode', 'b.phone']);
            if (!$shop) {
                throw new \RuntimeException('Request branch and shop do not match');
            }
            $details = json_decode($r->details, true, 512, JSON_THROW_ON_ERROR);
            $amount = '£'.number_format($r->total_pence / 100, 2);
            $items = [];
            $summary = [];
            switch ($r->kind) {
                case 'buy':
                    $kind = 'Collection order';
                    foreach ($details['items'] as $item) {
                        $items[] = $item['qty'].' × '.$item['name'];
                    }
                    // Retail website checkout (21 Dec 2026): say how the order is paid. An order paid online never
                    // reads "pay at the store"; an order sent to the payment page is told both ways to pay.
                    $paidOnline = ($details['online_payment']['status'] ?? null) === 'paid';
                    $payOnline = !$paidOnline && !isset($details['retail_payment']) && app(\App\Services\RaStorefrontOnlinePay::class)->available((int) $r->ra_shop_id);
                    $summary[$paidOnline ? 'Paid online' : ($payOnline ? 'Total to pay' : 'Balance to pay at the store')] = $amount;
                    $next = 'Please wait for the shop to confirm your order is ready before collecting it.';
                    if ($paidOnline) $next = 'Your payment has been received. '.$next;
                    elseif ($payOnline) $next = 'Complete your payment on the secure payment page. If you don\'t, you can pay at the store when you collect. '.$next;
                    if (($details['method']??'store')==='delivery') {
                        $summary=['Delivery address'=>implode(', ',array_filter($details['address'])),'Delivery'=>(($details['shipping_pence']??1)===0?'Free':'£'.number_format(($details['shipping_pence']??0)/100,2)),($paidOnline ? 'Paid online, including delivery' : 'Total including delivery')=>$amount,
                            'Royal Mail delivery aim'=>$details['delivery_estimate']];
                        $next=$paidOnline ? 'Your payment has been received. The shop will let you know when your order is dispatched.'
                            : ($payOnline ? 'Complete your payment on the secure payment page. If you don\'t, the shop will contact you to arrange payment before dispatch.'
                            : 'The shop will contact you to arrange payment before dispatch.');
                    }
                    break;
                case 'repair':
                    $kind = 'Repair booking request';
                    $summary['Repair service'] = $details['service'];
                    foreach ($details['repair_addons'] ?? [] as $addon) $summary[$addon['name']] = '£'.number_format($addon['price_pence']/100,2);
                    if (isset($details['collection_payment'])) {
                        $cp = $details['collection_payment'];
                        $summary['Total repair and collection'] = $amount;
                        $summary['Paid online'] = '£'.number_format($cp['paid_pence']/100,2);
                        $summary['Remaining balance'] = '£'.number_format(($r->total_pence-$cp['paid_pence'])/100,2);
                        $next = 'Payment received. The shop will contact you to confirm your requested collection time. No driver has been dispatched.';
                    } elseif (isset($details['repair_payment'])) {
                        $summary['Total repair'] = $amount;
                        $summary['Paid online'] = '£'.number_format($details['repair_payment']['paid_pence']/100,2);
                        $next = ($details['method']??'store')==='postal'
                            ? 'Payment received. Please wait for the shop to send posting instructions.'
                            : 'Payment received. The shop will confirm your visit. This email acknowledges your request.';
                    } elseif (($details['repair_payment_choice']??null)==='pay_later') {
                        $summary['Total to arrange with the shop'] = $amount;
                        $next = ($details['method']??null)==='home'
                            ? 'The shop will contact you to agree the visit and how to pay.'
                            : 'The shop will provide posting and payment instructions. Do not send your device until the shop confirms the arrangements.';
                    } else {
                        $summary['Payable in store'] = $amount;
                        $next = 'The shop will confirm your visit. This email acknowledges your request.';
                    }
                    break;
                case 'sell':
                    $kind = 'Trade-in request';
                    $summary['Estimated trade-in value'] = $amount;
                    $next = 'The shop will confirm the visit and inspect your device before making a final offer.';
                    if (isset($details['postal'])) {
                        $summary['How you send it'] = $details['postal']['service'].' post'.($details['postal']['eta'] !== '' ? ' ('.$details['postal']['eta'].')' : '');
                        if (($details['postal']['customer_postage_pence'] ?? 0) > 0) $summary['Postage (separate charge, not taken from your payout)'] = '£'.number_format($details['postal']['customer_postage_pence'] / 100, 2);
                        $next = 'The shop will send posting instructions. Your device is inspected on arrival before a final offer is made.';
                    }
                    break;
                default:
                    throw new \UnexpectedValueException('Unrecognised storefront request type');
            }
            if ($r->kind !== 'buy') {
                $summary = ['Device' => trim($details['brand'].' '.$details['model'])] + $summary;
                if ($details['visit'] !== null) $summary[isset($details['collection_payment'])?'Requested collection (UK local time)':'Preferred visit (UK local time)'] = $details['visit'] === 'walk-in' ? 'Walk-in' : $details['visit'];
            }
            $shopName = trim(preg_replace('/[[:cntrl:]]+/u', ' ', $shop->shop_name));
            if ((int) $r->ra_shop_id === StorefrontTenant::shop()) {
                try { $shopName = StorefrontTenant::publicProfile()['name'] ?: $shopName; } catch (\Throwable) {}
            }
            $paidRepairRequest=self::verifiedPaidRepair($r,$cp);
            $headlineKind = $kind;
            $kind = $r->kind;
            $delivery=($details['method']??'store')==='delivery';
            $firstName = trim(strtok((string) $r->customer_name, ' ') ?: '');
            $branchName = $shop->branch_name;
            $title = match ($r->kind) {
                'repair' => trim($details['brand'].' '.$details['model']).' '.$details['service'],
                'sell' => trim($details['brand'].' '.$details['model']),
                default => count($details['items']) === 1 ? $details['items'][0]['name'] : count($details['items']).' items',
            };
            $visitText = null;
            if ($r->kind !== 'buy' && ($details['visit'] ?? null) !== null) {
                if (($details['visit'] ?? '') === 'walk-in') {
                    $visitText = 'Walk-in at the '.$branchName.' branch';
                } else {
                    if (isset($details['collection_payment'])) $visitText=$details['visit'].' (collection requested, not confirmed)';
                    $when = \DateTimeImmutable::createFromFormat('Y-m-d H:i', (string) ($details['visit'] ?? ''), new \DateTimeZone('Europe/London'));
                    if (!isset($details['collection_payment'])) $visitText = $when ? $when->format('l, jS F \a\t G:i').(isset($details['collection_payment'])?' (collection requested, not confirmed)':', at the '.$branchName.' branch') : null;
                }
            }
            $location = array_filter([$shop->branch_name, $shop->address, $shop->city, $shop->postcode], fn($part) => trim((string) $part) !== '');
            $address = implode(', ', $location);
            $statusPage = (int) $r->ra_shop_id === StorefrontTenant::shop() ? StorefrontTenant::statusPage() : null;
            $reference = $r->reference;
            $phone = $shop->phone;
            $headline = $paidNotice ? 'Payment received' : $headlineKind.' received';
            $text = [$shopName, $headline, 'Reference: '.$reference, ''];
            foreach ($items as $item) {
                $text[] = $item;
            }
            foreach ($summary as $label => $value) {
                $text[] = $label.': '.$value;
            }
            $shopMessage = $preferences['message'];
            if ($shopMessage !== '') {
                $text[] = "\n".$shopMessage;
            }
            $subject = $shopName.' — '.($paidNotice ? 'Payment received for order' : $headlineKind).' '.$reference;
            if ($preferences['subject_prefix'] !== '') {
                $subject = $preferences['subject_prefix'].' — '.$subject;
            }
            $text[] = "\n".$next;
            if ($statusPage !== null) {
                $text[] = 'Check request status: '.$statusPage;
                $text[] = 'Enter your reference and the email address you used for this request.';
            }
            $text[] = 'Your shop: '.$address;
            if ($phone) {
                $text[] = 'Branch phone: '.$phone;
            }
            $text[] = 'Please quote '.$reference.' when contacting the shop.';
            $text[] = "\nSent by Repair Access for ".$shopName.'.';
            if ($recover && !RaPaidReceiptRecovery::begin($scope,'email_state',$attempt)) return;
            $begun=$recover;
            $receipt=Mail::send(
                ['html' => 'emails.storefront-confirmation', 'raw' => implode("\n", $text)],
                compact('shopName', 'headline', 'reference', 'items', 'summary', 'next', 'address', 'phone', 'statusPage', 'shopMessage',
                    'kind', 'delivery', 'firstName', 'branchName', 'title', 'visitText', 'paidRepairRequest'),
                fn($message) => $message->to($r->customer_email)->subject($subject)
            );
            if ($recover && $receipt===null) {
                RaPaidReceiptRecovery::finish($scope,'email_state',$attempt,'failed');
                return;
            }
        } catch(\Throwable $e) {
            if ($recover) RaPaidReceiptRecovery::finish($scope,'email_state',$attempt,
                RaPaidReceiptRecovery::failureState($e,$begun));
            elseif (!$paidNotice) (clone $scope)->update(['email_state'=>'failed']);
            report(new \RuntimeException('Storefront email transport failed for '.$r->reference.' ('.get_class($e).')'));return;
        }
        if ($recover) RaPaidReceiptRecovery::finish($scope,'email_state',$attempt,'accepted',['email_sent_at'=>now()]);
        elseif (!$paidNotice) (clone $scope)->update(['email_state'=>'accepted','email_sent_at'=>now()]);
    }
    public static function review(object $r,string $decision,int $user): void
    {
        DB::transaction(function () use ($r, $decision, $user) {
            $request = self::table()->where('id',$r->id)->where('ra_shop_id',$r->ra_shop_id)
                ->where('ra_branch_id',$r->ra_branch_id)->lockForUpdate()->first();
            if (!$request || $request->status !== 'pending' || $request->kind === 'repair') return;
            if ($decision === 'cancelled' && \App\Services\RaStorefrontOnlinePay::paidOnline($request)) {
                self::reject('This order was paid online. Refund it in the shop\'s Stripe Dashboard first, then contact the customer.');
            }
            if ($decision !== 'cancelled' && !($request->kind === 'sell' && $decision === 'at_counter')) {
                self::reject('Use Complete collection to take payment and record the sale.');
            }
            if ($request->kind === 'buy') {
                self::releaseRetailStock($request);
            }
            self::table()->where('id',$request->id)->update(['status'=>$decision,'reviewed_by'=>$user,'updated_at'=>now()]);
        }, 3);
    }

    /** Caller holds the order row lock and transitions it to cancelled in this transaction. */
    public static function releaseRetailStock(object $request): void
    {
        $details=json_decode($request->details,true,512,JSON_THROW_ON_ERROR);
        foreach ($details['items'] as $line) {
            if ((int)($details['postage_product_id']??0)===(int)$line['product_id']) continue;
            if (self::stock($line['product_id'],(int)$request->ra_shop_id,(int)$request->ra_branch_id)->increment('quantity',$line['qty'],['updated_at'=>now()]) !== 1) {
                throw new \RuntimeException('Stock record missing');
            }
        }
    }
}
