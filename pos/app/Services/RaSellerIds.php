<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The seller's ID and photo on a device the shop bought. Optional. Pictures are re-saved (which drops location and other hidden
 * details), encrypted, kept in private storage, opened only by the owner and managers with every opening recorded, and deleted
 * by themselves when their time is up. Nothing is stored before the seller has been told why.
 */
class RaSellerIds
{
    public const KINDS = ['id' => 'ID', 'back' => 'Back of the ID', 'person' => 'Seller'];

    public static function on(int $shop): bool
    {
        $s = trim((string) config('ra_seller_id.shops'));
        return $shop > 0 && ($s === 'all' || in_array((string) $shop, array_map('trim', explode(',', $s)), true)) && Schema::hasTable('ra_seller_ids');
    }

    public static function months(int $shop): int
    {
        $m = (int) DB::table('ra_seller_id_settings')->where('ra_shop_id', $shop)->value('months');
        return isset(config('ra_seller_id.periods')[$m]) ? $m : (int) config('ra_seller_id.months');
    }

    public static function period(int $months): string
    {
        return config('ra_seller_id.periods')[$months] ?? $months.' months';
    }

    public static function notice(string $shopName, int $months): string
    {
        return "$shopName would like to keep a picture of your ID and a photo of you with the record of this sale. "
            .'This is to show who sold us the device, and to help if it turns out to be lost or stolen. '
            .'Only the shop owner and managers can open them. We may show them to the police if they ask. '
            .'They are deleted after '.self::period($months).'. You can ask us for a copy, or to delete them sooner.';
    }

    /** The notice, and under it what this shop asks a seller to agree to, if it wrote anything. Both are kept with the signature. */
    public static function words(int $shop, int $months): string
    {
        $own = \App\Services\Phones\PhoneTrade::shop($shop) ? trim((string) \App\Services\Phones\PhoneRules::shop($shop)['seller_words']) : '';
        return self::notice((string) DB::table('ra_shops')->where('id', $shop)->value('name'), $months).($own === '' ? '' : "\n\n".$own);
    }

    /** What the record belongs to: a bought device, or a trade-in of phones. */
    public const DEVICE = 'ra_catalog_buy_intake_id', PHONES = 'ra_phone_batch_id', PENDING = 'pending_key';

    public static function row(int $shop, int|string $id, string $of = self::DEVICE): ?object
    {
        return DB::table('ra_seller_ids')->where('ra_shop_id', $shop)->where($of, $id)->first();
    }

    /** The record for one purchase, made when it is first needed. */
    public static function for(int $shop, int|string $id, string $of = self::DEVICE, ?int $by = null): object
    {
        DB::table('ra_seller_ids')->insertOrIgnore(['ra_shop_id' => $shop, $of => $id] + ($of === self::PENDING ? ['pending_by' => $by] : []) + ['created_at' => now(), 'updated_at' => now()]);
        return self::row($shop, $id, $of);
    }

    /** Pictures taken on a trade-in that isn't confirmed yet. Only the person who took them can go on with them. */
    public static function pending(int $shop, string $key, int $user): ?object
    {
        return Schema::hasColumn('ra_seller_ids', 'pending_key') ? DB::table('ra_seller_ids')->where('ra_shop_id', $shop)->where('pending_key', $key)->where('pending_by', $user)->first() : null;
    }

    /** The trade-in is confirmed, so what was taken before it now belongs to it. */
    public static function attach(int $shop, string $key, int $user, int $batch): void
    {
        $row = self::pending($shop, $key, $user);
        if (!$row || !$row->notice_at) return;
        DB::table('ra_seller_ids')->where('id', $row->id)->update(['ra_phone_batch_id' => $batch, 'pending_key' => null, 'pending_by' => null, 'link_hash' => null, 'link_until' => null, 'updated_at' => now()]);
        self::log((object) ['ra_phone_batch_id' => $batch, 'ra_shop_id' => $shop], $user, 'seller_id.attached');
    }

    /** Pictures of a trade-in that never happened: files first, then the row, because there is no purchase to keep a note on. */
    public static function drop(int $shop, string $key, int $user): void
    {
        if ($row = self::pending($shop, $key, $user)) { self::wipe($row, 'Not kept', $user); DB::table('ra_seller_ids')->where('id', $row->id)->whereNotNull('pending_key')->delete(); }
    }

    /** The seller has been told. The words, the time and the signature are kept as proof; the period starts now. */
    public static function told(object $row, ?string $signature, ?int $actor): void
    {
        $months = self::months((int) $row->ra_shop_id);
        $file = null;
        if ($signature !== null) {
            $png = str_starts_with($signature, 'data:image/png;base64,') ? base64_decode(substr($signature, 22), true) : false;
            $info = $png && strlen($png) < 400000 ? @getimagesizefromstring($png) : false;
            if (!$info || $info[2] !== IMAGETYPE_PNG || $info[0] > 2000 || $info[1] > 1200) throw new \InvalidArgumentException('The signature could not be read. Please sign again.');
            $file = self::write($row, $png);
        }
        self::unlink($row, $row->signature_file);
        DB::table('ra_seller_ids')->where('id', $row->id)->update(['notice_text' => self::words((int) $row->ra_shop_id, $months),
            'notice_how' => $file ? 'signed' : 'told', 'notice_at' => now(), 'signature_file' => $file, 'keep_until' => now()->addMonths($months), 'added_by' => $actor,
            'deleted_at' => null, 'deleted_why' => null, 'updated_at' => now()]);
        self::log($row, $actor, 'seller_id.notice', ['how' => $file ? 'signed' : 'told']);
    }

    public static function put(object $row, string $kind, UploadedFile $picture, ?int $actor): void
    {
        if (!$row->notice_at) throw new \InvalidArgumentException('Tell the seller first why you keep these.');
        $file = self::write($row, self::clean($picture));
        // Another device may have added one a moment ago: take the old name under a lock, so no picture is left behind unlisted.
        $old = DB::transaction(function () use ($row, $kind, $file, $actor) {
            $now = DB::table('ra_seller_ids')->where('id', $row->id)->lockForUpdate()->first();
            DB::table('ra_seller_ids')->where('id', $row->id)->update([$kind.'_file' => $file, $kind.'_at' => now(), 'added_by' => $actor, 'updated_at' => now()]);
            return $now->{$kind.'_file'};
        });
        self::unlink($row, $old);
        self::log($row, $actor, 'seller_id.added', ['picture' => $kind]);
    }

    /** One picture or the signature, opened. Every opening is recorded. */
    public static function open(object $row, string $kind, int $actor): ?string
    {
        $name = $row->{$kind.'_file'} ?? null;
        if (!$name || !Storage::disk('local')->exists(self::path($row, $name))) return null;
        self::log($row, $actor, 'seller_id.opened', ['picture' => $kind]);
        return Crypt::decrypt((string) Storage::disk('local')->get(self::path($row, $name)), false);
    }

    /** Pictures and signature go. The row stays to say that there was one and why it went. */
    public static function wipe(object $row, string $why, ?int $actor = null): void
    {
        // Files first: if this stops half way, the next run finds the row still listed and finishes the job.
        foreach (['id', 'back', 'person', 'signature'] as $k) self::unlink($row, $row->{$k.'_file'});
        DB::table('ra_seller_ids')->where('id', $row->id)->update(['id_file' => null, 'back_file' => null, 'back_at' => null, 'person_file' => null, 'signature_file' => null, 'id_at' => null, 'person_at' => null, 'notice_text' => null,
            'notice_how' => null, 'notice_at' => null, 'keep_until' => null, 'link_hash' => null, 'link_until' => null, 'deleted_at' => now(), 'deleted_why' => mb_substr($why, 0, 120), 'updated_at' => now()]);
        self::log($row, $actor, 'seller_id.deleted', ['why' => mb_substr($why, 0, 120)]);
    }

    /** @return int how many records reached the end of their time. Runs whether or not the shop still has the feature on. */
    public static function tidy(): int
    {
        if (!Schema::hasTable('ra_seller_ids')) return 0;
        $n = 0;
        foreach (DB::table('ra_seller_ids')->whereNotNull('keep_until')->where('keep_until', '<=', now())->orderBy('id')->limit(500)->get() as $row) {
            try { self::wipe($row, 'Time was up'); $n++; } catch (\Throwable $e) { report($e); }
        }
        // Taken for a trade-in that was never confirmed. A day is enough to finish one.
        if (Schema::hasColumn('ra_seller_ids', 'pending_key')) foreach (DB::table('ra_seller_ids')->whereNotNull('pending_key')->where('created_at', '<=', now()->subDay())->orderBy('id')->limit(500)->get() as $row) {
            try { self::wipe($row, 'Trade-in not finished'); DB::table('ra_seller_ids')->where('id', $row->id)->whereNotNull('pending_key')->delete(); $n++; } catch (\Throwable $e) { report($e); }
        }
        // A picture that lost its row, for example when saving stopped half way.
        foreach (Storage::disk('local')->allFiles('ra_seller_ids') as $f) {
            if (Storage::disk('local')->lastModified($f) > time() - 86400) continue;
            $name = basename($f);
            if (!DB::table('ra_seller_ids')->where('id_file', $name)->orWhere('back_file', $name)->orWhere('person_file', $name)->orWhere('signature_file', $name)->exists()) Storage::disk('local')->delete($f);
        }
        return $n;
    }

    public static function wipeForCustomer(int $shop, int $customer, int $actor): int
    {
        if (!Schema::hasTable('ra_seller_ids')) return 0;
        $rows = DB::table('ra_seller_ids')->where('ra_shop_id', $shop)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereIn('ra_catalog_buy_intake_id', DB::table('ra_catalog_buy_intakes')->where('ra_shop_id', $shop)->where('customer_id', $customer)->select('id'))
                ->orWhereIn('ra_phone_batch_id', DB::table('ra_phone_batches as b')->join('ra_trade_accounts as a', 'a.ra_po_supplier_id', '=', 'b.ra_po_supplier_id')->where('b.ra_shop_id', $shop)->where('a.ra_shop_id', $shop)->where('a.ra_customer_id', $customer)->select('b.id')))->get();
        foreach ($rows as $row) self::wipe($row, 'Customer data erased', $actor);
        return $rows->count();
    }

    /** How many records a new period would delete at once. */
    public static function overdue(int $shop, int $months): int
    {
        return DB::table('ra_seller_ids')->where('ra_shop_id', $shop)->whereNotNull('keep_until')->where('notice_at', '<=', now()->subMonths($months))->count();
    }

    /** A shorter period also shortens what is kept already. A longer one is for new records only: those sellers were told a date. */
    public static function setMonths(int $shop, int $months, int $actor): void
    {
        DB::transaction(function () use ($shop, $months, $actor) {
            $was = self::months($shop);
            DB::table('ra_seller_id_settings')->updateOrInsert(['ra_shop_id' => $shop], ['months' => $months, 'updated_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            foreach (DB::table('ra_seller_ids')->where('ra_shop_id', $shop)->whereNotNull('keep_until')->get(['id', 'notice_at', 'keep_until']) as $r) {
                $new = Carbon::parse($r->notice_at)->addMonths($months);
                if ($new->lt(Carbon::parse($r->keep_until))) DB::table('ra_seller_ids')->where('id', $r->id)->update(['keep_until' => $new]);
            }
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'seller_id.period', 'details' => json_encode(['from' => $was, 'to' => $months]), 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /* ---- The phone ---- */

    public static function link(object $row, int $actor): string
    {
        $secret = Str::random(40);
        DB::table('ra_seller_ids')->where('id', $row->id)->update(['link_hash' => hash('sha256', $secret), 'link_until' => now()->addMinutes((int) config('ra_seller_id.link_minutes')), 'link_seen_at' => null, 'link_by' => $actor, 'updated_at' => now()]);
        return $secret;
    }

    public static function byLink(string $secret): ?object
    {
        $row = DB::table('ra_seller_ids')->where('link_hash', hash('sha256', $secret))->where('link_until', '>', now())->first();
        return $row && self::on((int) $row->ra_shop_id) ? $row : null;
    }

    /* ---- Files ---- */

    private static function path(object $row, string $name): string
    {
        return "ra_seller_ids/{$row->ra_shop_id}/$name";
    }

    private static function write(object $row, string $bytes): string
    {
        $name = bin2hex(random_bytes(24)).'.bin';
        if (!Storage::disk('local')->put(self::path($row, $name), Crypt::encrypt($bytes, false))) throw new \RuntimeException('The picture could not be saved.');
        return $name;
    }

    private static function unlink(object $row, ?string $name): void
    {
        if (!$name) return;
        $p = self::path($row, $name);
        if (Storage::disk('local')->exists($p) && !Storage::disk('local')->delete($p)) throw new \RuntimeException('A seller picture could not be deleted.');
    }

    /** A real picture, turned the right way up, made smaller and saved again as a JPEG. */
    private static function clean(UploadedFile $f): string
    {
        $info = @getimagesize($f->getRealPath());
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) throw new \InvalidArgumentException('That file is not a picture we can use. Take it again.');
        if ($info[0] * $info[1] > 40000000) throw new \InvalidArgumentException('That picture is too big. Take it again.');
        $img = @imagecreatefromstring((string) file_get_contents($f->getRealPath()));
        if (!$img) throw new \InvalidArgumentException('That picture could not be read. Take it again.');
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') && ($turn = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($f->getRealPath())['Orientation'] ?? 1)] ?? 0)) $img = imagerotate($img, $turn, 0);
        [$w, $h, $max] = [imagesx($img), imagesy($img), (int) config('ra_seller_id.max_side')];
        $k = min(1, $max / max($w, $h));
        $out = imagecreatetruecolor(max(1, (int) round($w * $k)), max(1, (int) round($h * $k)));
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        ob_start();
        imagejpeg($out, null, 85);
        return (string) ob_get_clean();
    }

    private static function name(object $row): array
    {
        if ($row->pending_key ?? null) return ['unfinished_trade_in' => $row->pending_key];
        return $row->ra_phone_batch_id ? ['delivery' => (int) $row->ra_phone_batch_id] : ['purchase' => (int) $row->ra_catalog_buy_intake_id];
    }

    private static function log(object $row, ?int $actor, string $action, array $more = []): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $row->ra_shop_id, 'action' => $action,
            'details' => json_encode(self::name($row) + $more), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Who opened a picture of this purchase, newest first. */
    public static function openings(object $row, int $max = 5)
    {
        return DB::table('ra_audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')->where('a.ra_shop_id', $row->ra_shop_id)->where('a.action', 'seller_id.opened')
            ->where('a.details', 'like', rtrim(json_encode(self::name($row)), '}').',%')->orderByDesc('a.id')->limit($max)->get(['u.name', 'a.details', 'a.created_at']);
    }
}
