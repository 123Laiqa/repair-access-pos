<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class WebsiteReceiptPreferences
{
    public const FEATURE = 'website-customer-receipts';
    public const KINDS = ['buy' => 'Collection order', 'sell' => 'Trade-in request', 'repair' => 'Repair booking request', 'quote' => 'Repair quotation', 'support' => 'Customer support reply',
        'invoice' => 'Collection invoice', 'refund' => 'Settled refund', 'dispatch' => 'Order dispatched'];
    public const TABLE = 'ra_website_receipt_preferences';

    public static function row(int $shop, string $kind, bool $lock = false): array
    {
        $query = DB::table(self::TABLE)->where('ra_shop_id', $shop)->where('kind', $kind);
        $record = ($lock ? $query->sharedLock() : $query)->first();
        return ['enabled' => $record ? (bool) $record->enabled : !in_array($kind, ['support', 'invoice', 'refund', 'dispatch'], true), 'subject_prefix' => $record->subject_prefix ?? '',
            'message' => $record->message ?? '', 'revision' => (int) ($record->revision ?? 0)]
            + ($kind === 'quote' ? ['issue_on_save' => (bool) ($record->issue_on_save ?? false)] : []);
    }

    public static function forDelivery(int $shop, string $kind): array
    {
        // A release can reach the app before the additive migration. Existing receipts keep working.
        if (!Schema::hasTable(self::TABLE)) {
            return ['enabled' => !in_array($kind, ['support', 'invoice', 'refund', 'dispatch'], true), 'subject_prefix' => '', 'message' => ''];
        }
        $row = self::row($shop, $kind);
        $row['enabled'] = $row['enabled'] && RaShopFeatures::allows($shop, self::FEATURE);
        return $row;
    }

    public static function save(int $shop, string $kind, array $input): void
    {
        $revision = (int) $input['revision'];
        $values = ['enabled' => (bool) $input['enabled'], 'subject_prefix' => trim($input['subject_prefix'] ?? ''),
            'message' => trim($input['message'] ?? ''), 'revision' => $revision + 1, 'updated_at' => now()];
        if ($kind === 'quote' && array_key_exists('issue_on_save', $input)) {
            $values['issue_on_save'] = (bool) $input['issue_on_save'];
        }
        if ($revision === 0) {
            $changed = DB::table(self::TABLE)->insertOrIgnore($values + ['ra_shop_id'=>$shop,'kind'=>$kind,'created_at'=>now()]);
        } else {
            $changed = DB::table(self::TABLE)->where('ra_shop_id', $shop)->where('kind', $kind)
                ->where('revision', $revision)->update($values);
        }
        if ($changed !== 1) {
            throw ValidationException::withMessages(['revision' => 'Someone has updated this email. Reload the page to review the latest settings.']);
        }
    }
}
