<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Website enquiries that go to the shop's pos@ mailbox (owner's list, 18 Dec 2026, items 1 and 3):
 * - quote:      "Ask for quote" on a repair the shop has priced as quote-only (brand and model come prefilled).
 * - not_listed: "Can't find my device / brand / model" on the booking page.
 * - contact:    a plain contact message.
 *
 * Every enquiry is saved first, then emailed to pos@<main domain> with the customer as Reply-To. If the shop has no
 * domain yet, the enquiry is kept with mail_state "no_mailbox" so nothing is lost. Switch: RA_WEBSITE_ENQUIRIES_TO_MAILBOX.
 */
final class RaWebsiteEnquiries
{
    public const KINDS = ['quote' => 'Quote request', 'not_listed' => "Can't find my device", 'contact' => 'Contact message'];

    public static function enabled(): bool
    {
        return (bool) config('ra_business_email.website_enquiries') && Schema::hasTable('ra_website_enquiries');
    }

    /** @return array{ref:string,message:string} */
    public static function submit(int $shop, string $kind, array $in): array
    {
        if (!self::enabled() || !isset(self::KINDS[$kind])) throw ValidationException::withMessages(['form' => 'This form is not available.']);
        $s = fn ($k, $max) => is_scalar($in[$k] ?? null) ? Str::limit(trim(strip_tags((string) $in[$k])), $max, '') : '';
        $d = ['brand' => $s('brand', 80), 'model' => $s('model', 120), 'repair' => $s('repair', 120), 'message' => $s('message', 2000),
            'customer_name' => $s('name', 120), 'customer_email' => strtolower($s('email', 190)), 'customer_phone' => preg_replace('/[^0-9+ ]/', '', $s('phone', 30))];
        $errors = [];
        if ($d['customer_name'] === '') $errors['name'] = 'Please enter your name.';
        if (!filter_var($d['customer_email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Please enter a valid email address.';
        if ($kind !== 'contact' && $d['model'] === '' && $d['brand'] === '') $errors['model'] = 'Please tell us the brand or model.';
        if ($kind !== 'quote' && $d['message'] === '') $errors['message'] = $kind === 'not_listed' ? 'Please describe the problem.' : 'Please enter a message.';
        if ($errors) throw ValidationException::withMessages($errors);

        $key = is_string($in['key'] ?? null) && preg_match('/^[A-Za-z0-9_-]{16,64}$/', $in['key']) ? $in['key'] : null;
        if ($key && ($old = DB::table('ra_website_enquiries')->where('ra_shop_id', $shop)->where('request_key', $key)->first())) {
            return ['ref' => $old->reference, 'message' => self::thanks()];
        }
        $ref = 'E'.strtoupper(Str::random(7));
        $id = DB::table('ra_website_enquiries')->insertGetId(['ra_shop_id' => $shop, 'kind' => $kind, 'reference' => $ref, 'request_key' => $key,
            'mailed_to' => RaPosMailbox::address($shop), 'mail_state' => 'waiting', 'created_at' => now(), 'updated_at' => now()] + $d);
        self::mail((int) $id);
        return ['ref' => $ref, 'message' => self::thanks()];
    }

    private static function thanks(): string
    {
        return 'Thanks, your message has been sent to the shop. They will reply by email.';
    }

    public static function mail(int $id): void
    {
        $e = DB::table('ra_website_enquiries')->find($id);
        if (!$e) return;
        if (!$e->mailed_to) {
            DB::table('ra_website_enquiries')->where('id', $id)->update(['mail_state' => 'no_mailbox', 'updated_at' => now()]);
            return;
        }
        $lines = [self::KINDS[$e->kind].' from your website ('.$e->reference.')', ''];
        foreach (['Name' => $e->customer_name, 'Email' => $e->customer_email, 'Phone' => $e->customer_phone, 'Brand' => $e->brand,
                     'Model' => $e->model, 'Repair' => $e->repair] as $label => $v) {
            if ((string) $v !== '') $lines[] = $label.': '.$v;
        }
        if ((string) $e->message !== '') { $lines[] = ''; $lines[] = (string) $e->message; }
        $lines[] = '';
        $lines[] = 'Reply to this email to answer the customer.';
        $subject = self::KINDS[$e->kind].': '.trim(($e->brand ?: '').' '.($e->model ?: '')) ?: self::KINDS[$e->kind];
        try {
            Mail::raw(implode("\n", $lines), fn ($m) => $m->to($e->mailed_to)->replyTo($e->customer_email, $e->customer_name)
                ->subject(Str::limit(trim($subject, ': '), 150, '').' ['.$e->reference.']'));
            DB::table('ra_website_enquiries')->where('id', $id)->update(['mail_state' => 'sent', 'mailed_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable $ex) {
            DB::table('ra_website_enquiries')->where('id', $id)->update(['mail_state' => 'failed', 'updated_at' => now()]);
            report(new \RuntimeException('Website enquiry email failed for '.$e->reference.' ('.get_class($ex).')'));
        }
    }
}
