<?php

namespace App\Services\Phones;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Cache, DB, Mail, URL};

/** The receipt for one payment on an account: on screen, as a PDF, and sent to them when staff press the button. */
final class MoneyPaper
{
    /** One payment with its names. $branches null: the shop was checked another way, by a signed link. */
    public static function find(int $shop, int $id, ?array $branches = null): object
    {
        return DB::table('ra_account_money as m')->join('ra_trade_accounts as a', 'a.id', '=', 'm.account_id')->leftJoin('ra_customers as c', 'c.id', '=', 'a.ra_customer_id')->leftJoin('ra_po_suppliers as s', 's.id', '=', 'a.ra_po_supplier_id')->leftJoin('ra_trade_accounts as k', 'k.id', '=', 'm.bank_account_id')->join('ra_branches as b', 'b.id', '=', 'm.ra_branch_id')->join('ra_shops as h', 'h.id', '=', 'm.ra_shop_id')
            ->where('m.ra_shop_id', $shop)->whereNull('m.removed_at')->when($branches !== null, fn ($q) => $q->whereIn('m.ra_branch_id', $branches))->where('m.id', $id)
            ->first(['m.*', DB::raw('COALESCE(c.name, s.name, a.name) as account'), 'a.ra_customer_id', 'a.ra_po_supplier_id', 'k.name as bank', 'b.name as branch', 'b.address as at', 'b.phone as branch_phone', 'h.name as shop', 'h.contact_email']) ?? abort(404);
    }

    /** @return array{phone: string, email: string} */
    public static function who(object $m): array
    {
        $a = Accounts::query((int) $m->ra_shop_id)->where('a.id', $m->account_id)->first();
        return ['phone' => (string) ($a->phone ?? ''), 'email' => (string) ($a->email ?? '')];
    }

    /** Everything the receipt says, in order. @return list<array{0: string, 1: string}> */
    public static function lines(object $m): array
    {
        $say = fn ($p) => PhoneTrade::money((int) $p);
        $out = [['Amount', $say($m->pence)], ['Paid by', Accounts::METHODS[$m->method].($m->bank && $m->direction === 'in' ? ', '.$m->bank : '')]];
        foreach (json_decode((string) $m->allocations, true) ?: [] as $x) $out[] = ['For sale #'.$x['sale'], $say($x['pence'])];
        if ($m->direction === 'in' && $m->left_pence > 0) $out[] = ['Paid in advance', $say($m->left_pence)];
        if (Invoices::settings((int) $m->ra_shop_id)->show_balance && ($a = DB::table('ra_trade_accounts')->where('id', $m->account_id)->first()))
            foreach (Accounts::lines((int) $m->ra_shop_id, $a) as $l) if (($l[6]['money'] ?? 0) === (int) $m->id) $out[] = [$l[7] < 0 ? 'Balance after, we owe' : 'Balance after, to pay', $say(abs($l[7]))];
        if ($m->note) $out[] = ['Note', $m->note];
        return $out;
    }

    public static function title(object $m): string
    {
        return $m->direction === 'in' ? 'Payment receipt' : 'Payment made';
    }

    public static function pdf(object $m): string
    {
        $p = new PhonePdf(trim($m->shop.'  Payment '.$m->id), $m->ra_customer_id ? Words::paper((int) $m->ra_shop_id, $m->ra_customer_id) : null);
        $o = Papers::top($p, (int) $m->ra_shop_id);
        $p->text(40, 790 - $o, self::title($m).' '.$m->id, 20, true);
        $p->text(555, 794 - $o, (string) $m->shop, 12, true, 'r');
        $p->text(555, 778 - $o, CarbonImmutable::parse($m->paid_on)->format('d M Y'), 9, false, 'r');
        $p->y = 762 - $o;
        $p->para(trim($m->branch."\n".$m->at."\n".$m->branch_phone), 9, false, 40, 300);
        $p->y -= 6;
        $p->para(($m->direction === 'in' ? 'Received from ' : 'Paid to ').$m->account, 11, true);
        $p->y -= 8;
        $p->table([['', 200], ['', 315, 'r']], self::lines($m), 10);
        return $p->out();
    }

    public static function file(object $m)
    {
        return response(self::pdf($m), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="payment-'.$m->id.'.pdf"', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /** The same press never sends twice. */
    public static function email(object $user, object $m, string $to, string $words, string $key): bool
    {
        $shop = (int) $m->ra_shop_id;
        \App\Support\TestCopy::stop($shop, 'phones');
        if (!Cache::add("ra-money-email:$shop:$key", 1, 86400)) return true;
        try {
            $pdf = self::pdf($m);
            Mail::raw($words, function ($x) use ($to, $m, $pdf) {
                $x->to($to)->subject(self::title($m)." $m->id from $m->shop");
                $x->from((string) config('mail.from.address'), mb_substr((string) $m->shop, 0, 100));
                if (filter_var($m->contact_email, FILTER_VALIDATE_EMAIL)) $x->replyTo($m->contact_email, (string) $m->shop);
                $x->attachData($pdf, "payment-$m->id.pdf", ['mime' => 'application/pdf']);
            });
            $ok = true;
        } catch (\Throwable $e) {
            report($e);
            $ok = false; // the mail server may still have taken it, so nothing is sent again by itself
        }
        PhoneTrade::audit($shop, (int) $user->id, 'accounts.money_emailed', ['money_id' => (int) $m->id, 'sent' => $ok]);
        return $ok;
    }

    /** The address that opens WhatsApp with the message ready. The person presses send there. */
    public static function whatsapp(object $user, object $m, string $phone): string
    {
        \App\Support\TestCopy::stop((int) $m->ra_shop_id, 'phones');
        $n = Invoices::number($phone);
        PhoneTrade::audit((int) $m->ra_shop_id, (int) $user->id, 'accounts.money_whatsapp', ['money_id' => (int) $m->id]);
        return "https://wa.me/$n?text=".rawurlencode(self::title($m)." $m->id from $m->shop. ".PhoneTrade::money((int) $m->pence).".\n".URL::temporarySignedRoute('ra.money-link', now()->addDays(60), ['id' => $m->id]));
    }
}
