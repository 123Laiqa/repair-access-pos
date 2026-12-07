<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RaCounterBookingEmail
{
    public static function receiptDefault(int $shop): bool
    {
        return DB::table(WebsiteReceiptPreferences::TABLE)->where('ra_shop_id',$shop)
            ->where('kind','counter_book')->where('enabled',true)->exists();
    }

    public static function replay(int $shop, string $key, string $fingerprint): ?int
    {
        DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->firstOrFail();
        $record = DB::table('ra_repairs')->where('ra_shop_id',$shop)
            ->where('counter_booking_key',$key)->lockForUpdate()->first(['id','counter_booking_hash']);
        if (!$record) return null;
        abort_unless(hash_equals($record->counter_booking_hash,$fingerprint),409,'This booking form has already been used for different details.');
        return (int)$record->id;
    }

    public static function capture(Request $request, int $shop, int $branch, int $customerId, int $ticket,
        int $event, array $data, string $shopName): void
    {
        $receipt = (bool)($data['booking_email_receipt'] ?? false);
        $updates = (bool)($data['repair_status_consent'] ?? false);
        if (!$receipt && !$updates) return;
        $email = trim((string)($data['customer_email'] ?? ''));
        // An address is optional for a basic counter booking. Future updates require a named destination.
        if ($email === '' && !$updates) return;
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['customer_email'=>'Confirm the customer’s valid email for repair updates, or leave updates unticked.']);
        }
        $customer = DB::table('ra_customers')->where('ra_shop_id',$shop)->where('id',$customerId)
            ->lockForUpdate()->firstOrFail();
        $saved = trim((string)$customer->email);
        if ($saved === '') {
            app(RaCustomerRecords::class)->save($request,$customerId,['name'=>$customer->name,'email'=>$email]);
        } elseif (strcasecmp($saved,$email) !== 0) {
            throw ValidationException::withMessages(['customer_email'=>'The address differs from this customer’s saved email. Review their contact record before sending.']);
        } else {
            $email = $saved;
        }
        $scope = ['ra_shop_id'=>$shop,'ra_branch_id'=>$branch,'ra_repair_id'=>$ticket];
        $now = now();
        if ($updates) {
            DB::table('ra_repair_email_preferences')->insert($scope+[
                'ra_customer_id'=>$customerId,'recipient_email'=>$email,'enabled'=>true,'last_event_id'=>$event,
                'consent_recorded_by'=>$request->user()->id,'consent_at'=>$now,'created_at'=>$now,'updated_at'=>$now,
            ]);
        }
        if ($receipt) {
            DB::table('ra_repair_email_outbox')->insert($scope+[
                'ra_repair_event_id'=>$event,'booking_customer_id'=>$customerId,'recipient_email'=>$email,
                'subject'=>mb_substr('Repair booking confirmation — '.$shopName,0,200),
                'body'=>"Your repair has been booked at ".$shopName.".\n\nRepair reference: RA-R".$ticket."\nPlease quote this reference when contacting the shop.",
                'status'=>'pending','attempts'=>0,'created_at'=>$now,'updated_at'=>$now,
            ]);
        }
    }

    public static function deliverable(object $row): bool
    {
        return DB::table('ra_repairs as r')->join('ra_customers as c',function($join) {
            $join->on('c.id','=','r.ra_customer_id')->on('c.ra_shop_id','=','r.ra_shop_id');
        })->join('ra_repair_events as e','e.ra_repair_id','=','r.id')
            ->join('ra_shops as s','s.id','=','r.ra_shop_id')
            ->where('r.id',$row->ra_repair_id)->where('r.ra_shop_id',$row->ra_shop_id)
            ->where('r.ra_branch_id',$row->ra_branch_id)->where('s.status','approved')
            ->where('c.id',$row->booking_customer_id)->whereRaw('TRIM(c.email) = ?',[$row->recipient_email])
            ->where('e.id',$row->ra_repair_event_id)->whereNull('e.old_status')->where('e.new_status','pending')->exists();
    }
}
