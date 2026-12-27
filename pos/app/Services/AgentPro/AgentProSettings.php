<?php

namespace App\Services\AgentPro;

use App\Services\RaPlatformAccounts;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Everything Super Admin can change about Repair Agent Pro. The figures are the owner's draft plan of 22 Dec 2026. */
final class AgentProSettings
{
    public const TIERS = ['lite' => 'Repair Agent Lite', 'standard' => 'Repair Agent Standard', 'premium' => 'Repair Agent Premium', 'pro' => 'Repair Agent Pro', 'pro_plus' => 'Repair Agent Pro Plus'];
    public const PROVIDERS = ['anthropic' => 'Anthropic (Claude)', 'openai' => 'OpenAI'];

    /** Never offered to the agent: they charge money, message customers, or touch tax, payments or outside access. */
    public const NEVER = ['retail-checkout', 'retail-returns', 'retail-till', 'retail-vat', 'royal-mail', 'website-customer-receipts', 'growth-centre', 'accounting-sync', 'catalogue-api', 'trade-credit', 'retail-customer-app'];

    public static function defaults(): array
    {
        $d = [];
        // tier => [messages a day, voice minutes a month, may use the stronger model]
        foreach (['lite' => [20, 10, 0], 'standard' => [50, 30, 0], 'premium' => [100, 100, 1], 'pro' => [150, 1200, 1], 'pro_plus' => [300, 3000, 1]] as $t => [$m, $v, $s]) {
            $d["{$t}_messages"] = $m;
            $d["{$t}_voice"] = $v;
            $d["{$t}_ptt"] = 0; // push to talk minutes a month: off until the owner sets a number
            $d["{$t}_strong"] = $s;
        }
        return $d + [
            'voice_day_percent' => 20, 'month_cap_pence' => 5000, 'first' => 'anthropic',
            'anthropic_on' => 0, 'anthropic_model' => 'claude-haiku-5-5', 'anthropic_in' => '8', 'anthropic_out' => '40',
            'anthropic_strong_model' => 'claude-sonnet-5-6', 'anthropic_strong_in' => '158', 'anthropic_strong_out' => '790',
            // Left blank on purpose: the names and prices are typed in from OpenAI's own page when the account is set up.
            'openai_on' => 0, 'openai_model' => '', 'openai_in' => '', 'openai_out' => '',
            'openai_strong_model' => '', 'openai_strong_in' => '', 'openai_strong_out' => '',
            'switches' => implode(',', array_diff(array_keys(RaShopFeatures::DEFINITIONS), self::NEVER)),
        ];
    }

    public static function ready(): bool
    {
        return (bool) config('ra_agent_pro.enabled') && Schema::hasTable('ra_agent_pro_settings');
    }

    public static function all(): array
    {
        return array_replace(self::defaults(), DB::table('ra_agent_pro_settings')->pluck('value', 'key')->all());
    }

    public static function save(array $in, int $user): void
    {
        foreach (array_intersect_key($in, self::defaults()) as $k => $v) {
            DB::table('ra_agent_pro_settings')->updateOrInsert(['key' => $k], ['value' => (string) $v, 'updated_by' => $user, 'updated_at' => now(), 'created_at' => now()]);
        }
    }

    /** The shop's allowance, or null when it has no Repair Agent tier. */
    public static function tier(int $shop): ?array
    {
        $t = DB::table('ra_agent_pro_shops')->where('ra_shop_id', $shop)->value('tier');
        if (!isset(self::TIERS[$t])) return null;
        $s = self::all();
        return FirstYearGifts::apply($shop, ['key' => $t, 'name' => self::TIERS[$t], 'messages' => (int) $s["{$t}_messages"], 'voice' => (int) $s["{$t}_voice"], 'ptt' => (int) $s["{$t}_ptt"], 'strong' => (bool) $s["{$t}_strong"]], $s);
    }

    /** @return string[] switches the agent may offer to change */
    public static function switches(): array
    {
        return array_values(array_diff(array_intersect(explode(',', (string) self::all()['switches']), array_keys(RaShopFeatures::DEFINITIONS)), self::NEVER));
    }

    /** @return array<int, array{provider: string, model: string, in: float, out: float, key: string}> first choice first */
    public static function models(bool $strong): array
    {
        if (!config('ra_agent_pro.paid_ai')) return [];
        $s = self::all();
        $out = [];
        foreach (array_unique([$s['first'], ...array_keys(self::PROVIDERS)]) as $p) {
            if (!isset(self::PROVIDERS[$p]) || !$s["{$p}_on"]) continue;
            $x = $strong ? "{$p}_strong_" : "{$p}_";
            // A model with no price would run without counting towards the cap, so it is never used.
            if (!$s[$x.'model'] || !is_numeric($s[$x.'in']) || !is_numeric($s[$x.'out'])) continue;
            $key = RaPlatformAccounts::available() ? RaPlatformAccounts::get($p, 'api_key') : null;
            if ($key) $out[] = ['provider' => $p, 'model' => $s[$x.'model'], 'in' => (float) $s[$x.'in'], 'out' => (float) $s[$x.'out'], 'key' => $key];
        }
        return $out;
    }
}
