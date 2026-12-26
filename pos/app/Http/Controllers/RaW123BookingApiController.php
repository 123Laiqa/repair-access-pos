<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RaW123BookingApiController extends Controller
{
    private function respond(array $body, int $status = 200) {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private')->header('X-Content-Type-Options', 'nosniff');
    }

    public function store(Request $request) {
        $ipKey = 'ra_w123_ip:'.hash('sha256', (string) $request->ip());
        if (RateLimiter::tooManyAttempts($ipKey, 60)) return $this->respond(['error'=>'Rate limit exceeded'],429);
        RateLimiter::hit($ipKey, 60);
        if (!Schema::hasTable('ra_api_clients') || !Schema::hasTable('ra_w123_booking_idempotency')) return $this->respond(['error'=>'API unavailable'],503);
        $token = $request->bearerToken();
        if (!is_string($token) || !preg_match('/^ra122_[A-Za-z0-9_-]{48}$/D', $token)) return $this->respond(['error'=>'Unauthorized'],401);
        $client = DB::table('ra_api_clients')->where('token_hash',hash('sha256',$token))->whereNull('revoked_at')->first();
        if (!$client || $client->scope !== 'bookings:write') return $this->respond(['error'=>'Unauthorized'],401);
        $clientKey='ra_w123_client:'.$client->id;
        if (RateLimiter::tooManyAttempts($clientKey, 30)) return $this->respond(['error'=>'Rate limit exceeded'],429);
        RateLimiter::hit($clientKey, 60);
        if (!DB::table('ra_shops')->where('id',$client->ra_shop_id)->where('status','approved')->exists()) return $this->respond(['error'=>'Forbidden'],403);
        $data=$request->validate([
            'external_booking_id'=>['required','string','max:120','regex:/^[A-Za-z0-9._:-]+$/'],
            'branch_id'=>['required','integer','min:1'],
            'customer_name'=>['required','string','max:160'],
            'customer_phone'=>['required','string','max:40'],
            'customer_email'=>['nullable','email','max:200'],
            'device_brand'=>['required','string','max:100'],
            'device_model'=>['required','string','max:130'],
            'issue'=>['required','string','min:10','max:3000'],
            // S2–S4 optional fields; older clients that omit them keep working unchanged.
            'service_method'=>['nullable','string','in:in_store,postal,collection,on_site'],
            'appointment_at'=>['nullable','date'],
            'payment_method'=>['nullable','string','max:20'],
            'postcode'=>['nullable','string','max:12'],
        ]);
        $shopId=(int)$client->ra_shop_id;
        $branchId=(int)$data['branch_id'];
        if ($client->ra_branch_id!==null && (int)$client->ra_branch_id!==$branchId) return $this->respond(['error'=>'Branch not permitted'],403);
        if (!\App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('id',$branchId)->where('ra_shop_id',$shopId)->where('is_active',1)->whereNull('deleted_at'))->exists()) return $this->respond(['error'=>'Branch not permitted'],403);
        $payload=[
            'branch_id'=>$branchId,
            'customer_name'=>trim($data['customer_name']),
            'customer_phone'=>trim($data['customer_phone']),
            'customer_email'=>isset($data['customer_email']) ? strtolower(trim($data['customer_email'])) : null,
            'device_brand'=>trim($data['device_brand']),
            'device_model'=>trim($data['device_model']),
            'issue'=>trim($data['issue']),
        ];
        $extra=[];
        if (!empty($data['service_method']) || !empty($data['appointment_at']) || !empty($data['payment_method'])) {
            $method=$data['service_method'] ?? 'in_store';
            $payload+=['service_method'=>$method,'appointment_at'=>$data['appointment_at'] ?? null,'payment_method'=>$data['payment_method'] ?? null,'postcode'=>$data['postcode'] ?? null];
            // A completed earlier request with this ID is a replay: skip re-validation (its own slot is now taken).
            $known=DB::table('ra_w123_booking_idempotency')->where('ra_shop_id',$shopId)->where('external_booking_id',$data['external_booking_id'])->whereNotNull('request_id')->exists();
            if (!$known) {
                $quote=app(\App\Services\RaServiceQuote::class)->quote($shopId,'repair',$method,['postcode'=>$data['postcode'] ?? null,'branch_id'=>$branchId]);
                if (!$quote['available']) return $this->respond(['error'=>$quote['reason']],422);
                $pay=app(\App\Services\RaPaymentMethods::class)->assertAllowed($shopId,'repair',$data['payment_method'] ?? null);
                $slot=!empty($data['appointment_at']) ? app(\App\Services\RaWebsiteSettings::class)->assertSlot($shopId,$branchId,$data['appointment_at']) : null;
                if ($method==='in_store' && !$slot) return $this->respond(['error'=>'Choose an appointment time.'],422);
                $extra=['service_method'=>$method,'appointment_at'=>$slot?->format('Y-m-d H:i:s'),'payment_method'=>$pay,
                    'payment_state'=>$pay ? \App\Services\RaPaymentMethods::stateFor($pay) : null,'fee_pence'=>$quote['fee_pence'],'fee_snapshot'=>json_encode($quote['snapshot'])];
            }
        }
        $fingerprint=hash('sha256',json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        $externalId=$data['external_booking_id'];
        // Unique (shop, external ID) protects concurrent retries; a conflicting payload returns 409.
        $inserted=DB::table('ra_w123_booking_idempotency')->insertOrIgnore([
            'ra_shop_id'=>$shopId,'external_booking_id'=>$externalId,'payload_hash'=>$fingerprint,
            'request_id'=>null,'created_at'=>now(),'updated_at'=>now()
        ]);
        if ($inserted) {
            try {
                $result=DB::transaction(function () use ($shopId,$externalId,$fingerprint,$payload,$branchId,$extra) {
                    $entry=DB::table('ra_w123_booking_idempotency')->where('ra_shop_id',$shopId)->where('external_booking_id',$externalId)->lockForUpdate()->first();
                    if (!$entry || !hash_equals($entry->payload_hash,$fingerprint)) return ['conflict'=>true];
                    if ($entry->request_id!==null) return ['id'=>$entry->request_id,'replayed'=>true];
                    if (!empty($extra['appointment_at'])) {
                        // Re-check capacity under a branch lock so two concurrent bookings cannot overfill a slot.
                        $branch=DB::table('ra_branches')->where('id',$branchId)->lockForUpdate()->first();
                        $used=DB::table('ra_public_repair_requests')->where('ra_shop_id',$shopId)->where('ra_branch_id',$branchId)
                            ->where('appointment_at',$extra['appointment_at'])->whereNotIn('status',\App\Services\RaWebsiteSettings::SLOT_FREE)->count();
                        if ($used >= (int)$branch->slot_capacity) throw ValidationException::withMessages(['appointment_at'=>'That time slot is no longer available. Please choose another.']);
                    }
                    $reference='WEB-'.strtoupper(Str::random(12));
                    $id=DB::table('ra_public_repair_requests')->insertGetId([
                        'ra_shop_id'=>$shopId,'ra_branch_id'=>$branchId,'reference'=>$reference,
                        'customer_name'=>$payload['customer_name'],'customer_phone'=>$payload['customer_phone'],
                        'customer_email'=>$payload['customer_email'],'device_brand'=>$payload['device_brand'],
                        'device_model'=>$payload['device_model'],'issue'=>$payload['issue'],
                        'status'=>'pending','created_at'=>now(),'updated_at'=>now()
                    ]+$extra);
                    DB::table('ra_w123_booking_idempotency')->where('id',$entry->id)->update(['request_id'=>$id,'updated_at'=>now()]);
                    return ['id'=>$id,'replayed'=>false,'reference'=>$reference];
                },3);
            } catch (\Throwable $e) {
                // Never strand a newly claimed idempotency key after a failed booking insert.
                DB::table('ra_w123_booking_idempotency')->where('ra_shop_id',$shopId)->where('external_booking_id',$externalId)->whereNull('request_id')->delete();
                throw $e;
            }
        } else {
            $entry=DB::table('ra_w123_booking_idempotency')->where('ra_shop_id',$shopId)->where('external_booking_id',$externalId)->first();
            if (!$entry || !hash_equals($entry->payload_hash,$fingerprint)) return $this->respond(['error'=>'External booking ID already used for different details'],409);
            if ($entry->request_id===null) return $this->respond(['error'=>'Booking in progress; retry shortly'],409);
            $result=['id'=>$entry->request_id,'replayed'=>true];
        }
        if (!empty($result['conflict'])) return $this->respond(['error'=>'External booking ID conflict'],409);
        $booking=DB::table('ra_public_repair_requests')->where('id',$result['id'])->where('ra_shop_id',$shopId)->first(['id','reference','status']);
        if (!$booking) return $this->respond(['error'=>'Booking unavailable'],503);
        if (!$result['replayed']) {
            try {
                app(\App\Services\RaBookingCopies::class)->send($shopId,$branchId,'api',(int)$booking->id,(string)$booking->reference,'repair',$payload['customer_email'],
                    ['Customer'=>$payload['customer_name'],'Phone'=>$payload['customer_phone'],'Email'=>$payload['customer_email'],
                     'Device'=>trim($payload['device_brand'].' '.$payload['device_model']),'Issue'=>$payload['issue'],
                     'Method'=>$extra['service_method'] ?? '','Appointment'=>$extra['appointment_at'] ?? '']);
            } catch (\Throwable $e) { report($e); }
        }
        return $this->respond(['data'=>['id'=>(int)$booking->id,'reference'=>$booking->reference,'status'=>$booking->status], 'meta'=>['replayed'=>(bool)$result['replayed']]],$result['replayed']?200:201);
    }
}
