<?php

namespace App\Services;

use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;

/** What the page after Stripe or Klarna shows on a test website. Reads the saved, verified order only; never the address bar. */
final class RaPaymentStatusPage
{
    /** @param string $state Stripe's answer from RaCollectionOnlinePay::confirm() */
    public static function data(object $row, string $state, bool $cancelled): array
    {
        $p = RaCollectionOnlinePay::snapshot($row);
        $d = json_decode($row->details, true, 512, JSON_THROW_ON_ERROR);
        if (in_array($p['status'], ['paid', 'expired'], true)) $state = $p['status'];
        elseif ($cancelled && $state === 'pending') $state = 'cancelled';
        $total = (int) $row->total_pence;
        $paid = $state === 'paid' ? (int) $p['paid_pence'] : 0;
        $repair = $row->kind === 'repair';
        $method = $d['method'] ?? 'store';
        $lines = array_filter([
            'Branch' => (string) DB::table('ra_branches')->where('ra_shop_id', $row->ra_shop_id)->where('id', $row->ra_branch_id)->value('name'),
            $repair ? 'Repair' : 'Items' => $repair ? trim(($d['brand'] ?? '').' '.($d['model'] ?? '').' · '.($d['service'] ?? ''), ' ·')
                : implode(', ', array_map(fn ($i) => $i['qty'].' × '.$i['name'], $d['items'] ?? [])),
            'Requested time' => $repair && ($d['visit'] ?? '') !== 'walk-in' ? (string) ($d['visit'] ?? '') : '',
            'Total' => self::money($total),
        ], fn ($v) => $v !== '');
        $lines += match ($state) {
            'paid' => ['Paid online' => self::money($paid), 'Balance' => self::money($total - $paid), 'Payment' => $paid === $total ? 'Paid' : 'Part paid'],
            'expired' => ['Payment' => 'Not paid'],
            'cancelled' => ['Payment' => 'Not paid'],
            default => ['Payment' => 'Being checked'],
        };
        $next = match (true) {
            $state === 'expired' => $repair ? 'No repair has been arranged and no payment was taken. Please start a new booking.' : 'No payment was taken and your items have been released. Please start a new order.',
            $state === 'cancelled' => ($repair ? 'Your repair is not booked yet.' : 'Your order is not placed yet.').' Go back to the website to choose another way to pay.',
            $state !== 'paid' => 'We are checking your payment with the payment provider. Please do not pay a second time.',
            !$repair => $method === 'delivery' ? 'The shop will let you know when your order is dispatched.' : 'The shop will let you know when your order is ready to collect.',
            $method === 'collect' => 'Your collection time is requested, not confirmed. The shop will contact you to agree the collection.',
            $method === 'postal' => 'The shop will contact you with posting instructions. Please do not send your device until then.',
            $method === 'home' => 'The shop will contact you to arrange the home visit.',
            default => 'The shop will contact you to confirm your preferred visit.',
        };
        // Said only when the mail server accepted it. Every other state just asks the customer to keep the reference.
        $email = $state !== 'paid' ? null : match ($row->email_state) {
            'accepted' => 'Your confirmation was sent to your email address.',
            'disabled' => 'Keep your reference to check your request.',
            default => 'Your confirmation email has not been sent yet. Keep your reference to check your request.',
        };
        return ['state' => $state, 'ref' => $row->reference, 'mode' => $p['mode'], 'shop' => StorefrontTenant::publicProfile()['name'],
            'lines' => $lines, 'next' => $next, 'email' => $email,
            'title' => ['paid' => 'Payment received', 'expired' => 'Payment expired', 'cancelled' => 'Payment not completed'][$state] ?? 'Payment not confirmed yet',
            // While a payment is open, Check status asks Stripe again. Afterwards it opens the request tracker.
            'status' => $state === 'paid' ? '/#/status' : '/shop-paid.php?ref='.rawurlencode($row->reference)];
    }

    private static function money(int $pence): string { return '£'.number_format($pence / 100, 2); }
}
