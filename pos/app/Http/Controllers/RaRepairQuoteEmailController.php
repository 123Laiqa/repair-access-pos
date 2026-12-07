<?php

namespace App\Http\Controllers;

use App\Services\RaRepairQuoteMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Owner-controlled, once-only supplier-independent customer quote email handoff. */
final class RaRepairQuoteEmailController extends Controller
{
    private function context(Request $request, int $id, int $version): array
    {
        $user = $request->user();
        abort_unless($user && $user->ra_role === 'owner' && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed(), 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        $repair = DB::table('ra_repairs')->where('id', $id)->where('ra_shop_id', $shop)->first();
        abort_unless($repair, 404);
        abort_unless(\App\Models\RaBranch::query()->where('id', $repair->ra_branch_id)->where('ra_shop_id', $shop)->where('is_active', 1)->exists(), 403);
        $customer = DB::table('ra_customers')->where('id', $repair->ra_customer_id)->where('ra_shop_id', $shop)->first();
        abort_unless($customer, 409, 'Customer/shop does not match the repair.');
        $quote = DB::table('ra_repair_quote_versions')->where('ra_shop_id', $shop)
            ->where('ra_branch_id', $repair->ra_branch_id)->where('ra_repair_id', $id)
            ->where('version', $version)->first();
        abort_unless($quote, 404);
        abort_unless(Schema::hasTable('ra_repair_quote_email_dispatches'), 503, 'Quote email migration pending.');
        return compact('user', 'shop', 'repair', 'customer', 'quote');
    }

    public function show(Request $request, int $id, int $version)
    {
        $context = $this->context($request, $id, $version);
        $snapshot = RaRepairQuoteMail::snapshot($context);
        $history = DB::table('ra_repair_quote_email_dispatches')
            ->where('ra_shop_id', $context['shop'])->where('ra_repair_quote_version_id', $context['quote']->id)
            ->orderByDesc('id')->limit(20)->get();
        $latest = DB::table('ra_repair_quote_versions')->where('ra_shop_id', $context['shop'])
            ->where('ra_repair_id', $id)->max('version');
        $canSend = (int) $latest === $version && $context['quote']->status === 'awaiting_decision'
            && ($snapshot['template']['enabled'] ?? true)
            && !empty($snapshot['to']) && filter_var($snapshot['to'], FILTER_VALIDATE_EMAIL) !== false
            && !in_array($context['repair']->status, ['completed', 'collected', 'cancelled'], true)
            && !($context['quote']->valid_until && $context['quote']->valid_until < now('Europe/London')->toDateString())
            && !$history->contains(fn ($h) => in_array($h->status, ['queued', 'sending', 'accepted', 'delivery_unknown'], true));
        $previewHash = RaRepairQuoteMail::fingerprint($snapshot);
        return response()->view('ra.operations.repair_quote_email', compact('context', 'snapshot', 'history', 'canSend', 'previewHash'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function send(Request $request, int $id, int $version)
    {
        $data = $request->validate([
            'confirm_send' => ['required', 'accepted'],
            'preview_hash' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
        ], ['preview_hash.required' => 'Reopen the quote preview before sending.']);
        $context = $this->context($request, $id, $version);
        $snapshot = RaRepairQuoteMail::snapshot($context);
        abort_unless($snapshot['template']['enabled'] ?? true, 409, 'Repair quote email is paused for this shop.');
        if (!filter_var($snapshot['to'], FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Customer does not have a valid email address.']);
        }
        $fingerprint = RaRepairQuoteMail::fingerprint($snapshot);
        abort_unless(hash_equals($fingerprint, $data['preview_hash']), 409,
            'The recipient or quote details changed. Reopen the preview before sending.');
        $dispatchId = DB::transaction(function () use ($context, $snapshot, $fingerprint, $id, $version) {
            $r = DB::table('ra_repairs')->where('id', $id)->where('ra_shop_id', $context['shop'])->lockForUpdate()->first();
            abort_unless($r && (int) $r->ra_branch_id === (int) $snapshot['branch_id']
                && (int) $r->ra_customer_id === (int) $context['customer']->id
                && !in_array($r->status, ['completed','collected','cancelled'], true), 409);
            $q = DB::table('ra_repair_quote_versions')->where('id', $snapshot['quote_id'])
                ->where('ra_shop_id', $context['shop'])->where('ra_repair_id', $id)->lockForUpdate()->first();
            abort_unless($q && $q->status === 'awaiting_decision' && (int)$q->version === $version, 409,
                'Only the latest undecided quote can be sent.');
            $latest = DB::table('ra_repair_quote_versions')->where('ra_shop_id', $context['shop'])->where('ra_repair_id', $id)->max('version');
            abort_unless((int) $latest === $version, 409, 'Quote has a newer revision.');
            abort_unless(!$q->valid_until || $q->valid_until >= now('Europe/London')->toDateString(), 409, 'Quote has expired.');
            $fresh = $this->contextForLockedQuote($context, $r, $q);
            abort_unless(hash_equals($fingerprint, RaRepairQuoteMail::fingerprint(RaRepairQuoteMail::snapshot($fresh, true))), 409,
                'Customer or quote changed; reopen email preview.');
            $already = DB::table('ra_repair_quote_email_dispatches')->where('ra_shop_id', $context['shop'])
                ->where('ra_repair_quote_version_id', $q->id)
                ->whereIn('status', ['queued', 'sending', 'accepted', 'delivery_unknown'])->exists();
            abort_if($already, 409, 'Quote email already attempted. Check delivery history; do not resend automatically.');
            return DB::table('ra_repair_quote_email_dispatches')->insertGetId([
                'ra_shop_id' => $context['shop'], 'ra_branch_id' => $r->ra_branch_id,
                'ra_repair_id' => $id, 'ra_repair_quote_version_id' => $q->id,
                'recipient_email' => $snapshot['to'], 'snapshot_json' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'snapshot_sha256' => $fingerprint, 'status' => 'sending',
                'sent_by' => $context['user']->id, 'sending_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
        $status = RaRepairQuoteMail::sendClaimed($dispatchId, $snapshot);
        return redirect()->route('ra.quote_email.show', [$id, $version])->with('message', $status === 'accepted'
            ? 'Mail transport accepted the quote. Inbox delivery is not independently confirmed.'
            : 'Delivery outcome unknown. Check mail logs and recipient before any manual follow-up.');
    }

    private function contextForLockedQuote(array $context, object $repair, object $quote): array
    {
        $customer = DB::table('ra_customers')->where('id', $repair->ra_customer_id)
            ->where('ra_shop_id', $context['shop'])->sharedLock()->first();
        abort_unless($customer, 409);
        $context['repair'] = $repair; $context['quote'] = $quote; $context['customer'] = $customer;
        return $context;
    }
}
