<?php

namespace App\Services\Marketing;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Read-only Google Ads reporting for the shop's own account. Needs an OAuth client whose Cloud project has Google Ads API access. */
final class GoogleAdsApiClient implements GoogleAdsClient
{
    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    public const API = 'https://googleads.googleapis.com/';

    public function __construct(private array $config) {}

    public function name(): string { return 'google'; }

    public function authUrl(string $state, string $redirect): string
    {
        return self::AUTH_URL.'?'.http_build_query(['client_id' => $this->client()[0], 'redirect_uri' => $redirect, 'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/adwords', 'access_type' => 'offline', 'prompt' => 'consent', 'state' => $state]);
    }

    public function exchange(string $code, string $redirect): array
    {
        $t = Http::asForm()->timeout(20)->post(self::TOKEN_URL, ['code' => $code, 'client_id' => $this->client()[0],
            'client_secret' => $this->client()[1], 'redirect_uri' => $redirect, 'grant_type' => 'authorization_code']);
        if (!$t->successful() || !$t->json('access_token')) throw new RuntimeException('Google did not accept the sign-in.');
        $access = (string) $t->json('access_token');
        $ids = $this->list($access, (bool) ($this->config['direct_oauth'] ?? false));
        if (!$ids) throw new RuntimeException('No Google Ads account was found for this sign-in.');
        return ['access' => $access, 'refresh' => $t->json('refresh_token'), 'expires_in' => (int) $t->json('expires_in', 3600),
            'account_id' => $ids[0], 'account_name' => \App\Services\RaMarketing::adsAccountName($ids[0]), 'accounts' => $ids];
    }

    public function accounts(object $connection): array
    {
        return $this->list($this->accessToken($connection), ($connection->ads_auth_context ?? null) === 'direct');
    }

    /** @return list<string> */
    private function list(string $access, bool $direct = false): array
    {
        $r = $this->api($access, $direct)->get(self::API.$this->config['api_version'].'/customers:listAccessibleCustomers');
        if (!$r->successful()) throw new RuntimeException($this->problem($r));
        $ids = [];
        foreach ((array) $r->json('resourceNames') as $n) if (preg_match('/^customers\/(\d{10})$/D', (string) $n, $m)) $ids[] = $m[1];
        return $ids;
    }

    /** @return array{0:string,1:string} its own keys, or the shared Google sign-in app */
    private function client(): array
    {
        return \App\Services\RaGoogleConnect::client($this->config['client_id'] ?? null, $this->config['client_secret'] ?? null);
    }

    public function daily(object $connection, string $from, string $to): array
    {
        abort_unless(preg_match('/^\d{10}$/', (string) $connection->account_id) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to), 422);
        $query = "SELECT segments.date, metrics.impressions, metrics.clicks, metrics.cost_micros, metrics.conversions, customer.currency_code "
            ."FROM customer WHERE segments.date BETWEEN '$from' AND '$to'";
        $rows = [];
        foreach ($this->search($connection, $query) as $row) {
            $rows[] = ['day' => (string) ($row['segments']['date'] ?? ''), 'impressions' => (int) ($row['metrics']['impressions'] ?? 0),
                'clicks' => (int) ($row['metrics']['clicks'] ?? 0), 'cost_micros' => (int) ($row['metrics']['costMicros'] ?? 0),
                'conversions' => (float) ($row['metrics']['conversions'] ?? 0), 'currency' => (string) ($row['customer']['currencyCode'] ?? 'GBP')];
        }
        return $rows;
    }

    public function campaigns(object $connection, string $from, string $to): array
    {
        abort_unless(preg_match('/^\d{10}$/', (string) $connection->account_id) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to), 422);
        $where = " FROM campaign WHERE segments.date BETWEEN '$from' AND '$to' AND campaign.status != 'REMOVED'";
        $out = [];
        foreach ($this->search($connection, 'SELECT campaign.id, campaign.name, campaign.status, campaign_budget.amount_micros, metrics.clicks, metrics.cost_micros'.$where) as $row) {
            $out[(string) ($row['campaign']['id'] ?? '')] = ['name' => (string) ($row['campaign']['name'] ?? ''), 'status' => (string) ($row['campaign']['status'] ?? ''),
                'budget_micros' => isset($row['campaignBudget']['amountMicros']) ? (int) $row['campaignBudget']['amountMicros'] : null,
                'clicks' => (int) ($row['metrics']['clicks'] ?? 0), 'cost_micros' => (int) ($row['metrics']['costMicros'] ?? 0), 'calls' => null];
        }
        try {
            // Asked for separately: if Google will not give call figures, the rest of the table still shows.
            foreach ($this->search($connection, 'SELECT campaign.id, metrics.phone_calls'.$where) as $row) {
                $id = (string) ($row['campaign']['id'] ?? '');
                if (isset($out[$id])) $out[$id]['calls'] = (int) ($row['metrics']['phoneCalls'] ?? 0);
            }
        } catch (RuntimeException) {
        }
        return array_values($out);
    }

    public function detail(object $connection, string $from, string $to): array
    {
        abort_unless(preg_match('/^\d{10}$/D', (string) $connection->account_id) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $from) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $to), 422);
        $when = " WHERE segments.date BETWEEN '$from' AND '$to'";
        // Each question is asked on its own: when Google won't answer one, that part stays null and the rest still shows.
        $ask = function (string $q) use ($connection) { try { return $this->search($connection, $q); } catch (RuntimeException) { return null; } };
        $add = function (?array $rows, callable $key) { if ($rows === null) return null; $out = []; foreach ($rows as $r) if (($k = $key($r)) !== null) $out[$k] = ($out[$k] ?? 0) + (int) ($r['metrics']['clicks'] ?? 0); arsort($out); return $out; };
        $out = ['hours' => $add($ask('SELECT segments.day_of_week, segments.hour, metrics.clicks FROM campaign'.$when), fn ($r) => ($r['segments']['dayOfWeek'] ?? '').':'.(int) ($r['segments']['hour'] ?? 0)),
            'devices' => $add($ask('SELECT segments.device, metrics.clicks FROM campaign'.$when), fn ($r) => (string) ($r['segments']['device'] ?? 'OTHER')),
            'types' => $add($ask('SELECT segments.click_type, metrics.clicks FROM campaign'.$when), fn ($r) => (string) ($r['segments']['clickType'] ?? 'OTHER')),
            'towns' => $add($ask('SELECT segments.geo_target_city, metrics.clicks FROM user_location_view'.$when), fn ($r) => (string) ($r['segments']['geoTargetCity'] ?? ''))];
        if ($out['towns']) {
            $ids = array_slice(array_filter(array_keys($out['towns']), fn ($n) => preg_match('/^geoTargetConstants\/\d+$/D', $n)), 0, 50); $names = [];
            foreach ($ids ? (array) $ask("SELECT geo_target_constant.resource_name, geo_target_constant.name FROM geo_target_constant WHERE geo_target_constant.resource_name IN ('".implode("', '", $ids)."')") : [] as $r) $names[$r['geoTargetConstant']['resourceName'] ?? ''] = (string) ($r['geoTargetConstant']['name'] ?? '');
            $towns = []; foreach ($out['towns'] as $id => $n) { $k = $names[$id] ?? 'Other places'; $towns[$k] = ($towns[$k] ?? 0) + $n; }
            arsort($towns); $out['towns'] = $names ? $towns : null;
        }
        return $out;
    }

    public function calls(object $connection, string $from): array
    {
        abort_unless(preg_match('/^\d{10}$/D', (string) $connection->account_id) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $from), 422);
        $out = [];
        foreach ($this->search($connection, "SELECT call_view.resource_name, call_view.start_call_date_time, call_view.call_duration_seconds, customer.time_zone FROM call_view WHERE call_view.start_call_date_time >= '$from 00:00:00'") as $r) {
            $v = $r['callView'] ?? [];
            if (($connection->ads_auth_context ?? null) === 'direct') {
                $resource = $v['resourceName'] ?? '';
                $time = $v['startCallDateTime'] ?? '';
                $zone = $r['customer']['timeZone'] ?? '';
                $duration = $v['callDurationSeconds'] ?? null;
                if (!is_string($resource) || strlen($resource) > 190
                    || !preg_match('#^customers/'.$connection->account_id.'/callViews/[A-Za-z0-9_.~-]+$#D', $resource)
                    || !is_string($zone) || !in_array($zone, \DateTimeZone::listIdentifiers(), true)
                    || !is_string($time) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $time)
                    || !(is_int($duration) || is_string($duration)) || !preg_match('/^\d{1,8}$/D', (string) $duration)) continue;
                $local = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $time, new \DateTimeZone($zone));
                if (!$local) continue;
                if ($local->format('Y-m-d H:i:s') !== $time) continue;
                // Reject repeated wall times at the end of daylight saving.
                $epoch = $local->getTimestamp();
                foreach ($local->getTimezone()->getTransitions($epoch - 86400, $epoch + 86400) as $transition) {
                    $alternative = $epoch + $local->getOffset() - $transition['offset'];
                    if ($alternative !== $epoch && $local->setTimestamp($alternative)->format('Y-m-d H:i:s') === $time) continue 2;
                }
                $out[] = ['id' => $resource, 'at' => \Carbon\CarbonImmutable::instance($local)->utc(), 'seconds' => (int) $duration];
                continue;
            }
            try { $at = \Carbon\CarbonImmutable::parse((string) ($v['startCallDateTime'] ?? ''), $r['customer']['timeZone'] ?? 'Europe/London')->utc(); } catch (\Throwable) { continue; }
            if (!empty($v['resourceName']) && !empty($v['startCallDateTime'])) $out[] = ['id' => (string) $v['resourceName'], 'at' => $at, 'seconds' => (int) ($v['callDurationSeconds'] ?? 0)];
        }
        return $out;
    }

    /** Confirm exact directly accessible non-manager account, with no manager header. */
    public function verifyDirectAdvertiser(object $connection): bool
    {
        if (($connection->ads_auth_context ?? null) !== 'direct' || !in_array($connection->account_id, $this->accounts($connection), true)) return false;
        $c = $this->search($connection, 'SELECT customer.id, customer.manager FROM customer LIMIT 1')[0]['customer'] ?? [];
        return (string) ($c['id'] ?? '') === $connection->account_id && ($c['manager'] ?? null) === false;
    }

    public function account(object $connection): array
    {
        $c = $this->search($connection, 'SELECT customer.currency_code, customer.manager FROM customer LIMIT 1')[0]['customer'] ?? [];
        return ['currency' => (string) ($c['currencyCode'] ?? ''), 'manager' => (bool) ($c['manager'] ?? false)];
    }

    public function findCampaign(object $connection, string $ref): ?array
    {
        abort_unless(preg_match('/^RA-\d+-\d+$/D', $ref), 422);
        $row = $this->search($connection, "SELECT campaign.resource_name, campaign.status, campaign.campaign_budget, campaign_budget.amount_micros FROM campaign WHERE campaign.name LIKE '%$ref' AND campaign.status != 'REMOVED' LIMIT 1")[0] ?? null;
        if (!$row) return null;
        $check = null;
        try {
            $check = $this->search($connection, "SELECT ad_group_ad.policy_summary.approval_status FROM ad_group_ad WHERE campaign.name LIKE '%$ref' AND ad_group_ad.status != 'REMOVED' LIMIT 1")[0]['adGroupAd']['policySummary']['approvalStatus'] ?? null;
        } catch (RuntimeException) {
        }
        return ['campaign' => (string) $row['campaign']['resourceName'], 'budget' => (string) ($row['campaign']['campaignBudget'] ?? ''), 'status' => (string) $row['campaign']['status'],
            'budget_micros' => isset($row['campaignBudget']['amountMicros']) ? (int) $row['campaignBudget']['amountMicros'] : null, 'ad_check' => $check];
    }

    public function words(object $connection, string $ref): array
    {
        abort_unless(preg_match('/^RA-\d+-\d+$/D', $ref), 422);
        $where = " WHERE campaign.name LIKE '%$ref' AND campaign.status != 'REMOVED' AND ";
        $topics = fn (array $p) => array_values(array_filter(array_map(fn ($t) => (string) ($t['topic'] ?? ''), (array) ($p['policyTopicEntries'] ?? []))));
        $out = ['ad' => null, 'ad_group' => null, 'ad_checks' => [], 'keywords' => [], 'texts' => []];
        foreach ($this->search($connection, 'SELECT ad_group_ad.ad.resource_name, ad_group.resource_name, ad_group_ad.policy_summary.approval_status, ad_group_ad.policy_summary.policy_topic_entries FROM ad_group_ad'.$where."ad_group_ad.status != 'REMOVED' LIMIT 1") as $r) {
            $p = $r['adGroupAd']['policySummary'] ?? [];
            $out['ad'] = $r['adGroupAd']['ad']['resourceName'] ?? null; $out['ad_group'] = $r['adGroup']['resourceName'] ?? null;
            $out['ad_checks'][] = ['text' => 'The whole ad', 'status' => (string) ($p['approvalStatus'] ?? ''), 'reasons' => $topics($p)];
        }
        foreach ($this->search($connection, 'SELECT ad_group_criterion.resource_name, ad_group_criterion.keyword.text, ad_group_criterion.approval_status, ad_group_criterion.disapproval_reasons FROM ad_group_criterion'.$where."ad_group_criterion.type = 'KEYWORD' AND ad_group_criterion.negative = FALSE AND ad_group_criterion.status != 'REMOVED'") as $r) {
            $k = $r['adGroupCriterion'] ?? [];
            $out['keywords'][] = ['resource' => (string) ($k['resourceName'] ?? ''), 'text' => (string) ($k['keyword']['text'] ?? ''), 'status' => (string) ($k['approvalStatus'] ?? ''), 'reasons' => array_values((array) ($k['disapprovalReasons'] ?? []))];
        }
        try {
            // Verdicts on single headlines and descriptions are extra detail; the page works without them.
            foreach ($this->search($connection, 'SELECT asset.text_asset.text, ad_group_ad_asset_view.policy_summary FROM ad_group_ad_asset_view'.$where."ad_group_ad_asset_view.field_type IN ('HEADLINE', 'DESCRIPTION') AND ad_group_ad_asset_view.enabled = TRUE") as $r) {
                $p = $r['adGroupAdAssetView']['policySummary'] ?? [];
                $out['texts'][] = ['text' => (string) ($r['asset']['textAsset']['text'] ?? ''), 'status' => (string) ($p['approvalStatus'] ?? ''), 'reasons' => $topics($p)];
            }
        } catch (RuntimeException) {
        }
        return $out;
    }

    public function ideas(object $connection, array $seeds): array
    {
        abort_unless(preg_match('/^\d{10}$/D', (string) $connection->account_id), 422);
        $r = $this->api($this->accessToken($connection), ($connection->ads_auth_context ?? null) === 'direct')->post(self::API.$this->config['api_version'].'/customers/'.$connection->account_id.':generateKeywordIdeas',
            ['language' => 'languageConstants/1000', 'geoTargetConstants' => ['geoTargetConstants/2826'], 'keywordPlanNetwork' => 'GOOGLE_SEARCH', 'pageSize' => 100, 'keywordSeed' => ['keywords' => array_slice(array_values($seeds), 0, 20)]]);
        if (!$r->successful()) throw new RuntimeException($this->problem($r));
        $out = array_map(fn ($i) => ['text' => mb_strtolower((string) ($i['text'] ?? '')), 'searches' => (int) ($i['keywordIdeaMetrics']['avgMonthlySearches'] ?? 0)], (array) $r->json('results'));
        usort($out, fn ($a, $b) => $b['searches'] <=> $a['searches']);
        return $out;
    }

    public function mutate(object $connection, array $operations, bool $check): array
    {
        abort_unless(preg_match('/^\d{10}$/D', (string) $connection->account_id), 422);
        $r = $this->api($this->accessToken($connection), ($connection->ads_auth_context ?? null) === 'direct')->post(self::API.$this->config['api_version'].'/customers/'.$connection->account_id.'/googleAds:mutate', ['mutateOperations' => $operations] + ($check ? ['validateOnly' => true] : []));
        if (!$check && $r->serverError()) throw new \Illuminate\Http\Client\ConnectionException('Google gave an unclear answer.'); // it may have gone through
        if (!$r->successful()) throw new RuntimeException($this->problem($r));
        $names = [];
        foreach ((array) $r->json('mutateOperationResponses') as $res) $names[] = (string) (array_values((array) $res)[0]['resourceName'] ?? '');
        if (!$check && (count($names) !== count($operations) || in_array('', $names, true))) throw new \Illuminate\Http\Client\ConnectionException('Google gave an unclear answer.');
        return $names;
    }

    /** Runs one read-only report query. @return list<array> */
    private function search(object $connection, string $query): array
    {
        $r = $this->api($this->accessToken($connection), ($connection->ads_auth_context ?? null) === 'direct')->post(self::API.$this->config['api_version'].'/customers/'.$connection->account_id.'/googleAds:searchStream', ['query' => $query]);
        if (!$r->successful()) throw new RuntimeException($this->problem($r));
        $rows = [];
        foreach ((array) $r->json() as $batch) foreach (($batch['results'] ?? []) as $row) $rows[] = $row;
        return $rows;
    }

    /** Google's refusal in words the owner can act on; otherwise Google's own message, shortened. */
    private function problem(\Illuminate\Http\Client\Response $r): string
    {
        $body = $r->body();
        if (preg_match('/NOT_APPROVED_FOR_PRODUCTION|DEVELOPER_TOKEN_NOT_APPROVED|only approved for use with test accounts/i', $body)) {
            return 'Google has not yet approved Repair Access to read live Google Ads accounts. Your account is safe; the figures appear once Google approves.';
        }
        if (str_contains($body, 'SERVICE_DISABLED')) return 'The Google Ads API is not switched on in the Repair Access Google Cloud project yet.';
        if (str_contains($body, 'CUSTOMER_NOT_ENABLED')) return 'This Google Ads account is not active yet. Finish setting it up in Google Ads.';
        if (str_contains($body, 'REQUESTED_METRICS_FOR_MANAGER')) return 'This is a Google Ads manager account, which has no ads of its own. Choose another account.';
        // Changes come back with one reason per problem, which is far more useful than "Request contains an invalid argument".
        $why = array_values(array_unique(array_filter(array_map(fn ($e) => (string) ($e['message'] ?? ''), array_merge(...array_map(fn ($d) => (array) ($d['errors'] ?? []), (array) $r->json('error.details')))))));
        if ($why) return mb_substr('Google Ads said: '.implode(' ', array_slice($why, 0, 3)), 0, 250);
        return mb_substr('Google Ads said '.$r->status().': '.($r->json('0.error.message') ?? $r->json('error.message') ?? ''), 0, 250);
    }

    private function accessToken(object $c): string
    {
        if ($c->token_encrypted && $c->token_expires_at && now()->addMinute()->lt($c->token_expires_at)) return Crypt::decryptString($c->token_encrypted);
        abort_unless($c->refresh_encrypted, 409, 'Connect Google Ads again.');
        $t = Http::asForm()->timeout(20)->post(self::TOKEN_URL, ['client_id' => $this->client()[0], 'client_secret' => $this->client()[1],
            'refresh_token' => Crypt::decryptString($c->refresh_encrypted), 'grant_type' => 'refresh_token']);
        if (!$t->successful() || !$t->json('access_token')) throw new RuntimeException('Google Ads sign-in has expired. Connect it again.');
        DB::table('ra_marketing_connections')->where('id', $c->id)->where('account_id', $c->account_id)->where('refresh_encrypted', $c->refresh_encrypted)->where('status', 'active')->update(['token_encrypted' => Crypt::encryptString((string) $t->json('access_token')),
            'token_expires_at' => now()->addSeconds((int) $t->json('expires_in', 3600)), 'updated_at' => now()]);
        return (string) $t->json('access_token');
    }

    private function api(string $token, bool $direct = false)
    {
        // Google retired developer tokens on 9 Sep 2026: access now follows the Cloud project. Sent only if one is still set.
        $headers = empty($this->config['developer_token']) ? [] : ['developer-token' => (string) $this->config['developer_token']];
        if (!$direct && !empty($this->config['login_customer_id'])) $headers['login-customer-id'] = preg_replace('/\D/', '', (string) $this->config['login_customer_id']);
        return Http::withToken($token)->withHeaders($headers)->acceptJson()->timeout(30);
    }
}
