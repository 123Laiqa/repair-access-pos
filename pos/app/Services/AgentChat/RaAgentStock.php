<?php

namespace App\Services\AgentChat;

use App\Http\Controllers\RaStockFileController;
use App\Models\{RaBranch, User};
use App\Support\RaStockSpreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, Crypt, DB};
use Illuminate\Validation\ValidationException;

/**
 * A stock file in the chat. The checks and the load are the Stock spreadsheets page's own (RaStockFileController), so both
 * always agree: counts replace the branch's count, one wrong row stops the whole file, and there is no undo.
 */
final class RaAgentStock
{
    public const NOT_YOU = 'Only the shop owner or a manager can load stock.';
    private const FIELDS = ['sku' => ['SKU', 'your product code'], 'quantity' => ['Quantity', 'how many you have']];

    public static function allowed(User $u): bool
    {
        return in_array($u->ra_role, ['owner', 'manager'], true) && RaAgentChat::opens($u, 'ra.stock-files.index');
    }

    public static function template(array $missing = []): array
    {
        return ['type' => 'template', 'missing' => $missing, 'stock' => route('ra.stock-files.template', 'xlsx', false), 'products' => route('ra.supplier-files.template', 'xlsx', false)];
    }

    /** Checks the file and says what it found. Nothing is changed here. */
    public static function check(Request $r, User $u, object $t, string $name): void
    {
        if (!self::allowed($u)) { RaAgentChat::answer($t, self::NOT_YOU); return; }
        $branches = RaBranch::availableTo($u)->orderBy('name')->get(['id', 'name']);
        if ($branches->isEmpty()) { RaAgentChat::answer($t, 'You are not assigned to a branch yet, so there is nowhere to load stock. Ask the shop owner.'); return; }
        $branch = $branches->firstWhere('id', $r->integer('branch_id')) ?? ($branches->count() === 1 ? $branches->first() : null);
        if (!$branch) { RaAgentChat::answer($t, 'Which branch is this stock for?', ['type' => 'branch', 'name' => $name, 'branches' => $branches->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->all()]); return; }

        $files = app(RaStockFileController::class); // called with this same request
        $r->merge(['branch_id' => $branch->id]);
        try {
            $found = app()->call([$files, 'columns'])->getData();
            if ($missing = array_values(array_diff_key(self::FIELDS, $found['chosen']))) {
                RaAgentChat::answer($t, 'This is not the right template, so I have not changed your stock.', self::template($missing));
                return;
            }
            $r->merge(['token' => $found['token'], 'map' => $found['chosen'], 'duplicates' => 'reject']);
            $seen = app()->call([$files, 'preview'])->getData();
        } catch (ValidationException $e) {
            RaAgentChat::answer($t, 'I could not use this file, so I have not changed your stock. '.collect($e->errors())->flatten()->first(), self::template());
            return;
        }

        $names = DB::table('ra_products')->where('ra_shop_id', $u->ra_shop_id)->whereIntegerInRaw('id', array_column($seen['rows'], 'id'))->pluck('name', 'id');
        $rows = array_map(fn ($x) => ['name' => ($names[$x['id']] ?? $x['sku']).($x['serial'] !== '' ? ' · '.$x['serial'] : ''), 'sku' => $x['sku'], 'now' => $x['current'], 'new' => $x['quantity']], $seen['rows']);
        $card = ['type' => 'stock', 'branch' => $branch->name, 'rows' => $rows, 'issues' => []];
        if ($seen['issues']) {
            $n = count($seen['issues']);
            RaAgentChat::answer($t, 'This is the right template, but '.($n === 1 ? '1 row needs' : "$n rows need").' fixing. I have not changed your stock.',
                ['rows' => [], 'issues' => $seen['issues'], 'products' => route('ra.supplier-files.template', 'xlsx', false)] + $card);
            return;
        }
        $n = count($rows);
        if (!array_filter($rows, fn ($x) => $x['now'] !== $x['new'])) { RaAgentChat::answer($t, 'This is the right template, and every number already matches your POS. There is nothing to load.', $card); return; }
        $id = RaAgentChat::answer($t, 'Yes, this is the right template. '.($n === 1 ? 'The product matches' : "All $n products match").' your POS.', $card);
        Cache::put("agent-stock:$id", $seen['token'], now()->addMinutes((int) config('ra_agent_chat.file_minutes')));
    }

    /** The person's one tap. A second tap changes nothing. */
    public static function load(Request $r, User $u, int $message): object
    {
        abort_unless(self::allowed($u), 403, self::NOT_YOU);
        return DB::transaction(function () use ($r, $u, $message) {
            $m = DB::table('ra_support_chat_messages')->where('id', $message)->where('sender', 'system')->lockForUpdate()->first();
            abort_unless($m && $m->data, 404);
            $t = RaAgentChat::chat($u, (int) $m->thread_id);
            $d = json_decode($m->data, true);
            abort_unless($d['type'] === 'stock' && !$d['issues'], 404);
            if (!empty($d['loaded'])) return $t;
            $token = Cache::get("agent-stock:$message");
            abort_unless($token, 409, 'This check is more than '.config('ra_agent_chat.file_minutes').' minutes old. Add the file again.');
            $r->merge(['token' => $token]);
            app()->call([app(RaStockFileController::class), 'confirm']);
            $r->session()->forget('message'); // the Stock page's own notice; the chat says it instead
            $batch = json_decode(Crypt::decryptString($token), true)['data']['id'];
            DB::table('ra_support_chat_messages')->where('id', $message)->update(['data' => json_encode(['loaded' => true] + $d)]);
            Cache::forget("agent-stock:$message");
            RaAgentChat::answer($t, 'Done. Your stock is in the POS.', ['type' => 'loaded', 'count' => count($d['rows']), 'branch' => $d['branch'], 'stock' => route('ra.inventory', [], false),
                'receipt' => route('ra.stock-files.receipt', [$batch, 'xlsx'], false)]);
            return $t;
        });
    }
}
