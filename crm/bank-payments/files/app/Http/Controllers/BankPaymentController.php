<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\BankPayments;
use Illuminate\Http\Request;

/** People with finance access only (see routes). Received starts the shop's top-up or plan in the POS. */
final class BankPaymentController extends Controller
{
    private const PRIVATE = ['Cache-Control' => 'no-store, private'];

    public function index(Request $r)
    {
        $a = BankPayments::call('GET');
        return response()->view('bank-payments.index', ['data' => $a?->status() === 200 ? $a->json() : null, 'done' => $r->query('show') === 'done'], 200, self::PRIVATE);
    }

    public function picture(Request $r, int $payment, int $picture)
    {
        $a = BankPayments::call('GET', "/$payment/picture/$picture");
        abort_unless($a?->status() === 200 && str_starts_with((string) $a->header('Content-Type'), 'image/jpeg'), 404);
        AuditLog::record('bank_payment.picture_opened', null, ['payment' => $payment], $r->user());
        return response($a->body(), 200, self::PRIVATE + ['Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function decide(Request $r, int $payment)
    {
        $d = $r->validate(['answer' => 'required|in:received,not_received']);
        $a = BankPayments::call('POST', "/$payment", $d + ['by' => mb_substr((string) $r->user()->name, 0, 120)]);
        // The POS may have done it before the answer was lost, so the person looks first. Pressing again never pays twice.
        if ($a?->status() !== 200) return back()->with('error', 'The POS did not confirm this. Check the list below before you press again.');
        AuditLog::record('bank_payment.'.$d['answer'], null, ['payment' => $payment], $r->user());
        return back()->with('ok', (string) $a->json('said'));
    }
}
