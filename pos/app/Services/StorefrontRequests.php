<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class StorefrontRequests
{
    public const SHOP = 3;
    public const BRANCH = 4;
    // The pilot lookup endpoint serves only these persisted shop and branch IDs.
    private const STATUS_PAGES = [
        3 => [4 => 'https://testweb.phonelabsburnley.co.uk/#/status'],
    ];
    public static function table() { return DB::table('ra_storefront_requests'); }
    public static function visibleTo(?\App\Models\User $user): \Illuminate\Database\Query\Builder
    {
        abort_unless($user && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager', 'staff', 'cashier'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $user->ra_shop_id)->where('status', 'approved')->exists(), 403);
        $branches = DB::table('ra_branches')->where('ra_shop_id', $user->ra_shop_id)->where('is_active', true);
        if ($user->ra_role !== 'owner') {
            $branches->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $user->ra_shop_id)
                ->where('user_id', $user->id)->select('ra_branch_id'));
        }
        return self::table()->where('ra_shop_id', $user->ra_shop_id)->whereIn('ra_branch_id', $branches->select('id'))
            ->when($user->ra_role === 'cashier', fn($rows) => $rows->where('kind', 'buy'));
    }

    public static function submit(array $input): array
    {
        $d = Validator::make($input, [
            'key'=>'required|uuid','type'=>['required',Rule::in(['buy','repair','sell'])],
            'name'=>'required|string|min:2|max:160','email'=>'required|email:rfc|max:200',
            'phone'=>['required','string','regex:/^[+0-9() .-]{7,32}$/'],
            'notes'=>'nullable|string|max:1000','terms'=>'accepted','ownership'=>'required_if:type,sell|accepted_if:type,sell',
            'method'=>['required',Rule::in(['store'])],'total'=>'required|integer|min:0|max:100000000',
            'items'=>'required_if:type,buy|array|max:30','items.*.id'=>['required','distinct','regex:/^stock-[1-9][0-9]*$/'],
            'items.*.qty'=>'required|integer|min:1|max:5','items.*.price'=>'required|integer|min:0|max:100000000',
            'model'=>'required_unless:type,buy|string|max:32','service'=>'required_if:type,repair|string|max:160',
            'condition_id'=>'sometimes|integer|min:1','offer_version'=>'sometimes|regex:/^[a-f0-9]{64}$/D',
            'payout'=>['required_if:type,sell',Rule::in(['cash','bank','credit'])],
            'visit'=>'required_unless:type,buy|string|max:20',
        ])->validate();
        $d['email']=strtolower(trim($d['email']));
        if ($d['type']!=='buy' && ($d['visit']??'')!=='walk-in') {
            $visit=\DateTimeImmutable::createFromFormat('!Y-m-d H:i',$d['visit'],new \DateTimeZone('Europe/London'));
            if (!$visit || $visit->format('Y-m-d H:i')!==$d['visit'] || $visit->getTimestamp()<=time() || $visit->getTimestamp()>time()+60*86400 || !preg_match('/^(09|1[0-6]):(00|30)$|^17:00$/',$visit->format('H:i')))
                self::reject('Select a future visit time within the next 60 days.');
        }
        $fingerprint=hash('sha256',json_encode($d,JSON_THROW_ON_ERROR));
        $record=DB::transaction(function () use($d,$fingerprint) {
            $reference=['buy'=>'ORD','repair'=>'REP','sell'=>'TRD'][$d['type']].'-'.strtoupper(bin2hex(random_bytes(6)));
            $new=self::table()->insertOrIgnore(['ra_shop_id'=>self::SHOP,'ra_branch_id'=>self::BRANCH,
                'request_key'=>$d['key'],'fingerprint'=>$fingerprint,'reference'=>$reference,'kind'=>$d['type'],
                'customer_name'=>$d['name'],'customer_email'=>$d['email'],'customer_phone'=>$d['phone'],
                'details'=>'{}','created_at'=>now(),'updated_at'=>now()]);
            $r=self::table()->where('ra_shop_id',self::SHOP)->where('request_key',$d['key'])->lockForUpdate()->first();
            if (!$r || !hash_equals($r->fingerprint,$fingerprint)) self::reject('Start a new request for these changed details.');
            if (!$new) return $r;
            $recipientKey='storefront-receipts:'.hash('sha256',$d['email']);
            if (RateLimiter::tooManyAttempts($recipientKey,8)) self::reject('Too many requests for this email. Please contact the shop.');
            $lines=$d['items']??[];
            if ($d['type']==='buy') {
                if (!$lines) self::reject('Add a product to your basket first.');
                usort($lines,fn($a,$b)=>intval(substr($a['id'],6))<=>intval(substr($b['id'],6)));
                foreach($lines as $line) {
                    $id=intval(substr($line['id'],6));
                    $product=DB::table('ra_products')->where('ra_shop_id',self::SHOP)->where('id',$id)->lockForUpdate()->first();
                    if ($product && $product->serialized && (int)$line['qty']>1) {
                        self::reject('Order one unit of each serial-tracked product per collection request. Use separate requests for additional units.');
                    }
                    self::stock($id)->lockForUpdate()->first();
                }
            }
            $catalog=$d['type']==='sell' ? null : collect(StorefrontCatalogue::items())->keyBy('id');
            $details=['notes'=>$d['notes']??'','terms_accepted'=>true,'method'=>'store','items'=>[]];
            $total=0;
            if ($d['type']==='buy') {
                foreach($lines as $line) {
                    $p=$catalog->get($line['id']);
                    if (!$p || !in_array($p['channel'],['buy','accessories'],true) || $p['stock']<$line['qty']) self::reject('An item is out of stock. Please update your basket.');
                    $price=(int)round($p['price']*100);
                    if ($line['price']!=$price) self::reject('A price has changed. Please refresh your basket.');
                    $id=(int)substr($p['id'],6);
                    self::stock($id)->decrement('quantity',$line['qty'],['updated_at'=>now()]);
                    $total+=$price*$line['qty'];
                    $details['items'][]=['product_id'=>$id,'name'=>$p['name'],'qty'=>(int)$line['qty'],'unit_pence'=>$price];
                }
            } else {
                $p=$d['type']==='sell' ? StorefrontCatalogue::selectedTradeOffer($d['model']) : $catalog->get($d['model']);
                if (!$p || $p['channel']!==$d['type']) self::reject('This model is no longer available.');
                $details+=['model_id'=>$p['id'],'model'=>$p['name'],'brand'=>$p['brand'],'visit'=>$d['visit']];
                if ($d['type']==='repair') {
                    $service=collect($p['services'])->first(fn($s)=>$s[0]===$d['service']);
                    if (!$service) self::reject('This service is no longer available for this model.');
                    $total=(int)round($service[1]*100);
                    $details['service']=$service[0];
                    DB::table('ra_public_repair_requests')->insert(['ra_shop_id'=>self::SHOP,'ra_branch_id'=>self::BRANCH,
                        'reference'=>$reference,'customer_name'=>$r->customer_name,'customer_phone'=>$r->customer_phone,'customer_email'=>$r->customer_email,
                        'device_brand'=>$p['brand'],'device_model'=>$p['name'],'issue'=>$service[0].' | Preferred UK visit: '.$d['visit'].' | '.($details['notes']),
                        'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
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
            if ($d['type']==='buy' && $total===0) self::reject('This basket has no payable total. Please contact the shop about collecting these items.');
            if ($total!=$d['total']) self::reject('The total has changed. Please review the current price.');
            self::table()->where('id',$r->id)->update(['details'=>json_encode($details,JSON_THROW_ON_ERROR),'total_pence'=>$total]);
            RateLimiter::hit($recipientKey,3600);
            return self::table()->find($r->id);
        },3);
        self::email($record);
        $record=self::table()->find($record->id);
        return ['ref'=>$record->reference,'type'=>$record->kind,'total'=>$record->total_pence,'status'=>$record->status,'email'=>$record->email_state];
    }
    public static function stock(int $id) { return DB::table('ra_stocks')->where('ra_shop_id',self::SHOP)->where('ra_branch_id',self::BRANCH)->where('ra_product_id',$id); }
    private static function reject(string $text): never { throw ValidationException::withMessages(['request'=>$text]); }
    public static function email(object $r,bool $retry=false): void
    {
        if (!self::table()->where('id',$r->id)->where('email_state',$retry?'failed':'pending')->update(['email_state'=>'sending'])) return;
        try {
            $preferences = WebsiteReceiptPreferences::forDelivery((int) $r->ra_shop_id, $r->kind);
            if (!$preferences['enabled']) {
                self::table()->where('id', $r->id)->where('email_state', 'sending')->update(['email_state'=>'disabled']);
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
                    $summary['Balance to pay at the store'] = $amount;
                    $next = 'Please wait for the shop to confirm your order is ready before collecting it.';
                    break;
                case 'repair':
                    $kind = 'Repair booking request';
                    $summary['Repair service'] = $details['service'];
                    $summary['Payable in store'] = $amount;
                    $next = 'The shop will confirm your visit. This email acknowledges your request.';
                    break;
                case 'sell':
                    $kind = 'Trade-in request';
                    $summary['Estimated trade-in value'] = $amount;
                    $next = 'The shop will confirm the visit and inspect your device before making a final offer.';
                    break;
                default:
                    throw new \UnexpectedValueException('Unrecognised storefront request type');
            }
            if ($r->kind !== 'buy') {
                $summary = ['Device' => trim($details['brand'].' '.$details['model'])] + $summary;
                $summary['Preferred visit (UK local time)'] = $details['visit'] === 'walk-in' ? 'Walk-in' : $details['visit'];
            }
            $shopName = trim(preg_replace('/[[:cntrl:]]+/u', ' ', $shop->shop_name));
            $location = array_filter([$shop->branch_name, $shop->address, $shop->city, $shop->postcode], fn($part) => trim((string) $part) !== '');
            $address = implode(', ', $location);
            $statusPage = self::STATUS_PAGES[(int) $r->ra_shop_id][(int) $r->ra_branch_id] ?? null;
            $reference = $r->reference;
            $phone = $shop->phone;
            $headline = $kind.' received';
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
            $subject = $shopName.' — '.$kind.' '.$reference;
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
            Mail::send(
                ['html' => 'emails.storefront-confirmation', 'raw' => implode("\n", $text)],
                compact('shopName', 'headline', 'reference', 'items', 'summary', 'next', 'address', 'phone', 'statusPage', 'shopMessage'),
                fn($message) => $message->to($r->customer_email)->subject($subject)
            );
        } catch(\Throwable $e) {
            self::table()->where('id',$r->id)->update(['email_state'=>'failed']);
            report(new \RuntimeException('Storefront email transport failed for '.$r->reference.' ('.get_class($e).')'));return;
        }
        self::table()->where('id',$r->id)->update(['email_state'=>'accepted','email_sent_at'=>now()]);
    }
    /** Hours an unpaid website collection order holds stock before it is cancelled automatically. */
    public static function holdHours(): int
    {
        return max(1, (int) config('ra_storefront.order_hold_hours', 72));
    }

    /**
     * Cancel pending website collection orders older than the hold period and return their stock.
     * Each order is locked and re-checked so a sale completed at the counter in the meantime is never undone.
     */
    public static function expireStaleOrders(?\DateTimeInterface $now = null): int
    {
        $cutoff = \Illuminate\Support\Carbon::instance($now ?? now())->subHours(self::holdHours());
        $expired = 0;
        $ids = self::table()->where('ra_shop_id', self::SHOP)->where('kind', 'buy')->where('status', 'pending')
            ->where('created_at', '<', $cutoff)->orderBy('id')->pluck('id');
        foreach ($ids as $id) {
            $expired += DB::transaction(function () use ($id, $cutoff) {
                $request = self::table()->where('id', $id)->where('ra_shop_id', self::SHOP)->lockForUpdate()->first();
                if (!$request || $request->kind !== 'buy' || $request->status !== 'pending' || $request->created_at >= $cutoff) {
                    return 0;
                }
                $details = json_decode($request->details ?: '{}', true, 512, JSON_THROW_ON_ERROR);
                foreach ($details['items'] ?? [] as $line) {
                    if (self::stock((int) $line['product_id'])->where('ra_branch_id', $request->ra_branch_id)
                        ->increment('quantity', (int) $line['qty'], ['updated_at' => now()]) !== 1) {
                        throw new \RuntimeException('Stock record missing for expired order '.$request->reference);
                    }
                }
                $details['expired_at'] = now()->toIso8601String();
                $details['expiry_reason'] = 'Not collected within '.self::holdHours().' hours; stock returned automatically.';
                self::table()->where('id', $request->id)->update(['status' => 'cancelled', 'reviewed_by' => null,
                    'details' => json_encode($details, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
                DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $request->ra_shop_id,
                    'action' => 'storefront.order_expired', 'details' => json_encode(['request_id' => $request->id, 'reference' => $request->reference]),
                    'created_at' => now(), 'updated_at' => now()]);
                return 1;
            }, 3);
        }
        return $expired;
    }

    public static function review(object $r,string $decision,int $user): void
    {
        DB::transaction(function () use ($r, $decision, $user) {
            $request = self::table()->where('id',$r->id)->where('ra_shop_id',self::SHOP)
                ->where('ra_branch_id',self::BRANCH)->lockForUpdate()->first();
            if (!$request || $request->status !== 'pending' || $request->kind === 'repair') return;
            if ($decision !== 'cancelled' && !($request->kind === 'sell' && $decision === 'at_counter')) {
                self::reject('Use Complete collection to take payment and record the sale.');
            }
            if ($request->kind === 'buy') {
                foreach (json_decode($request->details,true,512,JSON_THROW_ON_ERROR)['items'] as $line) {
                    if (self::stock($line['product_id'])->increment('quantity',$line['qty'],['updated_at'=>now()]) !== 1) {
                        throw new \RuntimeException('Stock record missing');
                    }
                }
            }
            self::table()->where('id',$request->id)->update(['status'=>$decision,'reviewed_by'=>$user,'updated_at'=>now()]);
        }, 3);
    }
}
