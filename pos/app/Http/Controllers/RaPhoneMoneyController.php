<?php

namespace App\Http\Controllers;

use App\Services\Phones\{Accounts, MoneyPaper, PhoneTrade as T};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, URL};

/** The ledger's own page, and the receipt for one payment on an account. */
class RaPhoneMoneyController extends RaPhoneAccountsController
{
    /** Pick an account and dates, then its statement opens. */
    public function ledger(Request $r)
    {
        [$shop] = $this->who($r);
        $d = $r->validate(['account' => 'nullable|string|max:300', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $id = preg_match('/#(\d+)$/', trim($d['account'] ?? ''), $m) ? (int) $m[1] : 0;
        if ($id && Accounts::query($shop)->where('a.id', $id)->exists()) return redirect()->route('ra.accounts.show', array_filter(['id' => $id, 'from' => $d['from'] ?? null, 'to' => $d['to'] ?? null]));
        if (($d['account'] ?? '') !== '') T::no('Pick the account from the list.', 'account');
        return view('ra.accounts.ledger', ['accounts' => Accounts::query($shop)->where('a.active', 1)->orderBy('name')->limit(5000)->get()]);
    }

    private function payment(Request $r, int $id): object
    {
        [$shop, $branches] = $this->who($r);
        return MoneyPaper::find($shop, $id, $branches->pluck('id')->all());
    }

    public function receipt(Request $r, int $id)
    {
        $m = $this->payment($r, $id);
        return view('ra.accounts.receipt', ['m' => $m, 'lines' => MoneyPaper::lines($m), 'who' => MoneyPaper::who($m)]);
    }

    public function receiptPdf(Request $r, int $id)
    {
        return MoneyPaper::file($this->payment($r, $id));
    }

    public function receiptEmail(Request $r, int $id)
    {
        $m = $this->payment($r, $id);
        $d = $r->validate(['to' => 'required|email|max:190', 'words' => 'required|string|max:2000', 'request_key' => 'required|uuid']);
        return MoneyPaper::email($r->user(), $m, $d['to'], $d['words'], $d['request_key']) ? back()->with('message', 'Receipt emailed to '.$d['to'].'.') : back()->withErrors(['to' => 'The email could not be sent. Check the address and try again.']);
    }

    public function receiptWhatsapp(Request $r, int $id)
    {
        $m = $this->payment($r, $id);
        return redirect()->away(MoneyPaper::whatsapp($r->user(), $m, $r->validate(['phone' => 'required|string|max:30'])['phone']));
    }

    /** The link in a WhatsApp message. Signed, so only someone who was sent it can open it, for 60 days. */
    public function receiptLink(Request $r, int $id)
    {
        abort_unless(URL::hasValidSignature($r), 404);
        $shop = (int) DB::table('ra_account_money')->where('id', $id)->value('ra_shop_id');
        abort_unless($shop && Accounts::on($shop), 404);
        return MoneyPaper::file(MoneyPaper::find($shop, $id));
    }
}
