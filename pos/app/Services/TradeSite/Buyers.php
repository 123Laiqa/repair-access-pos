<?php

namespace App\Services\TradeSite;

use App\Services\Phones\{Accounts, PhoneTrade};
use App\Support\TestCopy;
use Illuminate\Support\Facades\{DB, Hash, Mail};
use Illuminate\Support\Str;

/** Shops that ask for a trade account. They sign in with their email and a password; the owner approves them in the POS. */
final class Buyers
{
    public static function email(?string $e): string
    {
        return Str::lower(trim((string) $e));
    }

    /** @param array<string, mixed> $d checked by the page */
    public static function apply(object $site, array $d): object
    {
        $email = self::email($d['email']);
        if (DB::table('ra_trade_site_buyers')->where('ra_trade_site_id', $site->id)->where('email', $email)->exists()) PhoneTrade::no('This email already has an account here. Sign in, or ask us for a new password link.', 'email');
        $tidy = fn (?string $s) => strtoupper(preg_replace('/\s+/', '', (string) $s)) ?: null;
        $co = $tidy($d['co'] ?? '');
        $vat = $tidy($d['vat'] ?? '');
        if ($co !== null && !preg_match('/^[A-Z0-9]{6,12}$/D', $co)) PhoneTrade::no('A company number looks like 12345678 or SC123456.', 'co');
        if ($vat !== null && !preg_match('/^[A-Z]{0,2}[A-Z0-9]{7,12}$/D', $vat)) PhoneTrade::no('A UK VAT number has 9 digits, like GB 123 456 789.', 'vat');
        $id = DB::table('ra_trade_site_buyers')->insertGetId(['ra_trade_site_id' => $site->id, 'ra_shop_id' => $site->stock_shop_id, 'email' => $email, 'password' => Hash::make($d['password']), 'business' => PhoneTrade::clean($d['biz'], 160), 'contact' => PhoneTrade::clean($d['name'], 120),
            'phone' => PhoneTrade::clean($d['tel'], 60), 'address' => PhoneTrade::clean($d['addr'], 500), 'company_number' => $co, 'vat_number' => $vat, 'note' => PhoneTrade::clean($d['note'] ?? '', 1000) ?: null, 'status' => 'waiting', 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_trade_site_buyers')->find($id);
    }

    public static function check(object $site, string $email, string $password): ?object
    {
        $b = DB::table('ra_trade_site_buyers')->where('ra_trade_site_id', $site->id)->where('email', self::email($email))->first();
        // The same work whether or not the email is known.
        $ok = Hash::check($password, $b->password ?? '$2y$12$4PMWkPAkU6gyLFkSEZkk0.wD66B5jFbDxkkVZbD/qg69PPuZJ1VFm');
        if (!$b || !$ok) return null;
        DB::table('ra_trade_site_buyers')->where('id', $b->id)->update(['last_seen_at' => now()]);
        return $b;
    }

    public static function find(object $site, int $id): object
    {
        return DB::table('ra_trade_site_buyers')->where('ra_trade_site_id', $site->id)->where('id', $id)->first() ?? abort(404);
    }

    /** Customers of the POS this sign-up may already be. */
    public static function known(object $site, object $b): \Illuminate\Support\Collection
    {
        $phone = substr(preg_replace('/\D+/', '', $b->phone) ?? '', -9);
        return DB::table('ra_customers')->where('ra_shop_id', $site->stock_shop_id)->whereNull('merged_into_id')
            ->where(fn ($q) => $q->where('email', $b->email)->orWhere('name', $b->business)->when(strlen($phone) === 9, fn ($w) => $w->orWhereRaw("REPLACE(phone, ' ', '') like ?", ['%'.$phone])))->limit(5)->get(['id', 'name', 'phone', 'email']);
    }

    /** Approves a shop, or saves new terms for one already approved. */
    public static function approve(object $site, int $user, int $id, array $d): object
    {
        $shop = (int) $site->stock_shop_id;
        $min = PhoneTrade::pence($d['min'] ?? '', 'the minimum order', 'min') ?? 0;
        $limit = PhoneTrade::pence($d['limit'] ?? '', 'the credit limit', 'limit') ?? 0;
        $account = !empty($d['on_account']);
        if ($account && $limit < 1) PhoneTrade::no('Type a credit limit, or untick pay on account.', 'limit');
        return DB::transaction(function () use ($site, $shop, $user, $id, $d, $min, $limit, $account) {
            $b = DB::table('ra_trade_site_buyers')->where('ra_trade_site_id', $site->id)->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $customer = $b->ra_customer_id;
            if (!$customer) {
                $pick = (int) ($d['customer'] ?? 0);
                if ($pick && !self::known($site, $b)->contains('id', $pick)) PhoneTrade::no('Choose the customer again.', 'customer');
                $customer = $pick ?: self::customer($shop, $user, $b);
            }
            $new = $b->status !== 'approved';
            DB::table('ra_trade_site_buyers')->where('id', $id)->update(['status' => 'approved', 'ra_customer_id' => $customer, 'min_order_pence' => $min, 'on_account' => $account, 'credit_limit_pence' => $limit, 'updated_at' => now()] + ($new ? ['decided_at' => now(), 'decided_by' => $user] : []));
            PhoneTrade::audit($shop, $user, 'trade_site.'.($new ? 'approved' : 'terms'), ['buyer' => $id, 'min_pence' => $min, 'on_account' => $account, 'limit_pence' => $limit]);
            if ($new) self::tell($site, $b, 'Your trade account is approved', "Your prices are on, and you can order now.");
            return DB::table('ra_trade_site_buyers')->find($id);
        });
    }

    private static function customer(int $shop, int $user, object $b): int
    {
        if (Accounts::on($shop)) {
            $a = Accounts::save($user, $shop, null, ['kind' => 'customer', 'name' => $b->business, 'contact' => $b->contact, 'phone' => $b->phone, 'email' => $b->email, 'address' => $b->address, 'company_number' => $b->company_number, 'vat_number' => $b->vat_number, 'note' => 'Signed up on the trade website']);
            return (int) DB::table('ra_trade_accounts')->where('id', $a)->value('ra_customer_id');
        }
        return (int) DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop, 'name' => $b->business, 'phone' => $b->phone, 'email' => $b->email, 'address' => $b->address, 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function decide(object $site, int $user, int $id, string $status): void
    {
        abort_unless(in_array($status, ['declined', 'suspended'], true), 404);
        $b = self::find($site, $id);
        if ($status === 'suspended' && $b->status !== 'approved') PhoneTrade::no('Only an approved shop can be suspended.', 'buyer');
        if ($status === 'declined' && $b->status === 'approved') PhoneTrade::no('This shop is approved. Suspend it instead.', 'buyer');
        DB::table('ra_trade_site_buyers')->where('id', $id)->update(['status' => $status, 'decided_at' => now(), 'decided_by' => $user, 'updated_at' => now()]);
        DB::table('ra_trade_site_holds')->where('ra_trade_site_buyer_id', $id)->delete();
        PhoneTrade::audit((int) $site->stock_shop_id, $user, 'trade_site.'.$status, ['buyer' => $id]);
    }

    /** A link the shop passes on itself, for someone who forgot their password. Works once. */
    public static function link(object $site, int $user, int $id): string
    {
        self::find($site, $id);
        $t = Str::random(48);
        DB::table('ra_trade_site_buyers')->where('id', $id)->update(['reset_hash' => hash('sha256', $t), 'reset_until' => now()->addHours((int) config('ra_trade_site.link_hours')), 'updated_at' => now()]);
        PhoneTrade::audit((int) $site->stock_shop_id, $user, 'trade_site.password_link', ['buyer' => $id]);
        $base = $site->live_design && $site->live_host ? 'https://'.$site->live_host.'/trade/' : TradeSite::webUrl($site);
        return $base.'#new-password-'.$t; // after the #, so it is never sent to a server or kept in a log
    }

    public static function reset(object $site, string $token, string $password): object
    {
        return DB::transaction(function () use ($site, $token, $password) {
            $b = DB::table('ra_trade_site_buyers')->where('ra_trade_site_id', $site->id)->where('reset_hash', hash('sha256', $token))->where('reset_until', '>', now())->lockForUpdate()->first();
            if (!$b) PhoneTrade::no('This link has been used or is too old. Ask us for a new one.', 'password');
            DB::table('ra_trade_site_buyers')->where('id', $b->id)->update(['password' => Hash::make($password), 'reset_hash' => null, 'reset_until' => null, 'updated_at' => now()]);
            return DB::table('ra_trade_site_buyers')->find($b->id);
        });
    }

    public static function emails(object $site): bool
    {
        return (bool) config('ra_trade_site.emails') && $site->live_design && !TestCopy::is((int) $site->stock_shop_id);
    }

    /** Only when Repair Access has switched these emails on, and never from a test address or a test copy. */
    public static function tell(object $site, object $b, string $subject, string $text): void
    {
        if (!self::emails($site)) return;
        $name = TradeSite::name($site);
        DB::afterCommit(function () use ($site, $b, $subject, $text, $name) {
            try {
                Mail::raw("Hello {$b->contact},\n\n$text\n\nhttps://{$site->live_host}/trade/\n\n$name", fn ($m) => $m->to($b->email)->subject("$name: $subject"));
            } catch (\Throwable $e) { report($e); }
        });
    }
}
