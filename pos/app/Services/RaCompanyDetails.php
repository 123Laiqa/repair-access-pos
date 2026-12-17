<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The business behind Repair Access (legal name, address, company and ICO numbers, contact details), kept in
 * one row that Super Admin edits. The Terms and Privacy pages read it, and show a neutral placeholder for any
 * detail that is still empty. Nothing here is a credential.
 */
final class RaCompanyDetails
{
    public const TABLE = 'ra_company_details';
    public const FIELDS = ['legal_name', 'registered_address', 'company_number', 'ico_number', 'contact_email', 'contact_phone', 'sales_site_host'];
    private const KEY = 'ra.company_details';

    public static function installed(): bool
    {
        try {
            return Schema::hasTable(self::TABLE);
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array<string, string> every field, '' where empty */
    public static function all(): array
    {
        if (app()->bound(self::KEY)) {
            return app(self::KEY);
        }
        $row = self::installed() ? DB::table(self::TABLE)->orderBy('id')->first() : null;
        $out = [];
        foreach (self::FIELDS as $f) {
            $out[$f] = trim((string) ($row->{$f} ?? ''));
        }
        app()->instance(self::KEY, $out);

        return $out;
    }

    public static function get(string $field): string
    {
        return self::all()[$field] ?? '';
    }

    /** True once the details the legal pages need to name the business are filled in. */
    public static function complete(): bool
    {
        $d = self::all();

        return $d['legal_name'] !== '' && $d['registered_address'] !== '' && $d['contact_email'] !== '';
    }

    /** The sales website host saved in Super Admin, or '' when unset or not a valid host name. */
    public static function salesSiteHost(): string
    {
        $host = strtolower(self::get('sales_site_host'));

        return self::validHost($host) ? $host : '';
    }

    public static function validHost(string $host): bool
    {
        return $host !== '' && str_contains($host, '.')
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }

    /** @param array<string, ?string> $values */
    public static function save(array $values, int $actor): void
    {
        $row = ['updated_by' => $actor, 'updated_at' => now()];
        foreach (self::FIELDS as $f) {
            $v = trim((string) ($values[$f] ?? ''));
            $row[$f] = $v === '' ? null : $v;
        }
        $id = DB::table(self::TABLE)->orderBy('id')->value('id');
        if ($id) {
            DB::table(self::TABLE)->where('id', $id)->update($row);
        } else {
            DB::table(self::TABLE)->insert($row + ['created_at' => now()]);
        }
        app()->forgetInstance(self::KEY);
    }
}
