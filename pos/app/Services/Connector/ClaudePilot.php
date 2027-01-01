<?php

namespace App\Services\Connector;

use App\Models\User;
use App\Services\AgentPro\EvaHands;
use App\Services\AgentPro\EvaVoice;
use App\Services\AgentPro\HandsRules;
use App\Services\Phones\PhoneMenu;
use App\Services\Phones\PhoneRules;
use App\Services\Staff\RaStaffRoles;

final class ClaudePilot
{
    public const RETURN_HELP = 'Open /pos/returns?receipt=RA-000001 with the actual receipt number. Send items as a list of sale_line_id and quantity pairs for the selected goods only. Use the receipt line reference, never a product ID.';

    // Only these trader jobs can be released independently of Eva's training switch.
    private const PRICES = [
        '/pos/grids/(repairs|devices|accessories)/(cell|price|fill)', '/pos/repair-prices',
        '/pos/price-grid/(cell|fill|product)', '/pos/prices/[a-z0-9]+/(cell|fill|live|column)',
        '/pos/products(/[0-9]+)?', '/pos/catalog/products(/[0-9]+)?',
        '/pos/phones/(prices|trade-price|grid-prices)',
    ];

    private const STOCK = ['/pos/inventory/(adjust|grid)', '/pos/stock/add', '/pos/phones/add'];

    public static function trader(User $u, string $path, array $fields = []): ?string
    {
        $price = HandsRules::match(self::PRICES, $path);
        if (! $price && ! HandsRules::match(self::STOCK, $path)) {
            return null;
        }
        if (! PhoneMenu::on($u)) {
            return null;
        }
        if (! EvaVoice::named((string) config('ra_connector.claude_trader_shops'), (int) $u->ra_shop_id)) {
            return 'Claude changes on the phone trader menu are switched off for this shop.';
        }
        if (RaStaffRoles::blocks($u, $path)) {
            return 'This page is closed to this role.';
        }
        if (! $price && ! PhoneRules::may($u, 'stock_in')) {
            return 'This role cannot add or adjust stock.';
        }
        // A stock adjustment may also write a selling price.
        $priced = $price;
        array_walk_recursive($fields, function ($value, $key) use (&$priced) {
            if (preg_match('/price|cost/i', (string) $key) && $value !== null && $value !== '') {
                $priced = true;
            }
        });
        if ($priced && (! PhoneRules::may($u, 'prices') || ! Jobs::prices($u) || RaStaffRoles::blocks($u, '/pos/products'))) {
            return 'This role cannot change prices or products.';
        }

        return '';
    }

    /** Fixed POS phrases only. Never quote an exception, an input value or a provider response. */
    public static function reason(int $status, array $messages): string
    {
        if ($status >= 500) {
            return 'The POS could not complete this request. Check its status in the POS.';
        }
        $known = EvaHands::known($messages);
        foreach ($known as $message) {
            if (strlen($message) <= 180 && ! preg_match('~SQLSTATE|exception|stack trace|[\\\\/@<>]|\.php|token|secret~i', $message)) {
                return $message;
            }
        }

        return match ($status) {
            401 => 'Sign in again.',
            403 => 'This action is unavailable to this role or shop.',
            404 => 'The record or page is unavailable in this shop or branch.',
            409 => 'The record has changed. Check it before preparing another request.',
            419 => 'The page expired. Open it again.',
            429 => 'Too many requests. Wait a minute.',
            default => 'The POS rejected the submitted details. Check the form in the POS.',
        };
    }

    public static function tick(mixed $value): ?bool
    {
        if (! is_string($value) && ! is_bool($value) && ! is_int($value)) {
            return null;
        }
        if (is_bool($value)) {
            return $value;
        }

        return match (strtolower(trim((string) $value))) {
            '1', 'yes', 'true', 'on' => true,
            '0', 'no', 'false', 'off' => false,
            default => null,
        };
    }

    public static function normalize(array &$fields, array $rules, string $prefix = ''): bool
    {
        foreach ($fields as $key => &$value) {
            $name = $prefix.(is_int($key) ? '*' : $key);
            if (preg_match('/\b(boolean|accepted)\b/', $rules[$name] ?? '') || in_array($key, config('ra_eva_hands.tells_customer'), true)) {
                $tick = self::tick($value);
                if ($tick === null) {
                    return false;
                }
                $value = $tick;
            } elseif (is_array($value) && ! self::normalize($value, $rules, $name.'.')) {
                return false;
            }
        }

        return true;
    }
}
