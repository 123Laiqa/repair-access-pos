<?php
namespace App\Console\Commands;
use App\Services\RaRepairStatusTemplate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
class SendRaRepairStatusEmail extends Command {
 protected $signature='ra:repair-status-email {--limit=25} {--scan-only} {--retry-id= : Retry only this reviewed failed repair email}';
 protected $description='Queue and send opted-in repair status change emails; read existing events';
 public function handle(): int {
  $limit=max(1,min(100,(int)$this->option('limit')));
  $mailer=(string)config('mail.default','log');
  if(!$this->option('scan-only') && in_array($mailer,['log','array','failover','roundrobin'],true)) {
   $this->error('Email NOT SENT: MAIL_MAILER must be a real provider (e.g. smtp). Configure and verify outbound mail.');
   return 2;
  }
  $rawRetryId = $this->option('retry-id');
  $retryRequested = $rawRetryId !== null || $this->input->hasParameterOption('--retry-id', true);
  if ($retryRequested) {
   $retryId = filter_var($rawRetryId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
   if ($this->option('scan-only') || !ctype_digit((string) $rawRetryId) || $retryId === false) {
    $this->error('Retry requires one positive outbox ID and cannot be combined with scan-only.');
    return self::FAILURE;
   }
   $ids = [$retryId];
   $expected = 'failed';
  } else {
   $queued = $this->scan($limit);
   $this->info('New status emails queued: '.$queued);
   if ($this->option('scan-only')) {
    $this->warn('SCAN ONLY: no email delivery attempted.');
    return self::SUCCESS;
   }
   $ids = DB::table('ra_repair_email_outbox')->where('status','pending')
       ->orderBy('id')->limit($limit)->pluck('id');
   $expected = 'pending';
  }
  $sent=0;$failed=0;
  foreach($ids as $id) {
   $claimed=DB::table('ra_repair_email_outbox')->where('id',$id)->where('status',$expected)
      ->update(['status'=>'sending','attempts'=>DB::raw('attempts + 1'),'updated_at'=>now()]);
   if (!$claimed) {
    if ($retryRequested) {
     $this->error('That outbox item is unavailable for a failed-email retry.');
     return self::FAILURE;
    }
    continue;
   }
   $row=DB::table('ra_repair_email_outbox')->where('id',$id)->first();
   $pref=DB::table('ra_repair_email_preferences')->where('ra_repair_id',$row->ra_repair_id)
     ->where('ra_shop_id',$row->ra_shop_id)->where('ra_branch_id',$row->ra_branch_id)
     ->where('enabled',1)->where('recipient_email',$row->recipient_email)->exists();
   if(\App\Support\TestCopy::is($row->ra_shop_id)){DB::table('ra_repair_email_outbox')->where('id',$id)->update(['status'=>'cancelled','last_error'=>\App\Support\TestCopy::NO,'updated_at'=>now()]);continue;}
   $booking=($row->booking_customer_id ?? null) !== null;
   $customerId=(int) DB::table('ra_repairs')->where('id',$row->ra_repair_id)->where('ra_shop_id',$row->ra_shop_id)->value('ra_customer_id');
   if(!\App\Services\RaCustomerNotifyPrefs::allows((int) $row->ra_shop_id, $customerId ?: null, 'email')){DB::table('ra_repair_email_outbox')->where('id',$id)->update(['status'=>'cancelled','last_error'=>'Customer turned off email repair updates.','updated_at'=>now()]);continue;}
   if(!$booking && !$pref){DB::table('ra_repair_email_outbox')->where('id',$id)->update(['status'=>'cancelled','updated_at'=>now()]);continue;}
   try {
    if ($booking) {
     if (!\App\Services\RaCounterBookingEmail::deliverable($row)) {
      DB::table('ra_repair_email_outbox')->where('id',$id)->where('status','sending')->update(['status'=>'cancelled','updated_at'=>now()]);
      continue;
     }
     Mail::raw($row->body,function($m)use($row){$m->to($row->recipient_email)->subject($row->subject);});
    } else {
    $repair=DB::table('ra_repairs as r')
      ->join('ra_branches as b','b.id','=','r.ra_branch_id')
      ->join('ra_shops as s','s.id','=','r.ra_shop_id')
      ->where('r.id',$row->ra_repair_id)
      ->where('r.ra_shop_id',$row->ra_shop_id)
      ->where('r.ra_branch_id',$row->ra_branch_id)
      ->where('b.ra_shop_id',$row->ra_shop_id)
      ->first(['r.id','r.device_brand','r.device_model','b.name as branch_name','s.name as shop_name']);
    $event=DB::table('ra_repair_events')->where('id',$row->ra_repair_event_id)
      ->where('ra_repair_id',$row->ra_repair_id)->first(['old_status','new_status','created_at']);
    if(!$repair || !$event) throw new \RuntimeException('Repair/event no longer matches this outbox item');
    $statusLabel=static function($status){return ucwords(str_replace('_',' ',(string)$status));};
    $html=view('emails.ra-repair-status',[
      'reference'=>'RA-R'.$repair->id,
      'device'=>trim((string)$repair->device_brand.' '.(string)$repair->device_model),
      'oldStatus'=>$statusLabel($event->old_status),
      'newStatus'=>$statusLabel($event->new_status),
      'updatedAt'=>(string)$event->created_at,
      'shopName'=>(string)$repair->shop_name,
      'branchName'=>(string)$repair->branch_name,
      'shopMessage'=>$row->shop_message ?? null,
    ])->render();
    // Customer email designs (RA_EMAIL_DESIGNS_SENDING): the shop's picked design replaces the plain status email.
    $designKey=\App\Services\Email\RaEmailDesigns::sendingOn() ? (\App\Services\Email\RaEmailDesigns::REPAIR_STATUS[$event->new_status] ?? null) : null;
    if ($designKey) {
     if (!\App\Services\Email\RaEmailDesigns::setting((int) $row->ra_shop_id, $designKey)['enabled']) {
      DB::table('ra_repair_email_outbox')->where('id',$id)->where('status','sending')->update(['status'=>'cancelled','last_error'=>'The shop turned this email off in Customer emails.','updated_at'=>now()]);
      continue;
     }
     $customerName=(string) DB::table('ra_customers')->where('id',$customerId)->where('ra_shop_id',$row->ra_shop_id)->value('name');
     $html=\App\Services\Email\RaEmailDesigns::render((int) $row->ra_shop_id,$designKey,[
      'customer_first_name'=>trim(strtok($customerName,' ') ?: ''),'job_number'=>'RA-R'.$repair->id,
      'device_name'=>trim((string)$repair->device_brand.' '.(string)$repair->device_model),
     ])['html'];
    }
    if (!RaRepairStatusTemplate::canDeliver($row)) {
      DB::table('ra_repair_email_outbox')->where('id',$id)->where('status','sending')
        ->update(['status'=>'cancelled','updated_at'=>now()]);
      continue;
    }
    Mail::html($html,function($m)use($row){$m->to($row->recipient_email)->subject($row->subject);});
    }
    DB::table('ra_repair_email_outbox')->where('id',$id)->update(['status'=>'sent','sent_at'=>now(),'last_error'=>null,'updated_at'=>now()]);$sent++;
   } catch(\Throwable $e) {
    DB::table('ra_repair_email_outbox')->where('id',$id)->update(['status'=>'failed','last_error'=>mb_substr($e->getMessage(),0,900),'updated_at'=>now()]);$failed++;
   }
  }
  $this->info('Sent='.$sent.' Failed='.$failed.'. Failed entries require reviewed retry (not automatically resent).');
  return $failed?1:self::SUCCESS;
 }

 private function scan(int $limit): int {
  $queued=0;
  // Use a fixed high-water mark so new signups cannot extend a running scan.
  $lastPreferenceId = (int) DB::table('ra_repair_email_preferences')->max('id');
  $prefs = DB::table('ra_repair_email_preferences')
      ->where('enabled', 1)
      ->where('id', '<=', $lastPreferenceId)
      ->whereExists(function ($events) {
          $events->selectRaw('1')->from('ra_repair_events as changed')
              ->whereColumn('changed.ra_repair_id', 'ra_repair_email_preferences.ra_repair_id')
              ->whereColumn('changed.id', '>', 'ra_repair_email_preferences.last_event_id')
              ->whereNotNull('changed.old_status')
              ->whereColumn('changed.old_status', '!=', 'changed.new_status');
      })
      ->lazyById(500);
  foreach ($prefs as $candidate) {
   $queued += DB::transaction(function () use ($candidate, $limit) {
    return $this->scanPreference((int) $candidate->id, (int) $candidate->ra_shop_id, $limit);
   }, 3);
  }
  return $queued;
 }

 private function scanPreference(int $id, int $shop, int $limit): int {
   DB::table('ra_shops')->where('id', $shop)->sharedLock()->first();
   $template=RaRepairStatusTemplate::current($shop);
   if (!$template['enabled']) return 0;
   $p=DB::table('ra_repair_email_preferences')->where('id',$id)->where('ra_shop_id',$shop)
     ->where('enabled',1)->lockForUpdate()->first();
   if (!$p || !filter_var($p->recipient_email,FILTER_VALIDATE_EMAIL)) return 0;
   $queued=0;
   $r=DB::table('ra_repairs as r')->join('ra_branches as b','b.id','=','r.ra_branch_id')
    ->join('ra_shops as s','s.id','=','r.ra_shop_id')
    ->where('r.id',$p->ra_repair_id)->where('r.ra_shop_id',$p->ra_shop_id)
    ->where('r.ra_branch_id',$p->ra_branch_id)->where('b.ra_shop_id',$p->ra_shop_id)->where('s.status','approved')
    ->first(['r.id','r.slug','r.device_brand','r.device_model','s.name as shop_name','b.name as branch_name']);
   if(!$r)return 0;
   $events=DB::table('ra_repair_events')->where('ra_repair_id',$p->ra_repair_id)
    ->where('id','>',max((int)$p->last_event_id, $template['event_floor']))->whereNotNull('old_status')->whereColumn('old_status','!=','new_status')
    ->orderBy('id')->limit($limit)->get(['id','old_status','new_status','created_at']);
   foreach($events as $e) {
    $subject='Repair status update — '.$r->shop_name;
    if ($template['subject_prefix'] !== '') $subject=$template['subject_prefix'].' — '.$subject;
    // Keep a plain-text fallback in the outbox; never expose staff-only POS URLs.
    $reference='RA-R'.$r->id;
    $device=trim((string)$r->device_brand.' '.(string)$r->device_model);
    $formatStatus=static function($status){return ucwords(str_replace('_',' ',(string)$status));};
    $body="Repair Status Update\n\nReference: ".$reference."\nDevice: ".$device.
      "\nPrevious status: ".$formatStatus($e->old_status).
      "\nNew status: ".$formatStatus($e->new_status).
      "\nShop: ".$r->shop_name."\nBranch: ".$r->branch_name.
      "\nUpdated: ".$e->created_at.
      "\n\nFor questions, contact the shop directly.\nPlease do not reply with device passcodes or payment information.\n";
    if ($template['message'] !== '') $body.="\n".$template['message']."\n";
    $inserted=DB::table('ra_repair_email_outbox')->insertOrIgnore(['ra_shop_id'=>$p->ra_shop_id,
      'ra_branch_id'=>$p->ra_branch_id,'ra_repair_id'=>$p->ra_repair_id,'ra_repair_event_id'=>$e->id,
      'recipient_email'=>$p->recipient_email,'subject'=>mb_substr($subject,0,200),'body'=>$body,'shop_message'=>$template['message'] === '' ? null : $template['message'],'status'=>'pending',
      'attempts'=>0,'created_at'=>now(),'updated_at'=>now()]);
    $queued+=$inserted?1:0;
   }
   // Move cursor only after these events were inserted or previously recorded; avoid skipping beyond limited page.
   if($events->count()) DB::table('ra_repair_email_preferences')->where('id',$p->id)->where('enabled',1)
      ->update(['last_event_id'=>$events->last()->id,'updated_at'=>now()]);
  return $queued;
 }
}
