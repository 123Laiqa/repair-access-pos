<?php

namespace App\Services\AgentChat;

use App\Models\User;
use App\Services\AgentPro\EvaVoice;
use App\Services\RaAppWeb;
use App\Services\Spt\RaSptDashboard as Spt;
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Support\Str;

/**
 * Eva's own tables (owner, 2 Jan 2027: "she should be opening me the specific section in her own view"). In shops that have an old dashboard
 * and are named in RA_EVA_TABLES_SHOPS she opens no pages: the section asked for is a table in her chat, typed or spoken, on phone and
 * computer, with Edit, Save, Delete, Approve, Reject and Cancel where the section has them. Prices she reads out, and saves after one yes.
 * Everything else is saved by the person's tap. Names, phones, emails and addresses go to the screen only, never into what Google is told.
 */
final class RaAgentTables
{
    public const TOOLS = ['show_table', 'change_price', 'change_row', 'page_button'];
    private const ROWS = 10;

    /** Section => its page, what people call it, the steps on a row, the columns shown (all when left out) and the choice it starts on. */
    private const SECTIONS = [
        'Prices' => ['page' => 'product-pricing', 'steps' => ['edit'], 'hide' => ['SKU', 'Category', 'Model'], 'said' => 'product pricing app prices website prices price of a part'],
        'Products' => ['page' => 'products', 'steps' => ['edit', 'delete'], 'hide' => ['Category', 'Brand', 'Device', 'Model'], 'said' => 'parts stock items'],
        'Waiting for approval' => ['page' => 'business-verification', 'steps' => ['approve', 'reject', 'edit', 'delete'], 'only' => 'pending', 'said' => 'business verification new customers new shops approvals pending customers'],
        'New phone sign-ins' => ['page' => 'device-logins', 'steps' => ['approve', 'reject'], 'only' => 'pending', 'said' => 'device logins new devices'],
        'Orders' => ['page' => 'orders', 'steps' => ['edit'], 'hide' => ['Method'], 'said' => 'app orders'],
        'Customers' => ['page' => 'app-customers', 'steps' => ['edit', 'suspend', 'reactivate'], 'said' => 'app customers shops users of the app'],
        'Support tickets' => ['page' => 'support-tickets', 'steps' => ['reply', 'edit'], 'said' => 'tickets messages from shops'],
        'Brands' => ['page' => 'brands', 'steps' => ['edit', 'delete'], 'hide' => ['Logo', 'Description'], 'said' => 'makers'],
        'Devices' => ['page' => 'devices', 'steps' => ['edit', 'delete'], 'hide' => ['Image'], 'said' => 'device types'],
        'Models' => ['page' => 'models', 'steps' => ['edit', 'delete'], 'hide' => ['Image', 'Categories'], 'said' => 'phone models'],
        'Accessory categories' => ['page' => 'accessory-categories', 'steps' => ['edit', 'delete'], 'hide' => ['Image'], 'said' => ''],
        'Accessories' => ['page' => 'accessory-products', 'steps' => [], 'said' => 'accessory products'],
        'Referrals' => ['page' => 'referrals', 'steps' => [], 'said' => 'refer a friend'],
        'Notifications sent' => ['page' => 'push-notifications', 'steps' => [], 'said' => 'push notifications announcements'],
        'Price lists' => ['page' => 'price-lists', 'steps' => [], 'said' => 'customer groups'],
        'Delivery types' => ['page' => 'delivery-types', 'steps' => [], 'said' => 'postage delivery options'],
        'Banners' => ['page' => 'ads', 'steps' => [], 'said' => 'ads advert'],
        'App pages' => ['page' => 'app-content', 'steps' => [], 'said' => 'app content'],
        'Team' => ['page' => 'users', 'steps' => [], 'said' => 'users staff'],
        'Roles' => ['page' => 'roles', 'steps' => [], 'said' => ''],
    ];

    public static function on(?User $u): bool
    {
        return $u !== null && $u->ra_status === 'active' && in_array($u->ra_role, ['owner', 'manager'], true) && EvaVoice::named((string) config('ra_agent_typed.tables_shops'), (int) $u->ra_shop_id)
            && Spt::opens((int) $u->ra_shop_id) && RaAgentChat::for($u);
    }

    private static function spt(User $u): Spt
    {
        Spt::use((int) $u->ra_shop_id); // the practice copy or the real service, decided again for every request
        return app(Spt::class);
    }

    /** What she reads before a chat or a call: her guide, and the sections by name. */
    public static function guide(): string
    {
        return trim((string) file_get_contents(resource_path('eva/tables.md')))."\n\n# The sections\n".implode("\n", array_map(fn ($n, $s) => "- $n".($s['said'] ? " ({$s['said']})" : '').': '.($s['steps'] ? implode(', ', $s['steps']) : 'look only'), array_keys(self::SECTIONS), self::SECTIONS));
    }

    /** @return list<array> her tools, in Google's shape */
    public static function tools(): array
    {
        $s = fn (string $d) => ['type' => 'STRING', 'description' => $d];
        $f = fn (string $n, string $d, array $p, array $need) => ['name' => $n, 'behavior' => 'BLOCKING', 'description' => $d, 'parameters' => ['type' => 'OBJECT', 'properties' => $p, 'required' => $need]];
        $section = $s('The section name, exactly as in the list of sections.');
        return [
            $f('show_table', 'Shows one section as a table in this chat and tells you how many there are. For Prices it also gives you the prices to read out.', ['section' => $section, 'search' => $s('What to find, such as Samsung S21 Ultra screen. Leave it out to show them all.'), 'only' => $s('Only when they asked for some of them, such as pending, accepted, shipped or open. Say all for every one.')], ['section']),
            $f('change_price', 'Changes prices of one part. The first call saves nothing: it shows a card and gives you the lines to read back. After their yes, call it again with agreed and nothing else.', ['part' => $s('The part, exactly as show_table named it.'), 'prices' => ['type' => 'ARRAY', 'description' => 'Every new price for this part.', 'items' => ['type' => 'OBJECT', 'properties' => ['list' => $s('The price list, such as Wholesale, or all.'), 'kind' => $s('app, web or both.'), 'price' => $s('The new price in pounds, such as 45 or 89.99. Only a number the person said.')], 'required' => ['list', 'kind', 'price']]],
                'agreed' => $s('Only after you read the lines back and they then said yes: the words they said.')], []),
            $f('change_row', 'Opens the form on one row of a table, with what they told you filled in. It saves nothing: they tap the button on the form.', ['section' => $section, 'find' => $s('Words the person said that are on that row.'), 'number' => ['type' => 'INTEGER', 'description' => 'The row number, when they said a number from the table on the screen.'], 'step' => $s('edit, approve, reject, delete, suspend, reactivate or reply, if the section has it.'),
                'values' => ['type' => 'ARRAY', 'description' => 'What to fill in, if they said it. To approve a customer "on the trade list", send the field Price list with the value trade.', 'items' => ['type' => 'OBJECT', 'properties' => ['field' => $s('The name of the box, such as Stock, Price list, Status or Reply.'), 'value' => $s('What to put in.')], 'required' => ['field', 'value']]]], ['section', 'step']),
            $f('page_button', 'Puts a button in the chat that opens a POS page. Only for a page that is not one of your sections. You never open it yourself.', ['page' => $s('The page name, exactly as in the page list.')], ['page']),
        ];
    }

    // ---------------------------------------------------------------- what she asks for

    /** @param callable(string): bool $yes did the person really say this, and is it a go-ahead? @return array{card: ?array, say: array} */
    public static function tool(User $u, string $name, array $a, callable $yes): array
    {
        $str = fn (string $k) => trim(is_scalar($a[$k] ?? null) ? mb_substr((string) $a[$k], 0, 200) : '');
        $no = fn (string $t, array $more = []) => ['card' => null, 'say' => ['error' => $t] + $more];
        if ($name === 'page_button') {
            $pages = EvaVoice::pages($u); $hit = array_values(array_filter(array_keys($pages), fn ($k) => self::key($k) === self::key($str('page'))));
            return $hit ? ['card' => ['type' => 'filled', 'links' => [['Open '.$hit[0], $pages[$hit[0]]['url']]], 'receipt' => null], 'say' => ['result' => 'The button is in the chat now. They press it themselves.']] : $no('There is no page with that name in the page list.');
        }
        if ($name === 'change_price') return self::price($u, $a, $yes);
        $section = self::section($str('section'));
        if ($section === null) return $no('There is no section with that name. Use one from the list of sections.', ['sections' => array_keys(self::SECTIONS)]);
        $spec = ['type' => 'table', 'section' => $section, 'q' => $name === 'show_table' ? $str('search') : '', 'only' => self::only($section, $str('only')), 'n' => 1];
        if ($name === 'show_table') {
            $t = self::rows($u, $spec);
            if (!$t['ok']) return $no($t['error']);
            if (!$t['total'] && $spec['q'] !== '' && $str('only') === '' && ($spec['only'] ?? '') !== '') $t = self::rows($u, $spec = ['only' => ''] + $spec); // not among those waiting: look at them all
            return ['card' => $spec, 'say' => self::say($spec, $t)];
        }
        return self::row($u, $spec, $a, $no);
    }

    private static function say(array $spec, array $t): array
    {
        $only = $spec['only'] !== '' ? $t['choices'][$spec['only']] ?? null : null;
        $out = ['on_their_screen' => $spec['section'].($only ? " ($only)" : ''), 'how_many' => $t['total'], 'rows_shown' => count($t['rows'])];
        if (!$t['total']) $out['note'] = $spec['q'] !== '' ? 'Nothing fits those words. Say so, and ask for the model or the part in other words.' : 'There are none. Say so.';
        elseif (!empty($t['loose'])) $out['note'] = 'No row has all of those words. These are the closest ones. Say that first, then ask which they mean.';
        if ($t['rows'] && self::SECTIONS[$spec['section']]['page'] === 'product-pricing') {
            $out['prices'] = array_map(fn ($r) => ['part' => $r['cells']['Item']] + array_map(fn ($v) => $v === '' ? 'no price yet' : $v, array_diff_key($r['cells'], ['Item' => 1])), $t['rows']);
            if ($t['missing']) $out = ['error' => 'The prices did not come through just now. Ask them to try again in a minute.'];
            elseif ($t['total'] > count($t['rows'])) $out['more'] = 'There are more. Ask which model and part they mean.';
        } elseif ($t['rows'] && self::SECTIONS[$spec['section']]['page'] === 'products') $out['parts'] = array_column(array_column($t['rows'], 'cells'), 'Product');
        elseif ($t['rows']) $out['names'] = 'The names and details are on their screen only. Do not guess them.';
        return $out;
    }

    /** One row's form, opened with what was said. Which row it is never goes back to Google. */
    private static function row(User $u, array $spec, array $a, callable $no): array
    {
        $step = mb_strtolower(trim((string) (is_scalar($a['step'] ?? null) ? $a['step'] : ''))); $find = trim((string) (is_scalar($a['find'] ?? null) ? mb_substr((string) $a['find'], 0, 200) : '')); $num = (int) ($a['number'] ?? 0);
        $has = self::SECTIONS[$spec['section']]['steps'];
        if ($step === 'save' || $step === 'change') $step = 'edit';
        if (!in_array($step, $has, true)) return $no($has ? 'That section has only these steps: '.implode(', ', $has).'.' : 'That section can only be looked at here.');
        $id = null; $last = Cache::get('agent-table-last:'.$u->id);
        if ($num > 0 && is_array($last) && $last['section'] === $spec['section']) $id = $last['ids'][$num - 1] ?? null;
        if ($id === null) {
            if ($find === '') return $no('Say which row: the words on it, or its number on the screen.');
            $t = self::rows($u, ['q' => $find] + $spec);
            if ($t['ok'] && !$t['total'] && $spec['only'] !== '') $t = self::rows($u, $spec = ['q' => $find, 'only' => ''] + $spec);
            if (!$t['ok']) return $no($t['error']);
            if (!$t['total']) return $no('No row has those words. Ask them to say it another way.');
            if ($t['total'] > 1) return ['card' => ['q' => $find] + $spec, 'say' => ['choose' => $t['total'].' rows fit that. They are on the screen with numbers. Ask which number, then call change_row again with it. Nothing was changed.']];
            $id = $t['rows'][0]['id'];
        }
        $fill = [];
        foreach (array_slice((array) ($a['values'] ?? []), 0, 12) as $v) if (is_array($v) && is_scalar($v['field'] ?? null) && is_scalar($v['value'] ?? null)) $fill[self::key((string) $v['field'])] = mb_substr((string) $v['value'], 0, 1000);
        $form = self::form($u, $spec['section'], (string) $id, $step, $fill);
        if (isset($form['error'])) return $no($form['error']);
        return ['card' => ['type' => 'table_form', 'section' => $spec['section'], 'id' => $id, 'step' => $step, 'fill' => $fill], 'say' => ['waiting' => 'The form is open on that row with what they said in it. Nothing is saved yet. Ask them to check it and tap "'.$form['yes'].'".', 'boxes' => array_column($form['fields'], 'label')] + ($form['note'] ? ['tell_them' => $form['note']] : [])];
    }

    // ---------------------------------------------------------------- the table

    private static function key(string $t): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($t)) ?? '');
    }

    private static function section(string $said): ?string
    {
        $k = self::key($said); if ($k === '') return null;
        foreach (self::SECTIONS as $n => $s) if (self::key($n) === $k || $s['page'] === str_replace(' ', '-', $k) || self::key(Spt::PAGES[$s['page']]['label']) === $k) return $n;
        foreach (self::SECTIONS as $n => $s) if (str_contains(' '.self::key($n.' '.$s['said']).' ', " $k ")) return $n;
        return null;
    }

    /** The choice list of a section, such as an order's status: [its name on the page, value => label]. */
    private static function choices(string $section): array
    {
        foreach (Spt::PAGES[self::SECTIONS[$section]['page']]['filters'] ?? [] as $name => $f) if (str_contains(strtolower($name), 'status')) return [$name, $f['options']];
        return [null, []];
    }

    private static function only(string $section, string $said): string
    {
        [, $all] = self::choices($section); $k = self::key($said);
        if ($k === '') return self::SECTIONS[$section]['only'] ?? '';
        if (in_array($k, ['waiting', 'new', 'waiting for approval'], true)) $k = 'pending';
        foreach ($all as $v => $l) if (self::key((string) $v) === $k || self::key($l) === $k) return (string) $v;
        return '';
    }

    /** @return array{ok: bool, error?: string, total: int, rows: list<array>, pages: int, choices: array, columns: list<string>, missing: bool, loose: bool} */
    public static function rows(User $u, array $spec): array
    {
        $def = self::SECTIONS[$spec['section']]; $page = $def['page']; [$by, $choices] = self::choices($spec['section']);
        $none = ['ok' => false, 'total' => 0, 'rows' => [], 'pages' => 1, 'choices' => $choices, 'columns' => [], 'missing' => false, 'loose' => false];
        $r = self::spt($u)->fetch($page, ['q' => $spec['q'] ?? '', 'by_words' => true, 'page' => max(1, (int) ($spec['n'] ?? 1)), 'per_page' => self::ROWS] + ($by && ($spec['only'] ?? '') !== '' ? [$by => $spec['only']] : []));
        if (!$r['ok']) return ['error' => $r['error'] ?? 'That section is not connected.'] + $none;
        $rows = [];
        foreach ($r['rows'] as $x) {
            foreach (['Item', 'Product'] as $c) if (isset($x['cells'][$c])) $x['cells'][$c] = self::part((string) ($x['cells']['Model'] ?? ''), (string) $x['cells'][$c]);
            $cells = isset($x['card']) ? ['Name' => $x['card']['title'], 'About' => trim(implode(' · ', array_filter([$x['card']['text'], $x['card']['meta'], implode(', ', $x['card']['badges'])])))] : array_diff_key($x['cells'], array_flip($def['hide'] ?? []));
            $rows[] = ['id' => $x['id'], 'cells' => $cells, 'steps' => $x['id'] && Spt::writesEnabled() ? self::steps($page, $def['steps'], $x['raw']) : []];
        }
        return ['ok' => true, 'total' => (int) $r['total'], 'rows' => $rows, 'pages' => (int) $r['pages'], 'columns' => $rows ? array_keys($rows[0]['cells']) : [], 'missing' => !empty($r['pricesMissing']), 'loose' => !empty($r['loose'])] + $none;
    }

    /** A part with the phone it is for: many are saved as only "OLED With Frame" under their model. */
    public static function part(string $model, string $name): string
    {
        $model = trim($model, " –-"); // a dash stands for none
        return $model === '' || !array_diff(Spt::words($model), Spt::words($name)) ? $name : "$model $name";
    }

    /** The steps that make sense for this row as it is now. */
    private static function steps(string $page, array $all, array $raw): array
    {
        $out = [];
        foreach ($all as $s) {
            $ok = match (true) {
                $page === 'business-verification' => $s === 'approve' ? ($raw['status'] ?? '') === 'pending' : (Spt::verifySteps() && ($s === 'delete' || ($raw['status'] ?? '') === 'pending')),
                $page === 'device-logins' => ($raw['status'] ?? '') === 'pending',
                $s === 'suspend' => ($raw['isActive'] ?? true) !== false,
                $s === 'reactivate' => ($raw['isActive'] ?? true) === false,
                default => true,
            };
            if ($ok) $out[] = $s;
        }
        return $out;
    }

    /** What the card on the screen asks for. */
    public static function view(User $u, array $spec): array
    {
        $section = self::section((string) ($spec['section'] ?? '')); abort_if($section === null, 404);
        $s = ['section' => $section, 'q' => mb_substr(trim((string) ($spec['q'] ?? '')), 0, 100), 'only' => (string) ($spec['only'] ?? ''), 'n' => max(1, min(1000, (int) ($spec['n'] ?? 1)))];
        $t = self::rows($u, $s);
        if ($t['ok']) Cache::put('agent-table-last:'.$u->id, ['section' => $section, 'ids' => array_column($t['rows'], 'id')], now()->addHours(2));
        return $s + $t + ['search' => !empty(Spt::PAGES[self::SECTIONS[$section]['page']]['search']), 'note' => $section === 'Waiting for approval' && !Spt::verifySteps() ? 'Reject, Edit and Delete are not on the app\'s own server yet, so only Approve is here.' : null];
    }

    // ---------------------------------------------------------------- a row's form, and the tap that saves it

    /** One record as the service has it now. */
    private static function record(User $u, string $page, string $id): ?array
    {
        if (!preg_match('/^[a-f0-9]{24}$/', $id)) return null;
        $spt = self::spt($u); $all = $page === 'app-customers' ? $spt->all('/customers', true) : $spt->records($page === 'product-pricing' ? 'products' : $page);
        foreach ($all as $x) if (($x['_id'] ?? null) === $id) return $x;
        return null;
    }

    /** @param array<string, string> $fill box name => what was said for it @return array{title: string, fields: list<array>, note: ?string, yes: string, danger: bool}|array{error: string} */
    public static function form(User $u, string $section, string $id, string $step, array $fill = []): array
    {
        $section = self::section($section); abort_if($section === null, 404); $def = self::SECTIONS[$section]; $page = $def['page'];
        if (!in_array($step, $def['steps'], true)) return ['error' => 'That can\'t be done here.'];
        try { $x = self::record($u, $page, $id); } catch (\Throwable) { return ['error' => 'The app\'s service did not answer just now. Try again in a minute.']; }
        if (!$x) return ['error' => 'That row is not there any more.'];
        if (!Spt::writesEnabled()) return ['error' => 'Changes are switched off.'];
        if (!in_array($step, self::steps($page, $def['steps'], Spt::safeRaw($x)), true)) return ['error' => $page === 'business-verification' && !Spt::verifySteps() ? 'The app\'s own server can\'t do that yet. Only Approve works for a shop that is waiting.' : 'That can\'t be done with this row as it is now.'];
        $f = fn (string $n, string $l, string $type, mixed $v = '', array $o = []) => ['name' => $n, 'label' => $l, 'type' => $type, 'value' => (string) $v, 'options' => $o];
        $yn = ['1' => 'Yes', '0' => 'No']; $shown = ($x['isActive'] ?? true) !== false ? '1' : '0'; $fields = []; $note = null; $yes = 'Save'; $danger = false; $title = in_array($page, ['product-pricing', 'products'], true) ? self::part((string) (is_array($x['model'] ?? null) ? $x['model']['name'] ?? '' : ''), (string) ($x['name'] ?? '')) : (string) ($x['name'] ?? '');
        switch ("$page $step") {
            case 'product-pricing edit':
                $spt = self::spt($u); $lists = $spt->priceLists();
                try { $now = $spt->allPrices()[$id] ?? []; } catch (\Throwable) { return ['error' => 'The prices did not come through just now. Try again in a minute.']; }
                foreach ($lists as $lid => $ln) foreach (['web' => 'Web', 'app' => 'App'] as $ch => $cl) $fields[] = $f("$lid|$ch", "$ln $cl", 'money', isset($now[$lid][$ch]) ? number_format($now[$lid][$ch], 2, '.', '') : '');
                $note = 'App customers get a message when an App price changes.'; break;
            case 'products edit': $fields = [$f('name', 'Name', 'text', $x['name'] ?? ''), $f('sku', 'SKU', 'text', $x['sku'] ?? ''), $f('stock', 'Stock', 'number', (int) ($x['stock'] ?? 0)), $f('active', 'Shown', 'select', $shown, $yn), $f('version', '', 'hidden', $x['updatedAt'] ?? '')]; break;
            case 'brands edit': case 'devices edit': case 'models edit': case 'accessory-categories edit':
                $fields = [$f('name', 'Name', 'text', $title), ...(in_array($page, ['brands', 'accessory-categories'], true) ? [$f('description', 'Description', 'text', $x['description'] ?? '')] : []), $f('active', 'Shown', 'select', $shown, $yn)]; break;
            case 'products delete': case 'brands delete': case 'devices delete': case 'models delete': case 'accessory-categories delete':
                $also = ['brands' => 'all its devices, models and products', 'devices' => 'all its models and products', 'models' => 'all its products'][$page] ?? null; $danger = true; $yes = 'Yes, delete it';
                $note = 'This takes '.$title.($also ? " and $also" : '').' out of the app and website for good. There is no undo.';
                if ($also) $fields = [$f('confirm_name', 'Type its name to delete it', 'text')];
                break;
            case 'business-verification approve':
                $title = (string) ($x['businessName'] ?? ''); $fields = [$f('price_list_id', 'Price list', 'select', '', ['' => 'Choose one'] + self::spt($u)->priceLists())]; $yes = 'Yes, approve'; $note = 'They get an email and an app message that they are approved, and then see the prices of that list.'; break;
            case 'business-verification reject': $title = (string) ($x['businessName'] ?? ''); $yes = 'Yes, reject'; $danger = true; $note = 'They stay without trade prices. No message is sent to them. They can ask again in the app.'; break;
            case 'business-verification delete': $title = (string) ($x['businessName'] ?? ''); $yes = 'Yes, delete it'; $danger = true; $note = 'This deletes the request, not their app account. There is no undo. No message is sent to them.'; break;
            case 'business-verification edit':
                $title = (string) ($x['businessName'] ?? ''); foreach (['businessName' => 'Business name', 'ownerName' => 'Owner', 'email' => 'Email', 'contact' => 'Phone', 'businessType' => 'Business type'] as $k => $l) $fields[] = $f($k, $l, 'text', is_scalar($x[$k] ?? null) ? $x[$k] : ''); break;
            case 'device-logins approve': $title = (string) ($x['userName'] ?? ''); $yes = 'Yes, let it in'; $note = 'This phone or tablet can then sign in to their account.'; break;
            case 'device-logins reject': $title = (string) ($x['userName'] ?? ''); $yes = 'Yes, reject'; $danger = true; $fields = [$f('reason', 'Reason (not needed)', 'text')]; $note = 'This phone or tablet can\'t sign in to their account.'; break;
            case 'orders edit': $title = 'Order '.(string) ($x['orderId'] ?? ''); $fields = [$f('status', 'Status', 'select', $x['orderStatus'] ?? '', Spt::ORDER_STATUSES), $f('user_id', '', 'hidden', Spt::safeRaw($x)['user_id'] ?? '')]; $note = 'The customer gets an email and an app message when an order\'s status changes.'; break;
            case 'app-customers edit': $fields = [$f('type', 'Discount', 'select', $x['discountType'] ?? 'none', ['none' => 'None', 'percentage' => 'Percent off', 'fixed' => 'Pounds off']), $f('value', 'How much', 'number', $x['discountValue'] ?? 0)]; break;
            case 'app-customers suspend': $fields = [$f('reason', 'Reason (not needed)', 'text')]; $yes = 'Yes, suspend'; $danger = true; $note = 'They can\'t use the app until you reactivate them.'; break;
            case 'app-customers reactivate': $yes = 'Yes, reactivate'; $note = 'They can use the app again.'; break;
            case 'support-tickets edit': $title = 'Ticket '.(string) ($x['ticketNumber'] ?? ''); $fields = [$f('status', 'Status', 'select', $x['status'] ?? '', Spt::TICKET_STATUSES)]; $note = 'The customer gets an app message when a ticket\'s status changes.'; break;
            case 'support-tickets reply':
                $title = 'Ticket '.(string) ($x['ticketNumber'] ?? ''); $one = self::spt($u)->ticket($id)['ticket'] ?? null; $fields = [$f('body', 'Reply', 'area')]; $yes = 'Send reply'; $note = 'The customer gets this reply in the app.';
                $said = $one ? [...($one['first'] !== '' ? [['Customer', $one['first']]] : []), ...array_map(fn ($m) => [$m['from'] === 'SPT' ? 'You' : 'Customer', $m['body']], array_slice($one['messages'], -6))] : []; break;
            default: return ['error' => 'That can\'t be done here.'];
        }
        foreach ($fields as &$b) $b['was'] = $b['value']; // as the service has it, so a change by someone else is noticed
        unset($b);
        // What was said goes into the box it names. A choice only takes one of its own answers.
        foreach ($fill as $k => $v) foreach ($fields as &$b) if ($b['type'] !== 'hidden' && (self::key($b['label']) === $k || ($k !== '' && count($fields) === 1))) {
            if ($b['type'] === 'select') {
                $w = trim(preg_replace('/\b(the|price|list)\b/', '', self::key($v)) ?? ''); $real = array_filter($b['options'], fn ($o) => $o !== '', ARRAY_FILTER_USE_KEY);
                $hit = array_filter($real, fn ($l, $o) => in_array(self::key($v), [self::key((string) $o), self::key($l)], true), ARRAY_FILTER_USE_BOTH) ?: ($w === '' ? [] : array_filter($real, fn ($l) => str_contains(' '.self::key($l).' ', " $w ")));
                if (count($hit) === 1) $b['value'] = (string) array_key_first($hit); // two that fit: they choose
            }
            else $b['value'] = in_array($b['type'], ['money', 'number'], true) ? preg_replace('/[£,\s%]/u', '', $v) : $v;
        }
        unset($b);
        return ['title' => $title, 'fields' => $fields, 'note' => $note, 'yes' => $yes, 'danger' => $danger, 'said' => $said ?? []];
    }

    /** The person's tap on a form. @return array{0: bool, 1: string} */
    public static function save(User $u, string $section, string $id, string $step, array $v, array $was): array
    {
        $section = self::section($section); abort_if($section === null, 404); $def = self::SECTIONS[$section]; $page = $def['page'];
        abort_unless(in_array($step, $def['steps'], true), 404);
        $v = array_map(fn ($x) => trim((string) (is_scalar($x) ? $x : '')), $v); $was = array_map(fn ($x) => trim((string) (is_scalar($x) ? $x : '')), $was);
        $spt = self::spt($u); $shop = (int) $u->ra_shop_id; $me = (int) $u->id;
        if ($page === 'product-pricing') {
            $in = ['price' => [], 'was' => []];
            foreach ($v as $k => $p) if (preg_match('/^([a-f0-9]{24})\|(web|app)$/', (string) $k, $m)) { $in['price'][$m[1]][$m[2]] = str_replace(['£', ','], '', $p); $in['was'][$m[1]][$m[2]] = $was[$k] ?? ''; }
            return self::done($u, $spt->setPrices($shop, $me, $id, $in, true));
        }
        $kind = ['products' => 'product', 'brands' => 'brand', 'devices' => 'device', 'models' => 'model', 'accessory-categories' => 'category'][$page] ?? null;
        if ($kind && !($page === 'products' && $step === 'edit')) {
            try { $x = self::record($u, $page, $id); } catch (\Throwable) { $x = null; }
            if (!$x) return [false, 'That row is not there any more, or the service did not answer. Nothing was changed.'];
            if ($step === 'delete') return self::done($u, $spt->change($shop, $me, "$kind-delete", $id, ['confirm_name' => in_array($kind, ['product', 'category'], true) ? (string) ($x['name'] ?? '') : ($v['confirm_name'] ?? '')]));
            $raw = Spt::safeRaw($x); // the boxes that are not shown here stay as they are
            return self::done($u, $spt->change($shop, $me, "$kind-save", $id, ['name' => $v['name'] ?? '', 'description' => $v['description'] ?? (string) $raw['description'], 'active' => $v['active'] ?? '1', 'categories' => array_map('ucfirst', (array) $raw['categories']),
                'brand' => $raw['brand'], 'device' => $raw['device'], 'release_year' => (string) $raw['releaseYear'], 'image' => str_starts_with((string) $raw['image'], 'https://') ? $raw['image'] : '']));
        }
        $do = ['products edit' => 'product-edit', 'business-verification approve' => 'verify-approve', 'business-verification reject' => 'verify-reject', 'business-verification edit' => 'verify-edit', 'business-verification delete' => 'verify-delete', 'device-logins approve' => 'device-approve', 'device-logins reject' => 'device-reject',
            'orders edit' => 'order-status', 'app-customers edit' => 'customer-discount', 'app-customers suspend' => 'customer-status', 'app-customers reactivate' => 'customer-status', 'support-tickets edit' => 'ticket-status', 'support-tickets reply' => 'ticket-reply'][$page.' '.$step];
        if ($do === 'verify-approve' && ($v['price_list_id'] ?? '') === '') return [false, 'Choose a price list first.'];
        if ($do === 'customer-status') $v['active'] = $step === 'suspend' ? '0' : '1';
        if (in_array($do, ['order-status', 'ticket-status'], true) && ($v['status'] ?? '') === ($was['status'] ?? null)) return [false, 'Nothing was changed.'];
        return self::done($u, $spt->change($shop, $me, $do, $id, $v));
    }

    private static function done(User $u, array $r): array
    {
        if ($r[0]) RaAgentShares::count((int) $u->ra_shop_id, (int) $u->id, 'tasks', 1);
        return [$r[0], strtr($r[1], ['Saved in SPT.' => 'Saved.', ' in SPT' => '', 'SPT said:' => 'The app said:', 'SPT' => 'The app\'s service', 'reload' => 'open the table again'])];
    }

    // ---------------------------------------------------------------- a price, read back and then one yes

    private static function asks(User $u): string { return 'agent-table-ask:'.$u->id; }

    /** The price change that waits for a yes, if there is one. */
    public static function waiting(User $u): ?array
    {
        $a = Cache::get(self::asks($u));
        return is_array($a) && $a['status'] === 'waiting' && $a['shop'] === (int) $u->ra_shop_id && $a['till'] > now()->getTimestamp() ? $a : null;
    }

    private static function price(User $u, array $a, callable $yes): array
    {
        $no = fn (string $t, array $more = []) => ['card' => null, 'say' => ['error' => $t] + $more];
        $wait = self::waiting($u); $agreed = trim((string) (is_scalar($a['agreed'] ?? null) ? $a['agreed'] : ''));
        if ($agreed !== '' && empty($a['prices'])) {
            if (!$wait) return $no('No price is waiting to be saved. Send the part and the new prices first, and read them back.');
            if ($wait['at'] > now()->getTimestamp() - 2) return $no('Read the prices back first, and wait for their answer.');
            if (!$yes($agreed)) return $no('They have not said yes to this yet. Ask them, or ask them to tap Yes on the card. Nothing was saved.');
            [$ok, $msg] = self::answer($u, $wait['id'], true);
            return ['card' => null, 'say' => $ok ? ['saved' => array_map(fn ($l) => $wait['name'].', '.$l['list'].': '.$l['price'], $wait['lines'])] : ['error' => $msg, 'note' => 'It was not saved. Tell them why.']];
        }
        $part = trim((string) (is_scalar($a['part'] ?? null) ? mb_substr((string) $a['part'], 0, 200) : ''));
        if ($part === '' || !is_array($a['prices'] ?? null) || !$a['prices']) return $no('Send the part, and for each new price its price list, app or web, and the price.');
        $t = self::rows($u, $spec = ['type' => 'table', 'section' => 'Prices', 'q' => $part, 'only' => '', 'n' => 1]);
        if (!$t['ok'] || $t['missing']) return $no($t['error'] ?? 'The prices did not come through just now. Ask them to try again in a minute.');
        $exact = array_values(array_filter($t['rows'], fn ($r) => self::key($r['cells']['Item']) === self::key($part)));
        if (count($exact) > 1) return ['card' => $spec, 'say' => ['error' => 'Nothing was saved: two parts have that same name. They are on the screen. Ask them to tap Edit on the right one and type the price there.']];
        $rows = count($exact) === 1 ? $exact : $t['rows'];
        if (!$rows) return $no('Nothing was saved: that part is not in the app\'s product list, so there is nothing to put a price on. A new part is added first, on the Products page of the old dashboard, and every app user gets a message about it. Tell them that.');
        if (count($rows) > 1 || ($t['loose'] && !$exact)) return ['card' => $spec, 'say' => ['choose' => 'Nothing was saved. Ask which of these they mean, then call change_price again with its exact name.', 'parts' => array_column(array_column($rows, 'cells'), 'Item')]];
        $row = $rows[0]; $spt = self::spt($u); $lists = $spt->priceLists(); $now = $spt->allPrices()[$row['id']] ?? []; $set = $was = $lines = [];
        foreach (array_slice($a['prices'], 0, 20) as $p) {
            $p = is_array($p) ? $p : []; $said = self::key((string) ($p['list'] ?? '')); $kind = self::key((string) ($p['kind'] ?? '')); $v = preg_replace('/[£,\s]/u', '', (string) (is_scalar($p['price'] ?? null) ? $p['price'] : ''));
            if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $v) || (float) $v <= 0) return $no('Ask for the price again: it has to be a number of pounds, such as 45 or 89.99. Nothing was saved.');
            $kinds = match (true) { in_array($kind, ['app'], true) => ['app'], in_array($kind, ['web', 'website'], true) => ['web'], in_array($kind, ['both', 'all', 'web and app', 'app and web'], true) => ['web', 'app'], default => [] };
            if (!$kinds) return $no('Ask if it is the app price, the website price or both. Nothing was saved.');
            $ids = in_array($said, ['all', 'every', 'all lists', 'every list'], true) ? array_keys($lists) : array_keys(array_filter($lists, fn ($n) => self::key($n) === $said || ($said !== '' && str_contains(' '.self::key($n).' ', " $said "))));
            if (!$ids) return $no('Ask which price list they mean. Nothing was saved.', ['price_lists' => array_values($lists)]);
            foreach ($ids as $lid) foreach ($kinds as $ch) { $set[$lid][$ch] = number_format((float) $v, 2, '.', ''); $was[$lid][$ch] = isset($now[$lid][$ch]) ? number_format($now[$lid][$ch], 2, '.', '') : ''; }
        }
        $app = $odd = false;
        foreach ($set as $lid => $x) foreach ($x as $ch => $v) {
            if ($v === $was[$lid][$ch]) { unset($set[$lid][$ch], $was[$lid][$ch]); continue; }
            $lines[] = ['list' => $lists[$lid].' '.($ch === 'app' ? 'App' : 'Web'), 'price' => "£$v", 'was' => $was[$lid][$ch] === '' ? null : '£'.$was[$lid][$ch]]; $app = $app || $ch === 'app';
            if ($was[$lid][$ch] !== '' && (float) $was[$lid][$ch] > 0 && ((float) $v < (float) $was[$lid][$ch] / 2 || (float) $v > (float) $was[$lid][$ch] * 2)) $odd = true;
        }
        if (!$lines) return $no('That is the price already, so there is nothing to save. Tell them.');
        $ask = ['id' => (string) Str::uuid(), 'shop' => (int) $u->ra_shop_id, 'status' => 'waiting', 'at' => now()->getTimestamp(), 'till' => now()->addMinutes(15)->getTimestamp(), 'item' => $row['id'], 'name' => $row['cells']['Item'], 'set' => $set, 'was' => $was, 'lines' => $lines, 'app' => $app, 'say' => null];
        self::keep($u, $ask);
        return ['card' => ['type' => 'price_ask', 'id' => $ask['id']], 'say' => ['waiting' => 'Nothing is saved yet. The card is on their screen. Read these back and ask once: "Shall I save it?" When they say yes, call change_price with only agreed.', 'part' => $ask['name'], 'read_back' => array_map(fn ($l) => $l['list'].': '.$l['price'].($l['was'] ? ', was '.$l['was'] : ', no price before'), $lines)]
            + ($app ? ['also_say' => 'App customers get a message about it.'] : []) + ($odd ? ['odd' => 'That is a big change. Ask if the number is right.'] : [])];
    }

    private static function keep(User $u, array $ask): void
    {
        Cache::put(self::asks($u), $ask, now()->addMinutes(15));
        Cache::put(self::asks($u).':'.$ask['id'], $ask, now()->addDays(7));
    }

    public static function card(User $u, string $id): ?array
    {
        $a = Cache::get(self::asks($u).':'.$id);
        if (!is_array($a) || $a['shop'] !== (int) $u->ra_shop_id) return null;
        $now = self::waiting($u); // a newer card takes this one's place
        return ['type' => 'price_ask', 'id' => $id, 'name' => $a['name'], 'lines' => $a['lines'], 'app' => $a['app'], 'status' => $a['status'] === 'waiting' && ($now['id'] ?? null) !== $id ? 'expired' : $a['status'], 'say' => $a['say']];
    }

    /** Yes or no to the price card, by a tap or by her after their yes. @return array{0: bool, 1: string} */
    public static function answer(User $u, string $id, bool $yes): array
    {
        return Cache::lock(self::asks($u).':lock', 60)->block(20, function () use ($u, $id, $yes) {
            $a = self::waiting($u);
            if (!$a || $a['id'] !== $id) return [false, 'This card has expired. Ask me again.'];
            if (!$yes) { self::keep($u, ['status' => 'declined'] + $a); return [true, 'Nothing was saved.']; }
            $r = self::done($u, self::spt($u)->setPrices((int) $u->ra_shop_id, (int) $u->id, $a['item'], ['price' => $a['set'], 'was' => $a['was']], true));
            self::keep($u, ['status' => $r[0] ? 'done' : 'failed', 'say' => $r[1]] + $a);
            return $r;
        });
    }

    // ---------------------------------------------------------------- when Google can't be used

    /** The table these words most likely mean. Null when they name none. */
    public static function guess(string $body): ?array
    {
        $low = ' '.self::key($body).' ';
        foreach (['/ (approv|verif|pending|waiting)/' => 'Waiting for approval', '/ (sign in|login|new device)/' => 'New phone sign-ins', '/ orders? /' => 'Orders', '/ (ticket|message|support)/' => 'Support tickets', '/ (price|pricing|cost|how much)/' => 'Prices', '/ (customer|user)/' => 'Customers', '/ (product|stock|part)/' => 'Products', '/ brand/' => 'Brands', '/ model/' => 'Models', '/ accessor/' => 'Accessories', '/ (delivery|postage)/' => 'Delivery types'] as $x => $n) if (preg_match($x, $low)) {
            $q = $n === 'Prices' && preg_match('/\d/', $low) ? trim(preg_replace('/\b(what|whats|is|are|how|much|show|me|tell|the|price|prices|of|for|do|we|have|cost|our|can|you|change|edit|to|app|website)\b|\s{2,}/', ' ', $low) ?? '') : '';
            return ['type' => 'table', 'section' => $n, 'q' => trim(preg_replace('/\s+/', ' ', $q)), 'only' => self::only($n, ''), 'n' => 1];
        }
        return null;
    }
}
