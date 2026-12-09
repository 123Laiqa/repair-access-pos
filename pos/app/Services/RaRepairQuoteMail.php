<?php

namespace App\Services;

use App\Services\WebsiteReceiptPreferences as Receipts;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\{DB, Mail, Schema};

final class RaRepairQuoteMail
{
    public static function snapshot(array $context, bool $lockTemplate = false): array
    {
        $r = $context['repair']; $c = $context['customer']; $q = $context['quote'];
        $snapshot = [
            'shop_id' => (int) $context['shop'], 'branch_id' => (int) $r->ra_branch_id,
            'repair_id' => (int) $r->id, 'quote_id' => (int) $q->id, 'version' => (int) $q->version,
            'to' => trim((string) ($c->email ?? '')),
            'customer_name' => trim((string) ($c->name ?? 'Customer')),
            'device' => trim((string) ($r->device_brand ?? '').' '.(string) ($r->device_model ?? '')),
            'amount_pence' => (int) $q->amount_pence,
            'description' => (string) $q->description,
            'valid_until' => $q->valid_until,
            'reference' => 'RA-R'.$r->id,
        ];
        // Existing manually confirmed quotes also work on shops without website templates.
        if (Schema::hasTable(Receipts::TABLE)) {
            $template = Receipts::row($context['shop'], 'quote', $lockTemplate);
            unset($template['issue_on_save']);
            if ($template['revision'] > 0) {
                $template['enabled'] = $template['enabled'] && RaShopFeatures::allows($context['shop'], Receipts::FEATURE);
                $snapshot['template'] = $template;
            }
        }
        return $snapshot;
    }

    public static function fingerprint(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public static function sendClaimed(int $dispatchId, array $snapshot): string
    {
        $status = 'delivery_unknown'; $messageId = null;
        try {
            $subject = 'Repair quotation '.$snapshot['reference'].' (version '.$snapshot['version'].')';
            $body = view('ra.operations.repair_quote_email_text', ['snapshot' => $snapshot])->render();
            if (($snapshot['template']['subject_prefix'] ?? '') !== '') {
                $subject = $snapshot['template']['subject_prefix'].' '.$subject;
            }
            if (($snapshot['template']['message'] ?? '') !== '') {
                $body = rtrim($body)."\n\n".$snapshot['template']['message'];
            }
            $sent = Mail::mailer(config('mail.default'))->raw($body, static function ($m) use ($snapshot, $subject) {
                $m->to($snapshot['to'])->subject($subject);
            });
            if ($sent instanceof \Illuminate\Mail\SentMessage) {
                $status = 'accepted'; $messageId = mb_substr((string) $sent->getMessageId(), 0, 255);
            }
        } catch (\Throwable $ignored) {
            // Transport may have accepted the message before an exception. Do not retry automatically.
        }
        DB::table('ra_repair_quote_email_dispatches')->where('id', $dispatchId)->where('status', 'sending')
            ->update(['status' => $status, 'transport_message_id' => $messageId,
                'finished_at' => now(), 'updated_at' => now()]);
        return $status;
    }
}
