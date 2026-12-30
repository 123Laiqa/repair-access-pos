<?php

namespace App\Services;

use App\Services\Prices\RaPriceGrades;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RaSellKeyReview
{
    private const LOG = 'ra_sell_key_reviews';

    public function __construct(private RaTradeConditions $conditions) {}

    public static function enabled(): bool
    {
        return config('ra_exchange.sell_key_review') === true && RaExchangeReadiness::bound();
    }

    private function digest(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }

    // Include inactive and Junk records in collision checks. Even a replaced record
    // can still occupy a unique index slot. Never change the publication selector.
    private function snapshot(array $restore = []): array
    {
        $models = $this->conditions->reviewModels(3);
        $definitions = collect($this->conditions->definitions(3))->keyBy('id');
        $own = RaPriceGrades::ownWords(3, 'sell');
        $owners = $targets = $pending = $result = [];
        $rows = DB::table('ra_sell_valuations')->where('ra_shop_id', 3)->orderBy('id')->get();
        foreach ($rows as $v) {
            if (isset($restore[$v->id])) {
                $saved = $restore[$v->id];
                abort_unless($v->condition_variant_key === $saved['key'], 409);
                $v->condition_variant_key = $saved['v']['condition_variant_key'];
            }
            if ($v->condition_variant_key !== null) {
                $owners[strtolower(rtrim($v->condition_variant_key))][] = $v->id;
            }
            if ($v->condition_replacement_id !== null) {
                continue;
            }
            $model = $models->get($v->device_id);
            $condition = $definitions->get($v->trade_condition_id);
            $key = null;
            $legacy = [];
            try {
                if ($v->trade_condition_id) {
                    $key = $this->conditions->variantKey((int) $v->device_id, (int) $v->trade_condition_id, (array) $v);
                    $targets[$key][] = $v->id;
                }
                foreach ([$v->condition, $condition['name'] ?? ''] as $name) {
                    $legacy[] = $this->conditions->legacyKey((int) $v->device_id, (string) $name, (array) $v);
                }
            } catch (ValidationException) {
                abort(409, 'Invalid specifications. Review the saved values before proceeding.');
            }
            if (! $v->condition_variant_key || ! $v->trade_condition_id || $v->condition_review !== null) {
                foreach ($legacy as $alias) {
                    $pending[$alias] = true;
                }

                continue;
            }
            if ($key === $v->condition_variant_key) {
                continue;
            }
            $words = $model && $condition ? StorefrontCatalogue::bullets((object) [
                'trade_condition_id' => $condition['id'], 'model_type_id' => $model->type_id,
                'model_brand_id' => $model->brand_id, 'condition_bullets' => $condition['bullets'],
            ], $own) : [];
            $errors = [];
            if (! $v->active || $v->junked_at !== null) {
                $errors[] = 'Inactive or in Junk';
            }
            if (! $v->publish_website || ! empty($v->ask_quote) || $v->offer_pence <= 0) {
                $errors[] = 'Not a published priced offer';
            }
            if (! $model || ! $model->active || ! $model->type_id || ! $model->brand_id ||
                ! $condition || ! $condition['active'] || ! $this->conditions->matches($condition, $model)) {
                $errors[] = 'Invalid model or condition scope';
            }
            if (! preg_match('/^[a-f0-9]{64}$/D', $v->condition_variant_key)) {
                $errors[] = 'Malformed saved key';
            }
            $result[$v->id] = compact('v', 'model', 'condition', 'words', 'key', 'legacy', 'errors');
        }
        foreach ($result as &$row) {
            $key = $row['key'];
            if (count($targets[$key]) !== 1) {
                $row['errors'][] = 'Duplicate variant';
            }
            if (count($owners[strtolower(rtrim($row['v']->condition_variant_key))]) !== 1) {
                $row['errors'][] = 'Saved key conflict';
            }
            if (isset($owners[$key])) {
                $row['errors'][] = 'Key already occupied';
            }
            if (array_intersect_key($pending, array_flip($row['legacy']))) {
                $row['errors'][] = 'Unresolved legacy price';
            }
        }

        return $result;
    }

    private function revision(): int
    {
        return (int) DB::table(self::LOG)->where('ra_shop_id', 3)->max('id');
    }

    private function ticket(int $actor, string $action, array $rows, int $batch = 0): string
    {
        return Crypt::encryptString(json_encode(['sell-review-v1-'.$this->revision(), 3, $actor, $action, $batch,
            array_keys($rows), $this->digest($rows), now()->addMinutes(20)->timestamp], JSON_THROW_ON_ERROR));
    }

    private function verify(string $ticket, int $actor, string $action, array $rows, int $batch = 0): void
    {
        try {
            $data = json_decode(Crypt::decryptString($ticket), true);
        } catch (DecryptException) {
            abort(409, 'Invalid review. Start again.');
        }
        abort_unless(is_array($data) && count($data) === 8 && $data[7] >= now()->timestamp &&
            array_slice($data, 0, 7) === ['sell-review-v1-'.$this->revision(), 3, $actor, $action, $batch, array_keys($rows), $this->digest($rows)],
            409, 'Review changed or expired. Start again.');
    }

    public function preview(int $actor, ?array $ids = null, string $ticket = ''): array
    {
        abort_unless(self::enabled(), 403);
        $rows = $this->snapshot();
        $history = [];
        if ($ids !== null) {
            $this->verify($ticket, $actor, 'select', $rows);
            $rows = array_intersect_key($rows, array_flip($ids));
            $this->check($rows, count($ids));
            $action = 'apply';
        } else {
            $action = 'select';
            foreach (DB::table(self::LOG)->where('ra_shop_id', 3)->whereNull('reverted_at')->orderByDesc('id')->get() as $log) {
                $saved = $this->backup($log);
                $history[] = ['id' => $log->id, 'at' => $log->created_at, 'ids' => array_keys($saved),
                    'ticket' => $this->ticket($actor, 'undo', $saved, $log->id)];
            }
        }

        return compact('rows', 'action', 'history') + ['ticket' => $this->ticket($actor, $action, $rows), 'digest' => $this->digest($rows)];
    }

    private function check(array $rows, int $count): void
    {
        abort_unless($rows && count($rows) === $count, 409, 'Missing or changed offers.');
        foreach ($rows as $row) {
            abort_if((bool) $row['errors'], 409, 'Blocked offer in selection.');
        }
    }

    private function backup(object $log): array
    {
        $rows = json_decode(Crypt::decryptString($log->backup), true, 512, JSON_THROW_ON_ERROR);
        abort_unless($log->digest === $this->digest($rows), 409);

        return $rows;
    }

    public function commit(int $actor, string $ticket, array $ids, int $undo = 0): void
    {
        DB::transaction(function () use ($actor, $ticket, $ids, $undo) {
            abort_unless(DB::table('ra_shops')->where('id', 3)->where('status', 'approved')->lockForUpdate()->first(), 403);
            abort_unless(DB::table('users')->where('id', $actor)->where('ra_shop_id', 3)->whereNull('deleted_at')
                ->where('ra_status', 'active')->where('ra_role', 'owner')->lockForUpdate()->first(), 403);
            foreach (['ra_sell_valuations', 'ra_trade_conditions', 'ra_trade_condition_scopes', 'ra_catalog_devices',
                'ra_device_types', 'ra_device_brands', 'ra_grade_words', 'ra_price_page_shops', 'ra_frontend_sites',
                'ra_storefront_domains', 'ra_branches'] as $table) {
                DB::table($table)->where('ra_shop_id', 3)->lockForUpdate()->get(['ra_shop_id']);
            }
            abort_unless(self::enabled(), 403);
            $saved = [];
            if ($undo) {
                $log = DB::table(self::LOG)->where('ra_shop_id', 3)->where('id', $undo)->whereNull('reverted_at')->lockForUpdate()->first();
                abort_unless($log, 409);
                $saved = $this->backup($log);
                $ids = array_keys($saved);
            }
            $rows = array_intersect_key($this->snapshot($saved), array_flip($ids));
            $this->check($rows, count($ids));
            $this->verify($ticket, $actor, $undo ? 'undo' : 'apply', $rows, $undo);
            $digest = $this->digest($rows);
            if ($undo) {
                abort_unless($digest === $log->digest, 409);
                $batch = $undo;
                DB::table(self::LOG)->where('ra_shop_id', 3)->where('id', $batch)->update(['reverted_at' => now(), 'reverted_by' => $actor]);
            } else {
                $token = hash('sha256', $ticket);
                abort_if(DB::table(self::LOG)->where('ra_shop_id', 3)->where('token', $token)->exists(), 409);
                $batch = DB::table(self::LOG)->insertGetId(['ra_shop_id' => 3, 'actor_id' => $actor, 'digest' => $digest, 'token' => $token,
                    'backup' => Crypt::encryptString(json_encode($rows, JSON_THROW_ON_ERROR)), 'created_at' => now()]);
            }
            foreach ($rows as $id => $row) {
                $old = $row['v']->condition_variant_key;
                $new = $row['key'];
                $changed = DB::table('ra_sell_valuations')->where('ra_shop_id', 3)->where('id', $id)
                    ->where('condition_variant_key', $undo ? $new : $old)->update(['condition_variant_key' => $undo ? $old : $new, 'updated_at' => DB::raw('updated_at')]);
                abort_unless($changed === 1, 409);
            }
            $stored = DB::table('ra_sell_valuations')->where('ra_shop_id', 3)->whereIn('id', $ids)->get()->keyBy('id');
            foreach ($rows as $id => $row) {
                $expected = clone $row['v'];
                if (! $undo) {
                    $expected->condition_variant_key = $row['key'];
                }
                abort_unless((array) $stored->get($id) === (array) $expected, 409, 'Unexpected changes to the saved valuation.');
            }
            $visible = collect($this->conditions->publishedOffers(3))->keyBy('id');
            foreach ($rows as $id => $row) {
                abort_unless($visible->has($id) === ! $undo,409,'Publication checks failed.');
            }
            RaPriceGrades::audit(3,$actor,$undo ? 'sell_key_undo' : 'sell_key_review',compact('batch','digest','ids'));
        }, 3);
    }
}
