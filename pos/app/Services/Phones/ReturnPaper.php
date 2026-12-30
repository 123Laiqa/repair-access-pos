<?php

namespace App\Services\Phones;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, DB, Mail, URL};

/** A bulk return as an A4 paper, and sending it to the customer or supplier when staff press the button. */
final class ReturnPaper
{
    /** One return with its names. $branches null: the shop was checked another way, by a signed link. */
    public static function find(int $shop, int $id, ?array $branches = null): object
    {
        return DB::table('ra_phone_returns as t')->leftJoin('ra_customers as c', 'c.id', '=', 't.ra_customer_id')->leftJoin('ra_po_suppliers as s', 's.id', '=', 't.ra_po_supplier_id')->join('ra_branches as b', 'b.id', '=', 't.ra_branch_id')->join('ra_shops as h', 'h.id', '=', 't.ra_shop_id')
            ->where('t.ra_shop_id', $shop)->when($branches !== null, fn ($q) => $q->whereIn('t.ra_branch_id', $branches))->where('t.id', $id)
            ->first(['t.*', 'c.name as customer', 's.name as supplier', 'b.name as branch', 'b.address as at', 'b.phone as branch_phone', 'h.name as shop', 'h.contact_email']) ?? abort(404);
    }

    /** Who it can be sent to. @return array{phone: string, email: string} */
    public static function who(int $shop, object $t): array
    {
        $w = $t->kind === 'supplier' ? DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->where('id', $t->ra_po_supplier_id)->first(['phone', 'email']) : ($t->ra_customer_id ? DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $t->ra_customer_id)->first(['phone', 'email']) : null);
        return ['phone' => (string) ($w->phone ?? ''), 'email' => (string) ($w->email ?? '')];
    }

    public static function units(int $id): Collection
    {
        return DB::table('ra_phone_return_units as x')->join('ra_serial_units as u', 'u.id', '=', 'x.ra_serial_unit_id')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->where('x.ra_phone_return_id', $id)->orderBy('x.id')->get(['x.ra_sale_id', 'x.pence', 'u.serial', 'p.name']);
    }

    public static function items(int $id): Collection
    {
        return PhoneReturns::more() ? DB::table('ra_phone_return_items')->where('ra_phone_return_id', $id)->orderBy('id')->get() : collect();
    }

    /** "3 phones, 2 accessories" */
    public static function count(object $t): string
    {
        $n = (int) $t->unit_count; $o = (int) ($t->other_count ?? 0);
        return implode(', ', array_filter([$n || !$o ? $n.($n === 1 ? ' phone' : ' phones') : '', $o ? $o.($o === 1 ? ' accessory' : ' accessories') : '']));
    }

    /** What happened with the money, in one line. */
    public static function money(object $t): string
    {
        $m = fn ($p) => PhoneTrade::money((int) $p);
        if ($t->kind === 'supplier') {
            $said = ['cash' => 'Refunded in cash: ', 'card' => 'Refunded by card: ', 'bank' => 'Refunded by bank transfer: '][$t->money ?? ''] ?? 'Credit ';
            return $said.$m($t->pence).'.'.(($t->less_pence ?? 0) ? ' Taken off: '.$m($t->less_pence).'.' : '').(($t->plus_pence ?? 0) ? ' Extra: '.$m($t->plus_pence).'.' : '');
        }
        $kept = (int) ($t->kept_pence ?? 0);
        $say = $t->money === 'split' ? 'Given back: '.implode(', ', array_filter(array_map(fn ($k, $n) => ($t->$k ?? 0) ? $n.' '.$m($t->$k) : '', ['cash_pence', 'card_pence', 'bank_pence'], ['cash', 'card', 'bank']))).'.'
            : ['account' => 'The money was kept on the customer\'s account.', 'cash' => 'Money due back was given in cash.', 'card' => 'Money due back was given by card.', 'bank' => 'Money due back was sent by bank transfer.'][$t->money];
        return $say.($kept ? ' Kept back: '.$m($kept).'.' : '').(($w = Currency::words($t->currency ?? null ? $t : null)) ? " Agreed as $w." : '');
    }

    public static function pdf(object $t): string
    {
        $sup = $t->kind === 'supplier'; $m = fn ($p) => PhoneTrade::money((int) $p); $units = self::units((int) $t->id);
        $p = new PhonePdf(trim($t->shop.'  Return '.$t->id), $sup ? null : Words::paper((int) $t->ra_shop_id, $t->ra_customer_id));
        $o = Papers::top($p, (int) $t->ra_shop_id);
        $p->text(40, 790 - $o, 'Return '.$t->id, 20, true);
        $p->text(555, 794 - $o, (string) $t->shop, 12, true, 'r');
        $p->text(555, 778 - $o, CarbonImmutable::parse($t->returned_on)->format('d M Y'), 9, false, 'r');
        $p->y = 762 - $o;
        $p->para(trim($t->branch."\n".$t->at."\n".$t->branch_phone), 9, false, 40, 300);
        $p->y -= 6;
        $p->para($sup ? 'To '.$t->supplier : 'From '.($t->customer ?: 'Walk-in customer'), 11, true);
        if ($t->reference) $p->para('Their reference '.$t->reference);
        if ($t->reason) $p->para('Why: '.$t->reason);
        $p->y -= 8;
        $p->table([['Item', 250], ['IMEI', 125], ['Sale', 60], ['Amount', 80, 'r']], $units->map(fn ($u) => [$u->name, $u->serial, $u->ra_sale_id ? '#'.$u->ra_sale_id : '', $m($u->pence)])->concat(self::items((int) $t->id)->map(fn ($x) => [$x->name.($x->quantity > 1 ? ' x '.$x->quantity : ''), '', $x->ra_sale_id ? '#'.$x->ra_sale_id : '', $m($x->pence)]))->all());
        foreach (['less_pence' => ['Taken off', '-'], 'plus_pence' => ['Extra', '']] as $c => [$n, $sign]) if ($t->$c ?? 0) { $p->room(20); $p->text(551, $p->y, $n.' '.$sign.$m($t->$c), 10, false, 'r'); $p->y -= 15; }
        $p->room(40);
        $p->text(551, $p->y, self::count($t).', '.$m($t->pence), 12, true, 'r');
        $p->y -= 20;
        $p->para(self::money($t));
        return $p->out();
    }

    public static function file(object $t)
    {
        return response(self::pdf($t), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="return-'.$t->id.'.pdf"', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /** The same press never sends twice. */
    public static function email(object $user, object $t, string $to, string $words, string $key): bool
    {
        $shop = (int) $t->ra_shop_id;
        \App\Support\TestCopy::stop($shop, 'phones');
        if (!Cache::add("ra-return-email:$shop:$key", 1, 86400)) return true;
        try {
            $pdf = self::pdf($t);
            Mail::raw($words, function ($m) use ($to, $t, $pdf) {
                $m->to($to)->subject("Return $t->id from $t->shop");
                $m->from((string) config('mail.from.address'), mb_substr((string) $t->shop, 0, 100));
                if (filter_var($t->contact_email, FILTER_VALIDATE_EMAIL)) $m->replyTo($t->contact_email, (string) $t->shop);
                $m->attachData($pdf, "return-$t->id.pdf", ['mime' => 'application/pdf']);
            });
            $ok = true;
        } catch (\Throwable $e) {
            report($e);
            $ok = false; // the mail server may still have taken it, so nothing is sent again by itself
        }
        PhoneTrade::audit($shop, (int) $user->id, 'phones.return_emailed', ['return' => (int) $t->id, 'sent' => $ok]);
        return $ok;
    }

    /** The address that opens WhatsApp with the message ready. The person presses send there. */
    public static function whatsapp(object $user, object $t, string $phone): string
    {
        \App\Support\TestCopy::stop((int) $t->ra_shop_id, 'phones');
        $n = Invoices::number($phone);
        PhoneTrade::audit((int) $t->ra_shop_id, (int) $user->id, 'phones.return_whatsapp', ['return' => (int) $t->id]);
        $lang = $t->kind === 'supplier' ? null : Words::paper((int) $t->ra_shop_id, $t->ra_customer_id);
        return "https://wa.me/$n?text=".rawurlencode(Words::say($lang, "Return $t->id from $t->shop.")."\n".URL::temporarySignedRoute('ra.return-link', now()->addDays(60), ['id' => $t->id]));
    }
}
