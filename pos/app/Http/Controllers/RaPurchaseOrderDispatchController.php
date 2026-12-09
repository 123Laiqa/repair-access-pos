<?php

namespace App\Http\Controllers;

use App\Mail\RaPurchaseOrderSupplierMail;
use App\Services\RaPurchaseOrderPresentation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Mail};
use Illuminate\Support\Str;

final class RaPurchaseOrderDispatchController extends Controller
{
    public function __construct(private RaPurchaseOrderPresentation $presentation) {}

    public function preview(Request $request, int $id)
    {
        $context = $this->presentation->context($request, $id);
        $request->validate(['cover_note' => 'nullable|string|max:1000']);
        $coverNote = RaPurchaseOrderPresentation::coverNote($request->query('cover_note'));
        $snapshot = $this->presentation->snapshot($context, $coverNote);
        $latest = $this->previousAttempt((int) $context['shop']->id, $id);
        return response()->view('ra.operations.purchase_order_dispatch', $context + ['snapshot' => $snapshot,
            'snapshotHash' => $this->presentation->hash($snapshot), 'dispatch' => null, 'previous' => $latest,
            'dispatchKey' => (string) Str::uuid(), 'canSend' => $this->canSend(), 'coverNote' => $coverNote,
            'mailReadiness' => $this->mailReadiness(),
            'supplierEmailValid' => (bool) filter_var($snapshot['supplier']['email'], FILTER_VALIDATE_EMAIL)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function print(Request $request, int $id)
    {
        $context = $this->presentation->context($request, $id);
        return response()->view('ra.operations.purchase_order_print', ['snapshot' => $this->presentation->snapshot($context)])
            ->header('Cache-Control', 'private, no-store');
    }

    private function previousAttempt(int $shopId, int $orderId, ?int $excluding = null): ?object
    {
        return DB::table('ra_purchase_order_dispatches')->where('ra_shop_id', $shopId)->where('ra_purchase_order_id', $orderId)
            ->whereIn('status', ['sending', 'accepted', 'delivery_unknown'])->when($excluding, fn ($query) => $query->where('id', '<>', $excluding))
            ->orderByDesc('id')->first();
    }

    private function reviewPrevious(?object $previous, ?int $reviewedId, bool $confirmed): void
    {
        abort_if($previous?->status === 'sending', 409, 'A supplier email has started sending. Check its outcome before preparing another attempt.');
        abort_unless(!$previous || ($confirmed && $reviewedId === (int) $previous->id), 409,
            'Review the previous supplier email and confirm that a new attempt is needed.');
    }

    private function audit(Request $request, int $shopId, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $request->user()->id,
            'action' => $action, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function prepare(Request $request, int $id)
    {
        $data = $request->validate(['dispatch_key' => 'required|uuid', 'snapshot_sha256' => 'required|string|regex:/^[a-f0-9]{64}$/D',
            'reviewed_previous_dispatch_id' => 'nullable|integer|min:1', 'review_confirmed' => 'sometimes|accepted',
            'cover_note' => 'nullable|string|max:1000']);
        $data['dispatch_key'] = strtolower($data['dispatch_key']);
        $data['cover_note'] = RaPurchaseOrderPresentation::coverNote($data['cover_note'] ?? null);
        $this->presentation->context($request, $id);
        try {
        $result = DB::transaction(function () use ($request, $id, $data) {
            $context = $this->presentation->context($request, $id, true);
            $shop = (int) $context['shop']->id;
            $reviewedId = isset($data['reviewed_previous_dispatch_id']) ? (int) $data['reviewed_previous_dispatch_id'] : null;
            $reviewed = $request->boolean('review_confirmed');
            $hashInput = [$id, $data['snapshot_sha256'], $reviewedId, $reviewed];
            if ($data['cover_note'] !== null) $hashInput[] = $data['cover_note'];
            $requestHash = hash('sha256', json_encode($hashInput, JSON_THROW_ON_ERROR));
            $prior = DB::table('ra_purchase_order_dispatches')->where('ra_shop_id', $shop)->where('dispatch_key', $data['dispatch_key'])->first();
            if ($prior) {
                abort_unless((int) $prior->ra_purchase_order_id === $id && hash_equals($prior->request_hash, $requestHash), 409,
                    'This email preparation key was already used for different details.');
                return (int) $prior->id;
            }
            abort_unless($context['o']->status === 'submitted', 409, 'Submit the purchase order before preparing a supplier email.');
            $snapshot = $this->presentation->snapshot($context, $data['cover_note']);
            abort_unless($snapshot['lines'] && filter_var($snapshot['supplier']['email'], FILTER_VALIDATE_EMAIL), 422,
                'The purchase order needs items and a valid saved supplier email address.');
            abort_unless($this->presentation->validSavedSnapshot($snapshot), 409,
                'Purchase-order details need an integrity review before an email is prepared.');
            $hash = $this->presentation->hash($snapshot);
            abort_unless(hash_equals($hash, $data['snapshot_sha256']), 409, 'The purchase order or supplier changed. Review a fresh preview.');
            $this->reviewPrevious($this->previousAttempt($shop, $id), $reviewedId, $reviewed);
            $dispatchId = DB::table('ra_purchase_order_dispatches')->insertGetId([
                'ra_shop_id' => $shop, 'ra_branch_id' => $context['branch']->id, 'ra_purchase_order_id' => $id,
                'ra_po_supplier_id' => $context['supplier']->id, 'created_by' => $request->user()->id,
                'dispatch_key' => $data['dispatch_key'], 'request_hash' => $requestHash,
                'recipient_email' => $snapshot['supplier']['email'], 'snapshot' => $this->presentation->encode($snapshot),
                'snapshot_sha256' => $hash, 'status' => 'prepared', 'reviewed_previous_dispatch_id' => $reviewedId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit($request, $shop, 'po.email_prepared', ['purchase_order_id' => $id, 'dispatch_id' => $dispatchId,
                'cover_note' => $data['cover_note'] !== null,
                'supplier_id' => $context['supplier']->id, 'reviewed_previous_dispatch_id' => $reviewedId, 'message_sent' => false]);
            return (int) $dispatchId;
        }, 3);
        } catch (UniqueConstraintViolationException $error) {
            abort(409, 'This email preparation key was already used. Review the existing attempt or open a new preview.');
        }
        return redirect()->route('ra.po.dispatch.show', [$id, $result])->with('message', 'Supplier email prepared. Nothing has been sent.');
    }

    private function dispatch(array $context, int $dispatchId, bool $lock = false): object
    {
        $dispatch = DB::table('ra_purchase_order_dispatches')->where('ra_shop_id', $context['shop']->id)
            ->where('ra_purchase_order_id', $context['o']->id)->where('ra_branch_id', $context['branch']->id)->where('id', $dispatchId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($dispatch, 404);
        return $dispatch;
    }

    private function savedSnapshot(object $dispatch): array
    {
        try {
            $snapshot = json_decode($dispatch->snapshot, true, 512, JSON_THROW_ON_ERROR);
            abort_unless(is_array($snapshot) && $this->presentation->validSavedSnapshot($snapshot)
                && ($snapshot['shop_id'] ?? null) === (int) $dispatch->ra_shop_id
                && ($snapshot['branch_id'] ?? null) === (int) $dispatch->ra_branch_id
                && ($snapshot['purchase_order_id'] ?? null) === (int) $dispatch->ra_purchase_order_id
                && ($snapshot['supplier']['id'] ?? null) === (int) $dispatch->ra_po_supplier_id
                && ($snapshot['supplier']['email'] ?? null) === $dispatch->recipient_email
                && hash_equals($dispatch->snapshot_sha256, $this->presentation->hash($snapshot)), 409, 'Saved supplier email needs an integrity review.');
            return $snapshot;
        } catch (\JsonException $error) {
            abort(409, 'Saved supplier email needs an integrity review.');
        }
    }

    public function show(Request $request, int $id, int $dispatch)
    {
        $context = $this->presentation->context($request, $id);
        $saved = $this->dispatch($context, $dispatch);
        return response()->view('ra.operations.purchase_order_dispatch', $context + ['snapshot' => $this->savedSnapshot($saved),
            'snapshotHash' => $saved->snapshot_sha256, 'dispatch' => $saved, 'previous' => null,
            'dispatchKey' => $saved->dispatch_key, 'canSend' => $this->canSend(), 'supplierEmailValid' => true,
            'mailReadiness' => $this->mailReadiness(),
            'canReviewUnknown' => $request->user()->ra_role === 'owner' && $saved->status === 'sending'
                && $saved->sending_at && Carbon::parse($saved->sending_at)->lte(now()->subMinutes(10))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function emailDraft(Request $request, int $id, int $dispatch)
    {
        $context = $this->presentation->context($request, $id);
        $saved = $this->dispatch($context, $dispatch);
        $snapshot = $this->savedSnapshot($saved);
        $body = view('ra.operations.purchase_order_email_text', compact('snapshot'))->render();
        $subject = '=?UTF-8?B?'.base64_encode('Purchase order '.$snapshot['reference'].' — '.$snapshot['shop_name']).'?=';
        $contents = 'To: '.$saved->recipient_email."\r\nSubject: ".$subject."\r\nX-Unsent: 1\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            .chunk_split(base64_encode($body), 76, "\r\n");
        $filename = preg_replace('/[^A-Za-z0-9_-]/', '_', $snapshot['reference']).'-supplier-email-draft.eml';
        return response($contents, 200, ['Content-Type' => 'message/rfc822', 'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store']);
    }

    public function send(Request $request, int $id, int $dispatch)
    {
        $data = $request->validate(['dispatch_key' => 'required|uuid', 'snapshot_sha256' => 'required|string|regex:/^[a-f0-9]{64}$/D',
            'confirm_send' => 'required|accepted']);
        $data['dispatch_key'] = strtolower($data['dispatch_key']);
        $this->presentation->context($request, $id);
        $claim = DB::transaction(function () use ($request, $id, $dispatch, $data) {
            $context = $this->presentation->context($request, $id, true);
            $saved = $this->dispatch($context, $dispatch, true);
            abort_unless(hash_equals($saved->dispatch_key, $data['dispatch_key'])
                && hash_equals($saved->snapshot_sha256, $data['snapshot_sha256']), 409, 'Supplier email confirmation does not match the saved preview.');
            $snapshot = $this->savedSnapshot($saved);
            // Any replay after the claim returns its existing outcome, never another send.
            if ($saved->status !== 'prepared') return ['claimed' => false];
            abort_unless($this->canSend(), 409, 'Supplier email sending is unavailable. Download the email draft or print the purchase order.');
            abort_unless($context['o']->status === 'submitted'
                && hash_equals($saved->snapshot_sha256, $this->presentation->hash($this->presentation->snapshot($context, $snapshot['cover_note'] ?? null))), 409,
                'The purchase order or saved supplier contact changed. Prepare and review a fresh email.');
            $this->reviewPrevious($this->previousAttempt((int) $context['shop']->id, $id, $dispatch),
                $saved->reviewed_previous_dispatch_id === null ? null : (int) $saved->reviewed_previous_dispatch_id,
                $saved->reviewed_previous_dispatch_id !== null);
            DB::table('ra_purchase_order_dispatches')->where('id', $dispatch)->update([
                'status' => 'sending', 'sent_by' => $request->user()->id, 'sending_at' => now(), 'updated_at' => now()]);
            $this->audit($request, (int) $context['shop']->id, 'po.email_sending', ['purchase_order_id' => $id, 'dispatch_id' => $dispatch]);
            return ['claimed' => true, 'shop_id' => (int) $context['shop']->id, 'snapshot' => $snapshot];
        }, 3);
        if ($claim['claimed']) {
            // No database transaction encloses the external transport operation.
            // Do not retry this hand-off: a timeout may occur after acceptance.
            try {
                $sent = Mail::mailer(config('mail.default'))->send(new RaPurchaseOrderSupplierMail($claim['snapshot']));
                if (!$sent instanceof SentMessage) throw new \RuntimeException('No transport acceptance result.');
                $messageId = mb_substr((string) $sent->getMessageId(), 0, 255);
            } catch (\Throwable $error) {
                $this->finish($request, $claim['shop_id'], $id, $dispatch, 'delivery_unknown', null);
                return redirect()->route('ra.po.dispatch.show', [$id, $dispatch])
                    ->with('message', 'Delivery outcome is unknown. Check the supplier and mail records before preparing another attempt.');
            }
            $this->finish($request, $claim['shop_id'], $id, $dispatch, 'accepted', $messageId);
        }
        return redirect()->route('ra.po.dispatch.show', [$id, $dispatch]);
    }

    public function reviewUnknown(Request $request, int $id, int $dispatch)
    {
        $data = $request->validate(['reason' => 'required|string|min:10|max:1000', 'confirm_review' => 'required|accepted']);
        $this->presentation->context($request, $id);
        abort_unless($request->user()->ra_role === 'owner', 403);
        DB::transaction(function () use ($request, $id, $dispatch, $data) {
            $context = $this->presentation->context($request, $id, true);
            $saved = $this->dispatch($context, $dispatch, true);
            if ($saved->status === 'delivery_unknown' && $saved->error_code === 'manually_recorded_unknown') return;
            abort_unless($saved->status === 'sending' && $saved->sending_at
                && Carbon::parse($saved->sending_at)->lte(now()->subMinutes(10)), 409,
                'Only an unresolved send started at least ten minutes ago can be reviewed this way.');
            DB::table('ra_purchase_order_dispatches')->where('id', $dispatch)->update([
                'status' => 'delivery_unknown', 'error_code' => 'manually_recorded_unknown', 'unknown_at' => now(), 'updated_at' => now()]);
            $this->audit($request, (int) $context['shop']->id, 'po.email_outcome_reviewed', [
                'purchase_order_id' => $id, 'dispatch_id' => $dispatch, 'reason' => trim($data['reason']),
                'recorded_outcome' => 'delivery_unknown', 'message_resent' => false, 'delivery_confirmed' => false]);
        }, 3);
        return redirect()->route('ra.po.dispatch.show', [$id, $dispatch])
            ->with('message', 'Unknown delivery outcome recorded after your review. Nothing was resent.');
    }

    private function finish(Request $request, int $shop, int $order, int $dispatch, string $status, ?string $messageId): void
    {
        DB::transaction(function () use ($request, $shop, $order, $dispatch, $status, $messageId) {
            $changed = DB::table('ra_purchase_order_dispatches')->where('id', $dispatch)->where('ra_shop_id', $shop)->where('status', 'sending')
                ->update(['status' => $status, 'transport_message_id' => $messageId,
                    'error_code' => $status === 'delivery_unknown' ? 'transport_outcome_unknown' : null,
                    $status === 'accepted' ? 'accepted_at' : 'unknown_at' => now(), 'updated_at' => now()]);
            abort_unless($changed === 1, 409, 'The sending outcome needs a manual review. Do not resend automatically.');
            $this->audit($request, $shop, 'po.email_'.$status, ['purchase_order_id' => $order, 'dispatch_id' => $dispatch,
                'transport_accepted' => $status === 'accepted', 'supplier_delivery_confirmed' => false]);
        });
    }

    private function canSend(): bool
    {
        return $this->mailReadiness()['can_send'];
    }

    /** Configuration description only: never opens a transport or tests a server. */
    private function mailReadiness(): array
    {
        $name = config('mail.default');
        $transport = is_string($name) && $name !== '' ? config('mail.mailers.'.$name.'.transport') : null;
        $sender = config('mail.from.address');
        $senderValid = is_string($sender) && (bool) filter_var($sender, FILTER_VALIDATE_EMAIL);
        $labels = ['smtp' => 'SMTP', 'sendmail' => 'Sendmail', 'ses' => 'Amazon SES', 'ses-v2' => 'Amazon SES',
            'postmark' => 'Postmark', 'resend' => 'Resend', 'mailgun' => 'Mailgun', 'array' => 'Isolated test transport',
            'log' => 'Log only', 'failover' => 'Fallback transport', 'roundrobin' => 'Rotating transport'];
        $testOnly = $transport === 'array' && app()->environment('testing');
        $delivering = in_array($transport, ['smtp', 'sendmail', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'], true);
        $actions = (bool) config('ra_financial.actions_enabled', false);
        $available = $actions && $senderValid && ($testOnly || $delivering);
        if (!$actions) {
            $status = 'Sending disabled';
            $detail = 'Financial actions are disabled for this installation. You can prepare and download an email draft without sending.';
        } elseif (!$senderValid) {
            $status = 'Sender configuration needed';
            $detail = 'A valid outgoing sender address must be configured before sending. Ask the installation administrator; no credentials are entered on this page.';
        } elseif ($testOnly) {
            $status = 'Test transport only';
            $detail = 'This environment retains test messages in memory. It does not deliver email to the supplier.';
        } elseif (!$delivering) {
            $status = 'Outgoing delivery unavailable';
            $detail = 'The configured transport is not enabled for supplier delivery. Download the email draft or print the purchase order.';
        } else {
            $status = 'Configured for a send attempt';
            $detail = 'Configuration permits an attempt after your confirmation. No connection or delivery test has been performed on this page; supplier delivery remains unverified.';
        }
        return ['can_send' => $available, 'status' => $status, 'detail' => $detail,
            'sender' => $senderValid ? $sender : null,
            'transport_label' => is_string($transport) ? ($labels[$transport] ?? 'Unsupported transport') : 'Not configured',
            'delivery_verified' => false];
    }
}
