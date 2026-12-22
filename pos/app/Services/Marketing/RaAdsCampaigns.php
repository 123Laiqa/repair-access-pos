<?php

namespace App\Services\Marketing;

use App\Http\Controllers\RaSeoSettingsController;
use App\Services\RaMarketing;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Google Ads campaign maker (Taswar's campaign ladder, 22 Dec). The POS drafts a small local Search campaign; the owner
 * sees every word, the area and the budget, and approves. Only then is it created at Google, and always paused. A second
 * press starts it. Budget changes, starting and pausing are owner presses too: nothing here runs on a schedule.
 */
final class RaAdsCampaigns
{
    /** Order, default area in miles and allowed range, from Taswar's team. null = the shop must say. */
    public const KINDS = [
        'phones' => ['name' => 'Phone, tablet and laptop repairs', 'miles' => 5, 'min' => 3, 'max' => 7, 'about' => 'Start here. Suits every shop.'],
        'gaming' => ['name' => 'Gaming PC and console repairs', 'miles' => 10, 'min' => 5, 'max' => 15, 'about' => 'Customers travel further for this work.'],
        'collection' => ['name' => 'Pick-up and drop-off repairs', 'miles' => null, 'min' => 1, 'max' => 25, 'about' => 'Only if you collect and return devices.'],
    ];

    /** Searches the ads stay away from: people looking for work, lessons, or a maker's own support line. */
    public const NEGATIVES = ['jobs', 'job', 'salary', 'course', 'training', 'how to', 'diy', 'tutorial', 'customer service', 'support number', 'helpline', 'wholesale'];

    public static function on(): bool
    {
        return RaMarketing::adsOn() && (bool) config('ra_marketing.google_ads.campaigns') && Schema::hasTable('ra_google_ads_campaigns');
    }

    public static function connection(int $shop): ?object
    {
        return DB::table('ra_marketing_connections')->where('ra_shop_id', $shop)->where('platform', 'google_ads')->where('status', 'active')
            ->where('provider', RaMarketing::adsClient()->name())->first();
    }

    /** Honest starting text for the owner to edit. It makes no promises about price, speed, warranty or brands. */
    public static function defaults(string $kind, object $branch): array
    {
        $town = trim((string) ($branch->city ?? ''));
        $in = fn (string $s) => $town !== '' && mb_strlen("$s in $town") <= 30 ? "$s in $town" : null;
        [$heads, $desc, $words] = match ($kind) {
            'gaming' => [['Gaming PC Repairs', 'Games Console Repairs', $in('Console Repairs'), $in('PC Repairs')],
                ['Independent repair shop for gaming PCs and games consoles. Call or visit us for a price.', 'Tell us the model and the fault. We explain your options before any work starts.'],
                ['gaming pc repair', 'console repair', 'games console repair', 'pc repair near me', 'console repair near me', 'gaming laptop repair']],
            'collection' => [['Phone Repair Pick-Up', 'We Collect, Repair, Return', $in('Repair Collection'), 'Pick-Up and Drop-Off'],
                ['Independent repair shop. We collect your device, repair it and bring it back.', 'Call us to check we cover your address and to get a price.'],
                ['phone repair pick up', 'phone repair collection', 'laptop repair collection', 'mobile phone repair at home', 'phone repair pick up near me']],
            default => [['Phone and Tablet Repairs', 'Laptop Repairs', $in('Phone Repairs'), $in('Laptop Repairs')],
                ['Independent repair shop for phones, tablets and laptops. Call or visit us for a price.', 'Tell us the model and the fault. We explain your options before any work starts.'],
                ['phone repair', 'phone repair near me', 'mobile phone repair shop', 'phone screen repair', 'tablet repair', 'ipad screen repair', 'laptop repair', 'laptop repair near me']],
        };
        if ($town !== '') array_unshift($words, mb_strtolower(['gaming' => 'console repair ', 'collection' => 'phone repair '][$kind] ?? 'phone repair ').mb_strtolower($town));
        $host = RaSeoSettingsController::hosts((int) $branch->ra_shop_id)[0] ?? null;
        return ['miles' => self::KINDS[$kind]['miles'], 'budget' => 5, 'url' => $host ? 'https://'.$host.'/' : '', 'phone' => (string) ($branch->phone ?? ''),
            'headlines' => array_values(array_filter(array_merge($heads, ['Local Independent Repair Shop', 'Call or Visit Our Shop', 'Ask Us for a Quote']), fn ($h) => $h && mb_strlen($h) <= 30)),
            'descriptions' => $desc, 'keywords' => $words];
    }

    /** Checks the owner's form and returns the exact campaign that will be shown for approval. */
    public static function spec(string $kind, object $branch, array $d): array
    {
        $k = self::KINDS[$kind];
        $lines = fn (string $s) => array_values(array_unique(array_filter(array_map(fn ($l) => trim(preg_replace('/\s+/u', ' ', $l)), preg_split('/\R/u', $s)), fn ($l) => $l !== '')));
        $heads = $lines((string) $d['headlines']); $descs = $lines((string) $d['descriptions']); $words = array_values(array_unique(array_map('mb_strtolower', $lines((string) $d['keywords']))));
        $phone = preg_replace('/[\s().-]+/', '', (string) $d['phone']);
        $url = (string) $d['url']; $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $err = [];
        if ($d['miles'] < $k['min'] || $d['miles'] > $k['max']) $err['miles'] = "Choose between {$k['min']} and {$k['max']} miles for this campaign.";
        if (count($heads) < 3 || count($heads) > 15) $err['headlines'] = 'Use 3 to 15 headlines, one on each line.';
        foreach ($heads as $h) if (mb_strlen($h) > 30 || str_contains($h, '!')) $err['headlines'] = "“{$h}” is too long (30 letters at most) or has an exclamation mark, which Google refuses in headlines.";
        if (count($descs) < 2 || count($descs) > 4) $err['descriptions'] = 'Use 2 to 4 descriptions, one on each line.';
        foreach ($descs as $x) if (mb_strlen($x) > 90) $err['descriptions'] = '“'.mb_substr($x, 0, 40).'…” is too long. Use 90 letters at most.';
        foreach (array_merge($heads, $descs) as $x) if (preg_match('/\d[\d\s]{8,}\d/', $x)) $err['headlines'] = 'Google does not allow phone numbers in the ad text. Your number is added as a call button.';
        if (!$words || count($words) > 50) $err['keywords'] = 'Use 1 to 50 searches, one on each line.';
        foreach ($words as $w) if (mb_strlen($w) > 80 || count(explode(' ', $w)) > 10 || !preg_match("/^[\\p{L}\\p{N} '&.+-]+$/u", $w)) $err['keywords'] = "“{$w}” can't be used. Use plain words, 10 at most.";
        if (!preg_match('/^(\+44|0)\d{9,10}$/D', $phone)) $err['phone'] = 'Enter a UK phone number customers can call.';
        if (!str_starts_with($url, 'https://') || !preg_match('/^([a-z0-9-]+\.)+[a-z]{2,}$/D', $host) || parse_url($url, PHP_URL_USER)) $err['url'] = 'Enter your website address, starting https://';
        if (!trim((string) $branch->postcode)) $err['branch_id'] = 'Add this branch\'s postcode in Branches first, so Google knows where to show the ads.';
        if ($err) throw ValidationException::withMessages($err);
        return ['kind' => $kind, 'branch' => (string) $branch->name, 'address' => ['streetAddress' => trim((string) $branch->address), 'cityName' => trim((string) $branch->city), 'postalCode' => strtoupper(trim((string) $branch->postcode)), 'countryCode' => 'GB'],
            'miles' => (int) $d['miles'], 'url' => $url, 'phone' => $phone, 'headlines' => $heads, 'descriptions' => $descs, 'keywords' => $words, 'negatives' => self::NEGATIVES];
    }

    /** Fingerprint of what is on the owner's screen; approval of an older version is refused. */
    public static function fingerprint(object $c): string
    {
        return hash('sha256', $c->id.'|'.$c->daily_pence.'|'.$c->spec);
    }

    public static function ref(object $c): string { return 'RA-'.$c->ra_shop_id.'-'.$c->id; }

    /** One all-or-nothing request: budget, paused campaign, area, language, avoided searches, ad group, ad, keywords, call button. */
    public static function operations(object $c, string $customer): array
    {
        $s = json_decode($c->spec, true);
        $r = fn (string $type, int $n) => "customers/$customer/$type/-$n";
        $campaign = $r('campaigns', 2); $group = $r('adGroups', 3);
        $name = self::KINDS[$s['kind']]['name'].' · '.$s['branch'].' · '.self::ref($c);
        $ops = [
            ['campaignBudgetOperation' => ['create' => ['resourceName' => $r('campaignBudgets', 1), 'name' => $name, 'amountMicros' => (string) ($c->daily_pence * 10000), 'deliveryMethod' => 'STANDARD', 'explicitlyShared' => false]]],
            ['campaignOperation' => ['create' => ['resourceName' => $campaign, 'name' => $name, 'status' => 'PAUSED', 'advertisingChannelType' => 'SEARCH', 'campaignBudget' => $r('campaignBudgets', 1),
                'targetSpend' => ['cpcBidCeilingMicros' => (string) (min(200, $c->daily_pence) * 10000)], 'containsEuPoliticalAdvertising' => 'DOES_NOT_CONTAIN_EU_POLITICAL_ADVERTISING',
                'networkSettings' => ['targetGoogleSearch' => true, 'targetSearchNetwork' => false, 'targetContentNetwork' => false, 'targetPartnerSearchNetwork' => false],
                'geoTargetTypeSetting' => ['positiveGeoTargetType' => 'PRESENCE']]]],
            ['campaignCriterionOperation' => ['create' => ['campaign' => $campaign, 'proximity' => ['address' => array_filter($s['address']), 'radius' => $s['miles'], 'radiusUnits' => 'MILES']]]],
            ['campaignCriterionOperation' => ['create' => ['campaign' => $campaign, 'language' => ['languageConstant' => 'languageConstants/1000']]]],
        ];
        foreach ($s['negatives'] as $w) $ops[] = ['campaignCriterionOperation' => ['create' => ['campaign' => $campaign, 'negative' => true, 'keyword' => ['text' => $w, 'matchType' => 'PHRASE']]]];
        $ops[] = ['adGroupOperation' => ['create' => ['resourceName' => $group, 'name' => $name, 'campaign' => $campaign, 'status' => 'ENABLED', 'type' => 'SEARCH_STANDARD']]];
        $text = fn ($a) => array_map(fn ($t) => ['text' => $t], $a);
        $ops[] = ['adGroupAdOperation' => ['create' => ['adGroup' => $group, 'status' => 'ENABLED', 'ad' => ['finalUrls' => [$s['url']], 'responsiveSearchAd' => ['headlines' => $text($s['headlines']), 'descriptions' => $text($s['descriptions'])]]]]];
        foreach ($s['keywords'] as $w) $ops[] = ['adGroupCriterionOperation' => ['create' => ['adGroup' => $group, 'status' => 'ENABLED', 'keyword' => ['text' => $w, 'matchType' => 'PHRASE']]]];
        $ops[] = ['assetOperation' => ['create' => ['resourceName' => $r('assets', 4), 'callAsset' => ['countryCode' => 'GB', 'phoneNumber' => $s['phone']]]]];
        $ops[] = ['campaignAssetOperation' => ['create' => ['campaign' => $campaign, 'asset' => $r('assets', 4), 'fieldType' => 'CALL']]];
        return $ops;
    }

    /** Creates the approved campaign at Google, paused. Safe to press again: an earlier attempt that got through is found by its reference. */
    public static function create(object $c, int $user): void
    {
        $conn = self::connection((int) $c->ra_shop_id) ?? throw new RuntimeException('Connect Google Ads first.');
        $claimed = DB::table('ra_google_ads_campaigns')->where('id', $c->id)->where('ra_shop_id', $c->ra_shop_id)->where('spec', $c->spec)->where('daily_pence', $c->daily_pence)
            ->where(fn ($q) => $q->where('status', 'draft')->orWhere(fn ($q) => $q->where('status', 'creating')->where('claimed_at', '<', now()->subMinutes(3))))
            ->update(['status' => 'creating', 'customer_id' => $conn->account_id, 'claimed_at' => now(), 'approved_by' => $user, 'approved_at' => now(), 'last_error' => null, 'updated_at' => now()]);
        if (!$claimed) throw new RuntimeException('This campaign changed or is already being created. Wait three minutes, then check it again.');
        $client = RaMarketing::adsClient();
        try {
            if ($c->status === 'creating' && $c->customer_id && $c->customer_id !== $conn->account_id) throw new RuntimeException('This campaign was being made in another Ads account. Choose that account again first.');
            $found = $client->findCampaign($conn, self::ref($c));
            if (!$found) {
                $a = $client->account($conn);
                if ($a['manager']) throw new RuntimeException('This is a Google Ads manager account, which cannot run ads. Choose another account.');
                if ($a['currency'] !== 'GBP') throw new RuntimeException('This Google Ads account does not use pounds, so the daily budget would be wrong. Choose an account in pounds.');
                $ops = self::operations($c, (string) $conn->account_id);
                $client->mutate($conn, $ops, true); // Google checks everything first and creates nothing
                $res = $client->mutate($conn, $ops, false);
                $found = ['campaign' => $res[1] ?? '', 'budget' => $res[0] ?? '', 'status' => 'PAUSED'];
            }
        } catch (ConnectionException) {
            DB::table('ra_google_ads_campaigns')->where('id', $c->id)->update(['last_error' => 'Google did not answer, so we can\'t tell if it was created. Wait three minutes, then press Check again.', 'updated_at' => now()]);
            throw new RuntimeException('Google did not answer. Wait three minutes, then press Check again.');
        } catch (RuntimeException $e) {
            // A draft goes back to a draft. An unclear earlier attempt stays unclear until Google can be asked.
            DB::table('ra_google_ads_campaigns')->where('id', $c->id)->update(['status' => $c->status, 'customer_id' => $c->customer_id, 'last_error' => mb_substr($e->getMessage(), 0, 250), 'updated_at' => now()]);
            throw $e;
        }
        DB::table('ra_google_ads_campaigns')->where('id', $c->id)->update(['status' => $found['status'] === 'ENABLED' ? 'on' : 'paused',
            'google_campaign' => $found['campaign'], 'google_budget' => $found['budget'], 'updated_at' => now()]);
        RaMarketing::audit((int) $c->ra_shop_id, $user, 'marketing.ads_campaign_created', ['campaign' => $c->id, 'daily_pence' => (int) $c->daily_pence, 'account' => $conn->account_id]);
    }

    public static function setRunning(object $c, int $user, bool $on): void
    {
        self::change($c, ['campaignOperation' => ['update' => ['resourceName' => $c->google_campaign, 'status' => $on ? 'ENABLED' : 'PAUSED'], 'updateMask' => 'status']],
            ['status' => $on ? 'on' : 'paused'], $user, $on ? 'marketing.ads_campaign_started' : 'marketing.ads_campaign_paused', ['daily_pence' => (int) $c->daily_pence]);
    }

    public static function setBudget(object $c, int $user, int $pence): void
    {
        self::change($c, ['campaignBudgetOperation' => ['update' => ['resourceName' => $c->google_budget, 'amountMicros' => (string) ($pence * 10000)], 'updateMask' => 'amountMicros']],
            ['daily_pence' => $pence], $user, 'marketing.ads_campaign_budget', ['from' => (int) $c->daily_pence, 'to' => $pence]);
    }

    private static function change(object $c, array $op, array $save, int $user, string $action, array $details): void
    {
        $conn = self::connection((int) $c->ra_shop_id) ?? throw new RuntimeException('Connect Google Ads first.');
        if ($conn->account_id !== $c->customer_id) throw new RuntimeException('This campaign is in another Google Ads account. Choose that account first.');
        if (!$c->google_campaign || !$c->google_budget) throw new RuntimeException('This campaign is not at Google yet.');
        try {
            RaMarketing::adsClient()->mutate($conn, [$op], false);
        } catch (ConnectionException) {
            throw new RuntimeException('Google did not answer, so we can\'t tell if that worked. Check this campaign in Google Ads.');
        }
        DB::table('ra_google_ads_campaigns')->where('id', $c->id)->update($save + ['last_error' => null, 'updated_at' => now()]);
        RaMarketing::audit((int) $c->ra_shop_id, $user, $action, ['campaign' => $c->id] + $details);
    }

    /** What Google says now, so a change made in Google Ads itself is not hidden. null when Google cannot be asked. */
    public static function live(object $c): ?array
    {
        $conn = self::connection((int) $c->ra_shop_id);
        if (!$conn || !$c->google_campaign || $conn->account_id !== $c->customer_id) return null;
        try {
            $f = RaMarketing::adsClient()->findCampaign($conn, self::ref($c));
        } catch (ConnectionException|RuntimeException) {
            return null;
        }
        if ($f && in_array($f['status'], ['ENABLED', 'PAUSED'], true)) {
            $now = ['status' => $f['status'] === 'ENABLED' ? 'on' : 'paused'] + ($f['budget_micros'] ? ['daily_pence' => (int) round($f['budget_micros'] / 10000)] : []);
            DB::table('ra_google_ads_campaigns')->where('id', $c->id)->update($now);
        }
        return $f ?? ['status' => 'REMOVED', 'ad_check' => null];
    }
}
