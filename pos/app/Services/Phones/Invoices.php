<?php

namespace App\Services\Phones;

use App\Services\RaRetailDocuments;
use Illuminate\Support\Facades\{DB, Mail, Schema, URL};

/** A sale as a PDF invoice or an Excel list of its IMEIs, and sending either to the customer when staff press the button. */
final class Invoices
{
    public static function settings(int $shop): object
    {
        return (Schema::hasTable('ra_trade_settings') ? DB::table('ra_trade_settings')->where('ra_shop_id', $shop)->first() : null)
            ?? (object) ['bank_details' => null, 'payment_note' => null, 'invoice_terms' => null, 'receipt_terms' => null, 'show_balance' => 1];
    }

    /** @return array{0: array, 1: ?object, 2: ?object} the saved document, the bulk sale's extras and the customer's account */
    private static function sale(int $shop, int $sale): array
    {
        $s = DB::table('ra_sales')->where('ra_shop_id', $shop)->where('id', $sale)->first();
        abort_unless($s, 404);
        return [app(RaRetailDocuments::class)->saleForDisplay($shop, $sale), PhoneSale::forSale($sale), Accounts::forCustomer($shop, $s->ra_customer_id)];
    }

    /** The language of this sale's papers. */
    private static function lang(int $shop, int $sale): ?string
    {
        return Words::paper($shop, DB::table('ra_sales')->where('ra_shop_id', $shop)->where('id', $sale)->value('ra_customer_id'));
    }

    private static function line(int $shop, int $sale, array $d): string
    {
        return Words::say(self::lang($shop, $sale), 'Invoice '.$d['document_number'].' from '.$d['seller']['name'].'. Total '.PhoneTrade::money((int) $d['totals']['gross_pence']).'.')."\n".self::link($sale);
    }

    /** How the sale was paid when it was made, in words. */
    public static function ways(array $d): string
    {
        $say = ['cash' => 'Cash', 'card_recorded' => 'Card', 'card' => 'Card', 'bank_transfer_recorded' => 'Bank transfer', 'on_account' => 'On account'];
        $of = ($d['payment']['version'] ?? null) === 2 ? array_column($d['payment']['tenders'] ?? [], 'method') : array_filter([(string) ($d['payment']['method'] ?? '')]);
        $out = array_values(array_unique(array_map(fn ($m) => $say[$m] ?? ucfirst(str_replace('_', ' ', $m)), $of)));
        if ((int) $d['totals']['gross_pence'] > (int) $d['payment']['paid_pence'] && !in_array('On account', $out, true)) $out[] = 'On account';
        return implode(', ', $out) ?: 'Nothing to pay';
    }

    /** Who a sale's invoice would go to. */
    public static function to(int $shop, int $sale): object
    {
        $s = DB::table('ra_sales as s')->leftJoin('ra_customers as c', 'c.id', '=', 's.ra_customer_id')->where('s.ra_shop_id', $shop)->where('s.id', $sale)->first(['s.id', 's.ra_customer_id', 'c.name', 'c.phone', 'c.email']) ?? abort(404);
        $a = Accounts::forCustomer($shop, $s->ra_customer_id);
        $s->grp = (string) ($a->whatsapp_group ?? '');
        $s->language = (string) ($a->language ?? '');
        return $s;
    }

    /** Extra lines under an invoice's totals: balances, bank details, notes and terms. */
    public static function under(int $shop, int $sale): array
    {
        $x = PhoneSale::forSale($sale);
        $set = self::settings($shop);
        $own = in_array($x->currency ?? '', ['USD', 'EUR'], true) ? PhoneRules::shop($shop)['bank_'.strtolower($x->currency)] : ''; // agreed in dollars or euros, paid to that account
        return ['balance' => $x && $set->show_balance && isset($x->balance_after_pence) ? [(int) $x->balance_before_pence, (int) $x->balance_after_pence] : null, 'bank' => $x->own_bank ?? ($own ?: $set->bank_details), 'payment_note' => $set->payment_note, 'terms' => $x->own_terms ?? $set->invoice_terms, 'receipt_terms' => $set->receipt_terms];
    }

    public static function pdf(int $shop, int $sale): string
    {
        [$d, $x, $a] = self::sale($shop, $sale);
        $m = fn (int $p) => PhoneTrade::money($p);
        $u = self::under($shop, $sale);
        $p = new PhonePdf(trim($d['seller']['name'].'  Invoice '.$d['document_number']), Words::paper($shop, $a?->ra_customer_id));
        $o = Papers::top($p, $shop); // a logo pushes the first lines down
        $p->text(40, 800 - $o, (string) $d['seller']['name'], 17, true);
        $p->text(555, 802 - $o, $d['has_margin'] ? 'Margin scheme invoice' : (PhoneRules::shop($shop)['invoice_title'] ?: 'Invoice'), 13, true, 'r');
        $p->text(555, 785 - $o, (string) $d['document_number'], 10, false, 'r');
        $p->text(555, 771 - $o, \Carbon\Carbon::parse($d['issued_at'])->format('j F Y'), 10, false, 'r');
        $p->text(555, 757 - $o, 'Payment: '.self::ways($d), 10, false, 'r');
        $left = array_merge(PhonePdf::wrap(implode("\n", array_filter([$d['seller']['branch_name'], $d['seller']['address'], $d['seller']['phone']])), 250, 9), $d['seller']['vat_number'] ? ['VAT number '.$d['seller']['vat_number']] : []);
        foreach ($left as $n => $l) $p->text(40, 784 - $o - $n * 12, $l);
        $y = min(733, 784 - count($left) * 12 - 14) - $o;
        $p->line($y + 12);
        $p->text(40, $y - 4, 'Invoice to', 8, true, 'l', 0.4);
        $to = PhonePdf::wrap(implode("\n", array_filter([$d['buyer']['name'] ?: 'Walk-in customer', $d['buyer']['address'], $a?->company_number ? 'Company number '.$a->company_number : null, ($v = $x?->customer_vat_number ?: $a?->vat_number) ? 'VAT number '.$v : null])), 300, 9.5);
        foreach ($to as $n => $l) $p->text(40, $y - 18 - $n * 13, $l, 9.5, $n === 0);
        $p->y = $y - 18 - count($to) * 13 - 14;
        $rows = array_map(fn ($l) => [$l['description'].($l['margin'] && $l['stockbook_number'] ? "\nStockbook ".$l['stockbook_number'] : ''), (string) ($l['serial'] ?? ''), (string) $l['quantity'], $l['margin'] ? 'Margin' : (!$d['seller']['vat_number'] && !$l['vat_bps'] ? '' : rtrim(rtrim(number_format($l['vat_bps'] / 100, 2), '0'), '.').'%'), $m((int) $l['unit_pence']), $m((int) $l['gross_pence'])], $d['lines']);
        $p->table([['Item', 200], ['IMEI or serial', 105], ['Quantity', 50, 'r'], [$d['seller']['vat_number'] ? 'VAT' : '', 45, 'r'], ['Price', 57, 'r'], ['Total', 58, 'r']], $rows);
        $sum = function (string $k, string $v, bool $bold = false) use ($p) { $p->room(16); $p->text(385, $p->y, $k, 9.5, $bold); $p->text(551, $p->y, $v, 9.5, $bold, 'r'); $p->y -= 15; };
        if ($x?->discount_pence) $sum('Discount, taken off above', $m((int) $x->discount_pence));
        if (!$d['has_margin'] && !$d['seller']['vat_number'] && !$d['totals']['customer_vat_pence']) {} // no VAT lines for a shop that charges none
        elseif (!$d['has_margin']) { $sum('Total before VAT', $m((int) $d['totals']['customer_net_pence'])); $sum('VAT', $m((int) $d['totals']['customer_vat_pence'])); }
        elseif ($d['totals']['customer_vat_pence'] > 0) $sum('VAT on other items', $m((int) $d['totals']['customer_vat_pence']));
        $sum('Total', $m((int) $d['totals']['gross_pence']), true);
        if ($w = Currency::words($x)) { $p->room(16); $p->text(551, $p->y, 'Agreed as '.$w, 9, false, 'r'); $p->y -= 15; }
        $sum('Paid', $m((int) $d['payment']['paid_pence']));
        if (($due = (int) $d['totals']['gross_pence'] - (int) $d['payment']['paid_pence']) > 0) $sum('Left to pay', $m($due), true);
        if ($u['balance']) { $p->y -= 4; $sum('Previous balance', $m($u['balance'][0])); $sum('New balance', $m($u['balance'][1]), true); }
        $p->y -= 8;
        if ($x?->reverse_vat_pence) $p->para('Reverse charge: VAT Act 1994 section 55A applies. Customer to account to HMRC for VAT of '.$m((int) $x->reverse_vat_pence).'.');
        if ($d['has_margin']) $p->para('Margin scheme - second hand goods. VAT on margin items is not shown separately.');
        foreach ([['Note', $x?->note], ['How to pay', trim($u['bank']."\n".$u['payment_note'])], ['Terms', $u['terms']]] as [$h, $t]) if (trim((string) $t) !== '') { $p->y -= 6; $p->room(40); $p->para($h, 9, true); $p->para((string) $t); }
        return $p->out();
    }

    /** One row per phone, the way a buyer's own system wants it. @return array{0: list<string>, 1: list<list<mixed>>} */
    public static function rows(int $shop, int $sale): array
    {
        [$d] = self::sale($shop, $sale);
        $lines = DB::table('ra_sale_lines as l')->leftJoin('ra_serial_units as u', 'u.id', '=', 'l.ra_serial_unit_id')->leftJoin('ra_unit_details as i', 'i.ra_serial_unit_id', '=', 'u.id')->leftJoin('ra_phone_products as k', 'k.ra_product_id', '=', 'l.ra_product_id')
            ->where('l.ra_sale_id', $sale)->orderBy('l.id')->get(['l.*', 'u.serial', 'i.extra_info', 'k.make', 'k.model', 'k.capacity', 'k.grade', 'k.colour']);
        $by = array_values($d['lines']);
        return [['Invoice', 'Make', 'Model', 'Capacity', 'Grade', 'Colour', 'IMEI', 'Extra info', 'Quantity', 'Price', 'Total'],
            $lines->values()->map(fn ($l, $n) => [(string) $d['document_number'], $l->make, $l->model ?: ($by[$n]['description'] ?? $l->description ?? ''), $l->capacity, $l->grade, $l->colour, $l->serial, $l->extra_info, (string) $l->quantity, (int) $l->unit_pence, (int) $l->line_pence])->all()];
    }

    /** A private link to the PDF that works for 60 days. */
    public static function link(int $sale): string
    {
        return URL::temporarySignedRoute('ra.invoice-link', now()->addDays(60), ['sale' => $sale]);
    }

    /** Sends the invoice by email. The same press never sends twice. */
    public static function email(object $user, int $shop, int $sale, string $to, string $words, string $files, string $key): string
    {
        \App\Support\TestCopy::stop($shop, 'phones');
        [$d] = self::sale($shop, $sale);
        $row = ['ra_shop_id' => $shop, 'ra_sale_id' => $sale, 'how' => 'email', 'sent_to' => $to, 'files' => $files, 'status' => 'sending', 'request_key' => $key, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()];
        if (!DB::table('ra_sale_sends')->insertOrIgnore($row)) return (string) DB::table('ra_sale_sends')->where('ra_shop_id', $shop)->where('request_key', $key)->value('status');
        $no = preg_replace('/[^A-Za-z0-9-]/', '', (string) $d['document_number']);
        $attach = [];
        if ($files !== 'excel') $attach[] = [self::pdf($shop, $sale), "invoice-$no.pdf", 'application/pdf'];
        if ($files !== 'pdf') $attach[] = [PhoneSheet::bytes(...self::rows($shop, $sale)), "invoice-$no.xlsx", PhoneSheet::XLSX];
        $me = DB::table('ra_shops')->where('id', $shop)->first();
        try {
            $subject = Words::say(self::lang($shop, $sale), 'Invoice '.$d['document_number'].' from '.$me->name);
            $sent = Mail::raw($words, function ($m) use ($to, $subject, $attach, $me) {
                $m->to($to)->subject($subject);
                $m->from((string) config('mail.from.address'), mb_substr((string) $me->name, 0, 100));
                if (filter_var($me->contact_email, FILTER_VALIDATE_EMAIL)) $m->replyTo($me->contact_email, (string) $me->name);
                foreach ($attach as [$b, $n, $t]) $m->attachData($b, $n, ['mime' => $t]);
            });
            $status = 'sent';
        } catch (\Throwable $e) {
            report($e);
            $status = 'failed'; // the mail server may still have taken it, so nothing is sent again by itself
        }
        DB::table('ra_sale_sends')->where('request_key', $key)->update(['status' => $status, 'updated_at' => now()]);
        PhoneTrade::audit($shop, (int) $user->id, 'accounts.invoice_emailed', ['sale_id' => $sale, 'files' => $files, 'status' => $status]);
        return $status;
    }

    /** The address that opens WhatsApp with the message ready. The person presses send there. */
    /** The words and link to paste in the customer's WhatsApp group. WhatsApp has no way to fill in a group message, so the person pastes it. */
    public static function group(object $user, int $shop, int $sale, string $key): array
    {
        \App\Support\TestCopy::stop($shop, 'phones');
        [$d, , $a] = self::sale($shop, $sale);
        if (!$a || !($a->whatsapp_group ?? '')) PhoneTrade::no('Add the group\'s invite link on this customer\'s account first.', 'group');
        DB::table('ra_sale_sends')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_sale_id' => $sale, 'how' => 'group', 'sent_to' => 'WhatsApp group', 'files' => 'link', 'status' => 'opened', 'request_key' => $key, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        return ['words' => self::line($shop, $sale, $d), 'open' => $a->whatsapp_group];
    }

    /** A phone number the way WhatsApp wants it. */
    public static function number(string $phone): string
    {
        $n = preg_replace('/\D/', '', $phone);
        if (str_starts_with($n, '00')) $n = substr($n, 2);
        if (str_starts_with($n, '0')) $n = '44'.substr($n, 1);
        if (!preg_match('/^\d{10,15}$/D', $n)) PhoneTrade::no('Type the customer\'s WhatsApp number.', 'phone');
        return $n;
    }

    public static function whatsapp(object $user, int $shop, int $sale, string $phone, string $key): string
    {
        \App\Support\TestCopy::stop($shop, 'phones');
        [$d] = self::sale($shop, $sale);
        $n = self::number($phone);
        DB::table('ra_sale_sends')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_sale_id' => $sale, 'how' => 'whatsapp', 'sent_to' => $n, 'files' => 'link', 'status' => 'opened', 'request_key' => $key, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        $words = self::line($shop, $sale, $d);
        return "https://wa.me/$n?text=".rawurlencode($words);
    }
}
