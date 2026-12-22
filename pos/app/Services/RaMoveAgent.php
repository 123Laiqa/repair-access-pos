<?php

namespace App\Services;

use App\Models\User;
use App\Services\Switching\RaSwitchImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reading a shop's old POS through the browser its owner shares (owner, 22 Dec 2026). The owner signs in there themselves.
 *  - Lists go from the owner's browser straight into an import draft, with the same preview and confirm as an uploaded file.
 *    The helper, person or AI, is told only the column headings and the number of rows.
 *  - Screens: the names and places of menus and buttons become a suggested layout, which the owner applies and can undo.
 * Needs the owner's own okay on top of the move's, and works only for what they ticked. Off unless RA_SHOP_MOVE_AGENT.
 */
final class RaMoveAgent
{
    public const KINDS = ['collect_table', 'collect_screen'];
    /** What an AI helper may do in a move. Never typing, keys or reading a page's text. */
    public const AI_KINDS = ['collect_table', 'collect_screen', 'navigate', 'click', 'scroll', 'back'];
    public const SCREENS = ['menu' => 'Main menu', 'sell' => 'Selling screen', 'repair' => 'Repair screen'];

    /** Our menu button => names other systems use for it, whole label. */
    private const NAMES = [
        'overview' => 'dashboard|home|overview|today',
        'checkout' => 'pos|point of sale|checkout|register|cash register|till|sell|new sale|sale|quick sale|take payment',
        'page-book' => 'new ticket|new repair|new job|new work order|book in|book repair|check ?in|create ticket|create repair|add ticket|add repair|intake',
        'page-board' => 'repair board|job board|ticket board|board|workflow|kanban',
        'repairs' => 'repairs?|tickets?|repair tickets?|jobs?|work ?orders?|service|services|manage tickets',
        'page-customers' => 'customers?|clients?|contacts?|people',
        'stock' => 'inventory|stock|items?|products?|catalog(ue)?|parts|items and orders',
        'page-returns' => 'returns?|refunds?|returns and refunds|rma',
        'page-invoices' => 'invoices?|sales|orders?|transactions?|sales history|receipts?|past sales|payments',
        'page-purchase' => 'purchase orders?|purchasing|purchases?|suppliers?|vendors?|pos and vendors|stock orders?',
        'page-reports' => 'reports?|reporting|analytics|insights|statistics',
        'marketing' => 'marketing|campaigns?|promotions?|engage',
        'website' => 'website|online store|online|web ?store|ecommerce',
        'mailbox' => 'mail|mailbox|email|inbox|messages',
        'features' => 'apps|add ?ons|integrations|plugins|app store|settings|setup|admin|configuration|preferences',
    ];

    public static function on(): bool
    {
        return (bool) config('ra_shop_move.agent') && RaShopMove::enabled() && RaShopMove::browserReady() && Schema::hasColumn('ra_shop_moves', 'agent_agreed_at');
    }

    /** Offered for this old system: its terms are not known to forbid it. */
    public static function offered(object $m): bool
    {
        return self::on() && !in_array($m->source_system, config('ra_shop_move.agent_blocked'), true);
    }

    public static function aiAllowed(object $m): bool
    {
        return self::offered($m) && $m->agent_agreed_at && in_array($m->source_system, config('ra_shop_move.ai_allowed'), true) && RaBrowserAssist::settings()->ai_enabled;
    }

    public static function agreement(object $m): string
    {
        $name = $m->source_system === 'other' ? 'our old system' : RaSwitchImport::SYSTEMS[$m->source_system];
        return "A Soft Access helper, or their AI assistant, may open the lists I ticked in $name, in the tab I share, and copy them here for me to check. They may also note the names and places of its menus and buttons. "
            .'I sign in myself and never share my password. My agreement with '.$name.' lets me do this.';
    }

    public static function agree(User $u, object $m, ?int $branch): void
    {
        abort_unless(self::offered($m), 404);
        DB::table('ra_shop_moves')->where('id', $m->id)->where('ra_shop_id', $u->ra_shop_id)->update(['agent_agreed_at' => now(), 'agent_agreed_text' => self::agreement($m), 'ra_branch_id' => $branch, 'updated_at' => now()]);
        self::audit($m, (int) $u->id, 'shop_move.agent_agreed', []);
    }

    /** Taking the okay back also closes the shared browser. What was already copied waits for the owner, or goes when they finish. */
    public static function withdraw(User $u, object $m): void
    {
        if ($s = RaShopMove::session($m)) app(RaBrowserAssist::class)->end($s, 'customer', $u->id);
        DB::table('ra_shop_moves')->where('id', $m->id)->update(['agent_agreed_at' => null, 'updated_at' => now()]);
        self::audit($m, (int) $u->id, 'shop_move.agent_stopped', []);
    }

    /** The open move a shared-browser session belongs to. */
    public static function moveFor(int $session): ?object
    {
        if (!RaShopMove::enabled()) return null;
        $m = DB::table('ra_shop_moves')->where('session_id', $session)->where('status', 'open')->first();
        if ($m) $m->covers = json_decode($m->covers, true) ?: [];
        return $m;
    }

    /** Checks a step for a move and returns what to send. Called when a step is queued; the owner is asked again in their browser. */
    public static function payload(object $s, string $kind, array $in): array
    {
        $no = fn (string $why) => throw ValidationException::withMessages(['kind' => $why]);
        $m = self::moveFor((int) $s->id);
        if (!$m || !self::offered($m)) $no('This is only for a shop moving over from an old system that allows it.');
        if (!$m->agent_agreed_at) $no('The owner has not given their okay for this yet.');
        if ($kind === 'collect_screen') {
            if (!in_array('layout', $m->covers, true)) $no('The owner did not tick a similar button layout.');
            $screen = (string) ($in['screen'] ?? 'menu');
            if (!isset(self::SCREENS[$screen])) $no('Choose the main menu, selling or repair screen.');
            return ['screen' => $screen];
        }
        $record = (string) ($in['record'] ?? '');
        if (!isset(RaSwitchImport::KINDS[$record]) || !in_array($record, $m->covers, true)) $no('The owner did not tick that list.');
        if (in_array($record, RaSwitchImport::BRANCH_KINDS, true) && !$m->ra_branch_id) $no('The owner needs to choose a branch first.');
        return ['record' => $record, 'table' => max(0, min(4, (int) ($in['table'] ?? 0)))];
    }

    /** What the browser sent back. Returns the short line the helper sees; records themselves are never put in the log. */
    public static function receive(object $s, object $command, string $json): string
    {
        $m = self::moveFor((int) $s->id);
        abort_unless($m && self::offered($m) && $m->agent_agreed_at, 409);
        $d = json_decode($json, true);
        if (!is_array($d)) throw ValidationException::withMessages(['result' => 'That could not be read.']);
        $p = json_decode((string) $command->payload, true) ?: [];
        return $command->kind === 'collect_table' ? self::keepRows($m, $p['record'], $d) : self::keepScreen($m, $p['screen'], $d);
    }

    private static function keepRows(object $m, string $kind, array $d): string
    {
        $cells = fn ($r) => array_map(fn ($v) => is_scalar($v) ? Str::limit(trim((string) $v), 1000, '') : '', array_values((array) $r));
        $head = $cells($d['headings'] ?? []);
        $rows = array_map($cells, array_slice(array_values((array) ($d['rows'] ?? [])), 0, 500));
        $import = app(RaSwitchImport::class);
        $read = $import->shape(array_merge([$head], $rows));
        return DB::transaction(function () use ($m, $kind, $read, $import) {
            DB::table('ra_shop_moves')->where('id', $m->id)->lockForUpdate()->first();
            $heads = json_encode($read['headings']);
            $page = hash('sha256', json_encode($read['rows']));
            $draft = null; $new = $read['rows'];
            foreach (self::drafts($m)->where('kind', $kind) as $i) {
                if (json_encode(json_decode($i->headings, true)) !== $heads) continue;
                $have = json_decode($i->rows, true);
                $pages = json_decode((string) $i->result, true)['pages'] ?? [];
                if (in_array($page, $pages, true)) return 'This page was already copied, so nothing was added. '.count($have).' rows so far.';
                // Two pages of a list can overlap. Sale lines can be truly identical, so those are only compared page by page.
                if ($kind !== 'invoices') {
                    $seen = array_flip(array_map('json_encode', $have));
                    $new = array_values(array_filter($new, fn ($r) => !isset($seen[json_encode($r)])));
                }
                if (count($have) + count($new) <= config('ra_switch_import.max_rows')) $draft = [$i, $have, $pages];
            }
            if (!$new) return 'Every row on this page was already copied.';
            if ($draft) {
                [$i, $have, $pages] = $draft;
                $all = array_merge($have, $new);
                // A new updated_at also makes any preview the owner has open ask to be looked at again.
                DB::table('ra_switch_imports')->where('id', $i->id)->update(['rows' => json_encode($all), 'result' => json_encode(['pages' => [...$pages, $page]]),
                    'updated_at' => now()->max(\Illuminate\Support\Carbon::parse($i->updated_at)->addSecond())]);
                $total = count($all);
            } else {
                $total = count($new);
                DB::table('ra_switch_imports')->insert(['ra_shop_id' => $m->ra_shop_id, 'user_id' => $m->user_id, 'ra_branch_id' => in_array($kind, RaSwitchImport::BRANCH_KINDS, true) ? $m->ra_branch_id : null,
                    'kind' => $kind, 'source_system' => $m->source_system, 'file_name' => 'Shared browser, '.now()->format('j M Y'), 'headings' => $heads, 'rows' => json_encode($new),
                    'dropped_columns' => json_encode($read['dropped']), 'mapping' => json_encode($import->suggestMapping($kind, $read['headings'])), 'result' => json_encode(['pages' => [$page]]), 'created_at' => now(), 'updated_at' => now()]);
            }
            self::audit($m, null, 'shop_move.list_copied', ['kind' => $kind, 'added' => count($new), 'total' => $total]);
            return count($new).' rows added to '.RaSwitchImport::KINDS[$kind].". $total so far, waiting for the owner to check. Columns: ".Str::limit(implode(', ', $read['headings']), 300);
        }, 3);
    }

    /** Lists copied through the browser that the owner has not confirmed yet. */
    public static function drafts(object $m)
    {
        return DB::table('ra_switch_imports')->where('ra_shop_id', $m->ra_shop_id)->where('source_system', $m->source_system)->where('status', 'uploaded')
            ->where('created_at', '>=', $m->agreed_at)->where('file_name', 'like', 'Shared browser%')->orderBy('id')->get();
    }

    private static function keepScreen(object $m, string $screen, array $d): string
    {
        $n = fn ($v) => is_numeric($v) ? round(max(-1, min(2, (float) $v)), 3) : 0;
        $box = fn ($b) => ['x' => $n($b['x'] ?? 0), 'y' => $n($b['y'] ?? 0), 'w' => $n($b['w'] ?? 0), 'h' => $n($b['h'] ?? 0)];
        $text = fn ($v, $max) => Str::limit(trim(strip_tags(is_scalar($v) ? (string) $v : '')), $max, '');
        $items = [];
        foreach (array_slice((array) ($d['items'] ?? []), 0, 150) as $i) {
            $label = $text($i['label'] ?? '', 60);
            // Checked here as well as in the browser: nothing that looks like a person's details or a price is kept.
            if (!is_array($i) || $label === '' || preg_match('/@|\d{5}|[£$€]\s?\d/u', $label)) continue;
            $items[] = ['label' => $label, 'menu' => !empty($i['menu']), 'selector' => $text($i['selector'] ?? '', 300)] + $box($i);
        }
        $tables = array_map(fn ($t) => ['headings' => array_map(fn ($h) => $text($h, 120), array_slice((array) ($t['headings'] ?? []), 0, 60)), 'rows' => (int) ($t['count'] ?? 0)], array_slice(array_filter((array) ($d['tables'] ?? []), 'is_array'), 0, 5));
        DB::transaction(function () use ($m, $screen, $items, $d, $box) {
            $all = json_decode((string) DB::table('ra_shop_moves')->where('id', $m->id)->lockForUpdate()->value('screens'), true) ?: [];
            $all[$screen] = ['items' => array_map(fn ($i) => array_diff_key($i, ['selector' => 1]), $items), 'basket' => is_array($d['basket'] ?? null) ? $box($d['basket']) : null];
            DB::table('ra_shop_moves')->where('id', $m->id)->update(['screens' => json_encode($all), 'updated_at' => now()]);
        }, 3);
        // The helper needs the names and where to click to find the lists.
        return Str::limit(json_encode(['page' => $text($d['path'] ?? '', 200), 'lists' => $tables, 'buttons' => array_map(fn ($i) => ['label' => $i['label'], 'menu' => $i['menu'], 'selector' => $i['selector']], $items)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 19900, '');
    }

    /**
     * The layout the old screens suggest: the closest of ours, with the shop's own button order and basket side.
     * @return array{base: string, menu: list<string>, basket_left?: bool, big_tiles?: bool, match: list<array{0: string, 1: string}>, missing: list<string>}|null
     */
    public static function plan(object $m): ?array
    {
        $screens = json_decode((string) ($m->screens ?? ''), true) ?: [];
        $menu = $best = [];
        foreach ($screens as $s) {
            $items = array_values(array_filter($s['items'], fn ($i) => $i['menu'] && $i['x'] < 1 && $i['w'] > 0));
            if (count($items) > count($best)) $best = $items;
        }
        if (count($best) < 3) return null;
        // A menu down the side is read top to bottom, a menu along the top left to right.
        $spread = fn (string $k) => max(array_column($best, $k)) - min(array_column($best, $k));
        [$a, $b] = $spread('y') >= $spread('x') ? ['y', 'x'] : ['x', 'y'];
        usort($best, fn ($p, $q) => [$p[$a], $p[$b]] <=> [$q[$a], $q[$b]]);
        $match = $missing = [];
        foreach ($best as $i) {
            $key = self::key($i['label']);
            if (!$key) $missing[] = $i['label'];
            elseif (!in_array($key, $menu, true)) { $menu[] = $key; $match[] = [$i['label'], $key]; }
        }
        if (count($menu) < 3) return null;
        $has = fn (string $k) => in_array($k, $menu, true) ? array_search($k, $menu, true) : 99;
        $base = config('ra_shop_move.layouts.'.$m->source_system) ?: (min($has('page-book'), $has('page-board'), $has('repairs')) < $has('checkout') ? 'workshop' : 'till');
        $out = ['base' => $base, 'menu' => $menu, 'match' => $match, 'missing' => array_slice(array_values(array_unique($missing)), 0, 20)];
        if ($sell = $screens['sell'] ?? null) {
            if ($sell['basket']) $out['basket_left'] = $sell['basket']['x'] + $sell['basket']['w'] / 2 < 0.5;
            $big = array_filter($sell['items'], fn ($i) => !$i['menu'] && $i['w'] >= 0.07 && $i['w'] <= 0.4 && $i['h'] >= 0.09);
            if (count($big) >= 6) $out['big_tiles'] = true;
        }
        return $out;
    }

    private static function key(string $label): ?string
    {
        $l = trim(preg_replace('/[^a-z0-9 ]+/', ' ', str_replace('&', ' and ', mb_strtolower($label))));
        $l = trim(preg_replace(['/\s+/', '/ \d{1,3}$/'], [' ', ''], $l));
        foreach (self::NAMES as $key => $names) if (preg_match('/^(?:'.$names.')$/', $l)) return $key;
        return null;
    }

    private static function audit(object $m, ?int $actor, string $action, array $d): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $m->ra_shop_id, 'actor_id' => $actor, 'action' => $action, 'details' => json_encode(['move_id' => $m->id] + $d), 'created_at' => now(), 'updated_at' => now()]);
    }
}
