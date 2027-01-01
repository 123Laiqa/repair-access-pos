<?php

namespace App\Services\Connector;

use App\Services\AgentPro\EvaHands;

/**
 * A POS page as an assistant reads it: its words, its forms and its links to other POS pages. Reading never changes anything.
 * What a form already holds stays on the server: the assistant names a form and only the boxes it wants to change.
 */
final class Page
{
    /** Boxes an assistant never fills in or sees. The same words as SECRET in public/js/ra-eva-hands.js (a test compares them). */
    public const SECRET = '/pass(word|code|phrase)|secret|token|api.?key|otp|cvv|cvc|card.?num|security.?code|recovery|sort.?code|account.?num|\bpin\b|_pin\b|pin_/i';
    private const BLOCKS = ['p', 'div', 'section', 'article', 'header', 'footer', 'form', 'fieldset', 'table', 'tr', 'ul', 'ol', 'dl', 'dt', 'dd', 'details', 'summary', 'legend', 'h1', 'h2', 'h3', 'h4', 'h5', 'br', 'hr', 'nav', 'figure', 'dialog'];
    private const SKIP = ['script', 'style', 'svg', 'template', 'noscript', 'iframe', 'canvas', 'video', 'audio', 'head', 'option', 'datalist'];

    public string $title = '';
    /** @var list<string> */
    public array $lines = [];
    /** @var array<string, array> */
    public array $forms = [];
    /** @var array<string, string> address => name */
    public array $links = [];
    /** Buttons that only work in a browser. */
    public bool $scripted = false;

    private string $line = '';
    private \DOMXPath $x;

    public static function read(string $html, string $address, string $host): self
    {
        $page = new self;
        $d = new \DOMDocument;
        $was = libxml_use_internal_errors(true);
        $d->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors(); libxml_use_internal_errors($was);
        $page->x = new \DOMXPath($d);
        $page->title = trim((string) preg_replace('/ · Repair Access$/u', '', self::plain($page->x->evaluate('string(//title)'))));
        $root = $page->x->query('//main')->item(0) ?? $page->x->query('//body')->item(0);
        if (!$root) return $page;
        foreach ($page->x->query('.//form', $root) as $f) $page->form($f, $address, $host);
        $page->walk($root, $host);
        $page->flush();
        return $page;
    }

    // ---- words ------------------------------------------------------------------------------------------------

    private function walk(\DOMNode $n, string $host): void
    {
        foreach ($n->childNodes as $c) {
            if ($c instanceof \DOMText) { $this->line .= preg_replace('/\s+/u', ' ', $c->data); continue; }
            if (!$c instanceof \DOMElement) continue;
            $t = $c->localName;
            if (in_array($t, self::SKIP, true) || $c->getAttribute('aria-hidden') === 'true') continue;
            if ($t === 'button' || $t === 'input' || $t === 'select' || $t === 'textarea') { $this->box($c); continue; }
            if ($c->hasAttribute('hidden') && $t !== 'details') continue;
            $block = in_array($t, self::BLOCKS, true);
            if ($block) $this->flush();
            if (preg_match('/^h([1-5])$/', $t)) $this->line .= '# ';
            if ($t === 'li') { $this->flush(); $this->line .= '- '; }
            if ($t === 'td' || $t === 'th') { if (trim($this->line) !== '') $this->line = rtrim($this->line).' | '; }
            if ($t === 'a' && ($to = self::local($c->getAttribute('href'), $host)) && ($name = self::plain($c->textContent) ?: $c->getAttribute('aria-label')) !== '') $this->links[$to] ??= mb_substr($name, 0, 80);
            if ($t === 'form' && $c->hasAttribute('data-ra-key')) $this->line .= '[form '.$c->getAttribute('data-ra-key').'] ';
            // Cells hold paragraphs and labels: keep one table row on one line.
            if ($t === 'tr') { $this->row($c, $host); $this->flush(); continue; }
            $this->walk($c, $host);
            if ($block || $t === 'li') $this->flush();
        }
    }

    private function row(\DOMElement $tr, string $host): void
    {
        $cells = [];
        foreach ($tr->childNodes as $c) if ($c instanceof \DOMElement && in_array($c->localName, ['td', 'th'], true)) {
            $kept = $this->lines; $this->lines = []; $this->line = '';
            $this->walk($c, $host); $this->flush();
            $cells[] = implode(' / ', $this->lines); $this->lines = $kept;
        }
        $this->line = trim(implode(' | ', $cells), ' |') === '' ? '' : implode(' | ', $cells);
    }

    /** A box that is on no form shows what it holds, such as a price in a price sheet. Its own script saves it. */
    private function box(\DOMElement $b): void
    {
        if ($b->localName === 'button') { if (strtolower($b->getAttribute('type')) === 'button') $this->scripted = true; return; }
        if ($this->formOf($b) || in_array($b->getAttribute('type'), ['hidden', 'submit', 'button', 'password', 'file', 'image'], true)) return;
        $this->scripted = true;
        $label = $this->label($b);
        if (self::secret($b->getAttribute('name').' '.$b->getAttribute('id').' '.$label)) return;
        $v = $b->localName === 'select' ? self::plain($this->x->evaluate('string(.//option[@selected])', $b)) : ($b->localName === 'textarea' ? self::plain($b->textContent) : $b->getAttribute('value'));
        if ($v !== '' && !in_array($b->getAttribute('type'), ['checkbox', 'radio'], true)) $this->line .= ' ['.($label !== '' ? $label.': ' : '').mb_substr($v, 0, 120).'] ';
    }

    private function flush(): void
    {
        $l = self::redact(trim((string) preg_replace('/\s+/u', ' ', $this->line)));
        if ($l !== '' && $l !== '#' && $l !== '-' && trim($l, ' |/') !== '') $this->lines[] = $l;
        $this->line = '';
    }

    // ---- forms ------------------------------------------------------------------------------------------------

    private function form(\DOMElement $f, string $address, string $host): void
    {
        $id = $f->getAttribute('id');
        $boxes = iterator_to_array($this->x->query('.//input|.//select|.//textarea|.//button', $f), false);
        if ($id !== '' && preg_match('/^[\w:.-]+$/', $id)) foreach ($this->x->query("//*[@form='$id']") as $b) $boxes[] = $b;
        $method = strtoupper($f->getAttribute('method') ?: 'GET');
        $action = $f->hasAttribute('action') && trim($f->getAttribute('action')) !== '' ? self::local($f->getAttribute('action'), $host) : $address;
        if ($action === null) return; // goes somewhere outside the POS
        $hidden = $fields = $buttons = $files = [];
        foreach ($boxes as $b) {
            $form = $b->getAttribute('form');
            if ($b->hasAttribute('disabled') || ($form !== '' && $form !== $id)) continue;
            $name = $b->getAttribute('name'); $type = strtolower($b->getAttribute('type') ?: ($b->localName === 'input' ? 'text' : ''));
            if ($b->localName === 'button' || in_array($type, ['submit', 'image'], true)) {
                if ($b->localName === 'button' && $type === 'button' || $type === 'reset') { $this->scripted = true; continue; }
                $say = self::plain($b->localName === 'button' ? $b->textContent : $b->getAttribute('value')) ?: self::plain($b->getAttribute('aria-label'));
                $buttons[] = ['say' => $say ?: 'Save', 'name' => $name, 'value' => $b->getAttribute('value'), 'action' => $b->hasAttribute('formaction') ? self::local($b->getAttribute('formaction'), $host) : null, 'method' => strtoupper($b->getAttribute('formmethod')) ?: null];
                continue;
            }
            if ($name === '') continue;
            if ($type === 'hidden') { $hidden[] = [$name, $b->getAttribute('value')]; continue; }
            $label = $this->label($b) ?: $name;
            if ($type === 'file') { $files[] = $label; continue; }
            $secret = $type === 'password' || preg_match('/^cc-|one-time-code|password/', $b->getAttribute('autocomplete')) || self::secret($name.' '.$b->getAttribute('id').' '.$label);
            $e = $fields[$name] ?? ['label' => $label, 'type' => $b->localName === 'select' ? 'choice' : ($b->localName === 'textarea' ? 'long text' : $type), 'value' => [], 'options' => [], 'required' => false, 'secret' => false];
            $e['secret'] = $e['secret'] || $secret; $e['required'] = $e['required'] || $b->hasAttribute('required');
            if ($type === 'radio' || $type === 'checkbox') {
                $v = $b->hasAttribute('value') ? $b->getAttribute('value') : 'on';
                $e['options'][$v] = $label;
                if ($type === 'radio') $e['label'] = $this->legend($b) ?: $e['label'];
                if ($b->hasAttribute('checked')) $e['value'][] = $v;
            } elseif ($b->localName === 'select') {
                $first = null; $many = $b->hasAttribute('multiple'); $e['many'] = $many;
                foreach ($this->x->query('.//option', $b) as $o) {
                    if ($o->hasAttribute('disabled')) continue;
                    $v = $o->hasAttribute('value') ? $o->getAttribute('value') : self::plain($o->textContent);
                    $e['options'][$v] = self::plain($o->textContent); $first ??= $v;
                    if ($o->hasAttribute('selected')) $e['value'] = $many ? [...$e['value'], $v] : [$v];
                }
                if (!$many && !$e['value'] && $first !== null) $e['value'] = [(string) $first];
            } else $e['value'][] = $b->localName === 'textarea' ? preg_replace('/^\n/', '', $b->textContent) : $b->getAttribute('value');
            $fields[$name] = $e;
        }
        foreach ($hidden as [$n, $v]) if ($n === '_method') $method = strtoupper($v);
        $base = substr(hash('sha256', $method.' '.$action.' '.($buttons[0]['say'] ?? '')), 0, 6);
        for ($key = $base, $i = 2; isset($this->forms[$key]); $i++) $key = $base.'-'.$i;
        $f->setAttribute('data-ra-key', $key);
        $this->forms[$key] = ['key' => $key, 'name' => $this->nameOf($f, $buttons), 'near' => $this->near($f), 'method' => $method, 'action' => $action, 'fields' => $fields, 'hidden' => $hidden, 'buttons' => $buttons, 'files' => $files];
    }

    private function formOf(\DOMElement $b): bool
    {
        if ($b->getAttribute('form') !== '') return true;
        for ($n = $b->parentNode; $n; $n = $n->parentNode) if ($n instanceof \DOMElement && $n->localName === 'form') return true;
        return false;
    }

    private function label(\DOMElement $b): string
    {
        if (($t = trim($b->getAttribute('aria-label'))) !== '') return self::name($t);
        if (($id = $b->getAttribute('id')) !== '' && preg_match('/^[\w:.\[\]-]+$/', $id) && ($l = $this->x->query("//label[@for='$id']")->item(0)) && ($t = $this->words($l)) !== '') return self::name($t);
        for ($n = $b->parentNode, $i = 0; $n instanceof \DOMElement && $i < 5; $n = $n->parentNode, $i++) {
            if ($n->localName === 'label') return self::name($this->words($n));
            if (str_contains(' '.$n->getAttribute('class').' ', ' field ') || $i < 2) if (($l = $this->x->query('./label', $n)->item(0)) && ($t = $this->words($l)) !== '') return self::name($t);
        }
        return self::name($b->getAttribute('placeholder') ?: $b->getAttribute('title') ?: str_replace(['_', '[]', '[', ']'], [' ', '', ' ', ''], $b->getAttribute('name')));
    }

    private function legend(\DOMElement $b): string
    {
        for ($n = $b->parentNode; $n instanceof \DOMElement; $n = $n->parentNode) if ($n->localName === 'fieldset') return self::name(self::plain($this->x->evaluate('string(./legend)', $n)));
        return '';
    }

    /** A label's own words, without the choices of a list that sits inside it. */
    private function words(\DOMElement $l): string
    {
        $t = '';
        foreach ($this->x->query('.//text()[not(ancestor::option) and not(ancestor::textarea) and not(ancestor::script) and not(ancestor::style) and not(ancestor::small)]', $l) as $x) $t .= ' '.$x->data;
        return self::plain($t);
    }

    private function nameOf(\DOMElement $f, array $buttons): string
    {
        if (($t = trim($f->getAttribute('aria-label'))) !== '') return self::name($t);
        $h = $this->x->query('(./preceding::*[self::h1 or self::h2 or self::h3 or self::h4 or self::summary])[last()]', $f)->item(0);
        $in = $this->x->query('(.//h2|.//h3|.//legend)[1]', $f)->item(0);
        $where = self::plain(($in ?? $h)?->textContent ?? '');
        return self::name(trim(($buttons[0]['say'] ?? 'Save').($where !== '' ? ' ('.$where.')' : '')));
    }

    /** The row or card a small form sits in, so a person can tell which one a card is about. */
    private function near(\DOMElement $f): string
    {
        for ($n = $f->parentNode; $n instanceof \DOMElement; $n = $n->parentNode) if ($n->localName === 'tr') {
            $t = '';
            foreach ($this->x->query('.//td//text()[not(ancestor::form) and not(ancestor::script)]', $n) as $x) $t .= ' '.$x->data;
            return self::redact(mb_substr(self::plain($t), 0, 160));
        }
        return '';
    }

    /**
     * What the browser would send: everything the form holds, with the given boxes changed. $also: names the save's own checks know,
     * for the rows a page's script adds.
     *
     * @return array{method: string, action: string, pairs: list<array{0: string, 1: string}>, button: string, lines: list<array>, wrong: list<string>}
     */
    public static function press(array $form, array $given, ?string $button, array $also = [], bool $see = true, bool $claude = false): array
    {
        $call = fn (array $e, $n) => $see || EvaHands::known([$e['label']]) ? $e['label'] : (string) $n; // a label can hold somebody's name
        $wrong = $lines = $pairs = [];
        $given = self::flat($given);
        $b = $form['buttons'][0] ?? null;
        if ($button !== null && $button !== '') {
            $b = collect($form['buttons'])->first(fn ($x) => mb_strtolower($x['say']) === mb_strtolower(trim($button)));
            if (!$b) return ['wrong' => ['This form has no button called that. Its buttons: '.implode(', ', array_column($form['buttons'], 'say')).'.']];
        }
        foreach ($form['hidden'] as [$n, $v]) {
            if (!array_key_exists($n, $given) || $n === '_token' || $n === '_method') { $pairs[] = [$n, $v]; continue; }
            // A box the page's own script fills in, such as the customer chosen from a search.
            if (self::secret($n)) { $wrong[] = "$n is private and can't be set."; continue; }
            if (is_array($given[$n])) { $wrong[] = "$n takes one value."; continue; }
            $pairs[] = [$n, (string) $given[$n]]; $lines[] = ['label' => self::name(str_replace('_', ' ', $n)), 'was' => $v, 'now' => (string) $given[$n]];
        }
        foreach ($form['fields'] as $n => $e) {
            $old = $e['value']; $new = $old;
            if (array_key_exists($n, $given)) {
                if ($e['secret']) { $wrong[] = $call($e, $n).' is private. Only the person may type it, on the page itself.'; continue; }
                $v = $given[$n]; $all = is_array($v) ? array_values($v) : [$v];
                if ($e['type'] === 'checkbox') {
                    if ($claude && count($e['options']) === 1) {
                        $tick = ClaudePilot::tick($v);
                        if ($tick === null) { $wrong[] = $call($e, $n).' needs yes or no.'; continue; }
                        $new = $tick ? [(string) array_key_first($e['options'])] : [];
                    } elseif (count($e['options']) === 1 && !is_array($v)) $new = in_array(mb_strtolower(trim((string) (is_bool($v) ? ($v ? 'yes' : 'no') : $v))), ['', '0', 'no', 'false', 'off'], true) ? [] : [(string) array_key_first($e['options'])];
                    else $new = array_map(fn ($x) => self::choice($e['options'], $x), $all);
                } elseif ($e['type'] === 'radio' || $e['type'] === 'choice') $new = array_map(fn ($x) => self::choice($e['options'], $x), $all);
                else $new = array_map(fn ($x) => is_bool($x) ? ($x ? '1' : '0') : (string) $x, $all);
                if (in_array(null, $new, true)) { $can = array_map(fn ($o) => $o === '' ? 'empty' : $o, array_values($e['options'])); if (!$see) $can = array_values(array_filter($can, fn ($o) => EvaHands::known([$o])));
                    $wrong[] = $call($e, $n).($can ? ' must be one of: '.implode(', ', array_slice($can, 0, 40)).'.' : ' has no such choice.'); continue; }
                $show = fn (array $vs) => implode(', ', array_map(fn ($x) => ($e['type'] === 'checkbox' && count($e['options']) === 1) ? 'yes' : (($e['options'][$x] ?? '') !== '' ? $e['options'][$x] : (string) $x), $vs)) ?: ($e['type'] === 'checkbox' ? 'no' : '');
                if ($new !== $old) $lines[] = ['box' => (string) $n, 'sent' => implode(', ', array_map('strval', $all)), 'label' => $e['label'], 'was' => $show($old), 'now' => $show($new)];
            }
            if ($e['required'] && !array_filter($new, fn ($x) => $x !== '')) $wrong[] = $call($e, $n).($e['secret'] ? ' is private, so the person must fill in this form themselves.' : ' is needed.');
            foreach ($new as $v) $pairs[] = [$n, (string) $v];
        }
        // Rows a page's own script adds, such as another line on an estimate: only under a name this form or its save already uses.
        $bases = array_flip(array_map(fn ($n) => explode('[', (string) $n, 2)[0], [...array_keys($form['fields']), ...array_column($form['hidden'], 0), ...array_map(fn ($n) => str_contains((string) $n, '.') ? explode('.', (string) $n, 2)[0] : '', $also)]));
        unset($bases['']);
        foreach ($given as $n => $v) {
            if (isset($form['fields'][$n]) || in_array($n, array_column($form['hidden'], 0), true)) continue;
            $base = explode('[', (string) $n, 2)[0];
            if ($base === (string) $n || !isset($bases[$base])) { $wrong[] = "This form has no box called $n."; continue; }
            if (self::secret((string) $n)) { $wrong[] = "$n is private and can't be set."; continue; }
            foreach (is_array($v) ? $v : [$v] as $x) { $pairs[] = [is_array($v) && !str_ends_with($n, '[]') ? $n.'[]' : $n, (string) $x]; $lines[] = ['label' => $n, 'was' => '', 'now' => (string) $x]; }
        }
        if ($b && $b['name'] !== '') $pairs[] = [$b['name'], $b['value']];
        return ['method' => $b['method'] ?? $form['method'], 'action' => $b['action'] ?? $form['action'], 'pairs' => $pairs, 'button' => $b['say'] ?? 'Save', 'lines' => $lines, 'wrong' => $wrong];
    }

    /** Boxes may be named as the page names them (lines[0][name]) or sent as lists inside lists. */
    private static function flat(array $given, string $in = ''): array
    {
        $out = [];
        foreach ($given as $k => $v) {
            $n = $in === '' ? (string) $k : $in.'['.$k.']';
            if (is_array($v) && !array_is_list($v)) $out += self::flat($v, $n);
            elseif (is_array($v) && $v && is_array($v[0])) $out += self::flat($v, $n);
            elseif (is_array($v)) $out[$in === '' && !str_ends_with($n, '[]') ? $n.'[]' : $n] = $v;
            else $out[$n] = $v;
        }
        foreach ($out as $n => $v) if (is_array($v) && isset($given[substr($n, 0, -2)])) $out[substr($n, 0, -2)] = $v; // "services" and "services[]" are the same box
        foreach (array_keys($out) as $n) if (is_array($out[$n]) && !str_ends_with((string) $n, '[]') && isset($out[$n.'[]'])) unset($out[$n]);
        return $out;
    }

    private static function choice(array $options, mixed $x): ?string
    {
        $x = trim((string) $x);
        if (array_key_exists($x, $options)) return $x;
        $hit = array_keys(array_filter($options, fn ($o) => mb_strtolower($o) === mb_strtolower($x)));
        return count($hit) === 1 ? (string) $hit[0] : null;
    }

    // ---- what may be said -------------------------------------------------------------------------------------

    /** The page in text. Without leave to see customers and sales, only wording from the POS's own screens is left. */
    public function text(bool $see): array
    {
        if ($see) return $this->lines;
        $bits = [];
        foreach ($this->lines as $l) foreach (preg_split('~ \| | / ~', ltrim($l, '#- ')) as $b) $bits[$b] = 1;
        $ours = array_flip(EvaHands::known(array_map('strval', array_keys($bits)))); $out = [];
        foreach ($this->lines as $l) {
            if (str_contains($l, ' | ')) continue; // a table row is somebody's record
            $body = ltrim($l, '#- ');
            if (isset($ours[$body]) || preg_match('/^\[form [0-9a-f-]+\]$/', $body)) $out[] = $l;
        }
        return array_values(array_unique($out));
    }

    /** Only the quantity controls on the receipt the native returns page actually opened. */
    public function returnItems(int $sale): array
    {
        $items = [];
        foreach ($this->x->query("//form[@id='raReturnForm']//*[@data-sale='$sale']//input[@data-line and @max and not(@disabled)]") as $box) {
            $id = (int) $box->getAttribute('data-line');
            $left = (int) $box->getAttribute('max');
            if ($id > 0 && $left > 0) $items[] = ['sale_line_id' => $id, 'available' => $left,
                'item' => self::redact(mb_substr(preg_replace('/^Return quantity for /', '', $box->getAttribute('aria-label')), 0, 100))];
            if (count($items) >= 50) break;
        }
        return $items;
    }

    /** One form for the assistant to read. */
    public static function show(array $f, bool $see, bool $full = true): array
    {
        $ok = $see ? fn ($t) => $t : fn ($t) => $t === '' || EvaHands::known([$t]) ? $t : 'hidden';
        $out = ['form' => $f['key'], 'name' => $see || EvaHands::known([$f['name']]) ? $f['name'] : ($f['buttons'][0]['say'] ?? 'Save'), 'goes_to' => $f['method'].' '.$f['action']];
        if ($see && $f['near'] !== '') $out['in_row'] = $f['near'];
        if (count($f['buttons']) > 1) $out['buttons'] = array_map($ok, array_column($f['buttons'], 'say'));
        if ($f['action'] === '/pos/returns' && $f['method'] === 'POST') $out['items'] = ClaudePilot::RETURN_HELP;
        if (!$full) return $out;
        foreach ($f['fields'] as $n => $e) {
            if ($e['secret']) { $out['person_types'][] = $e['label']; continue; }
            $v = array_map(fn ($x) => isset($e['options'][$x]) && $e['options'][$x] !== '' ? $e['options'][$x] : $x, $e['value']);
            $r = ['box' => (string) $n, 'label' => $ok($e['label']), 'kind' => $e['type']];
            if ($e['type'] === 'checkbox' && count($e['options']) === 1) $r['ticked'] = (bool) $e['value'];
            elseif ($v && ($v = self::redact(implode(', ', $v))) !== '') $r['now'] = $ok(mb_substr($v, 0, 300));
            if ($e['options'] && ($e['type'] !== 'checkbox' || count($e['options']) > 1)) {
                $o = array_filter($e['options'], fn ($x) => $x !== '');
                if (!$see) $o = array_filter($o, fn ($x) => EvaHands::known([$x]));
                $r['choices'] = array_slice(array_values($o), 0, 40);
                if (count($o) > 40) $r['more_choices'] = count($o) - 40;
            }
            if ($e['required']) $r['needed'] = true;
            $out['boxes'][] = $r;
        }
        $set = array_values(array_filter(array_unique(array_column($f['hidden'], 0)), fn ($n) => !in_array($n, ['_token', '_method'], true) && !self::secret($n) && !Requests::once($n)));
        if ($set) $out['also_takes'] = array_slice($set, 0, 20);
        if ($f['files']) $out['files'] = 'The person adds files on the page itself: '.implode(', ', $f['files']);
        return $out;
    }

    public static function secret(string $names): bool
    {
        return preg_match(self::SECRET, $names) === 1;
    }

    /** Keys and one-time links are never passed on, whatever page they are on. */
    public static function redact(string $t): string
    {
        $t = (string) preg_replace('~\bhttps?://[^\s<>"]*(?:token|signature|/pos/c/|/pay/|/s/)[^\s<>"]*~i', '[private link]', $t);
        return (string) preg_replace_callback('~(?<![\w/-])[A-Za-z0-9_\-+/=]{28,}(?![\w-])~', fn ($m) => preg_match('/\d/', $m[0]) && preg_match('/[a-z]/i', $m[0]) && !preg_match('/^\d[\d-]*$/', $m[0]) ? '[hidden]' : $m[0], $t);
    }

    /** An address inside the POS, without its web address, or null. */
    public static function local(string $href, string $host): ?string
    {
        $p = parse_url(html_entity_decode(trim($href)));
        if (!$p || (isset($p['host']) && strtolower($p['host']) !== strtolower($host)) || (isset($p['scheme']) && !in_array($p['scheme'], ['http', 'https'], true))) return null;
        $path = $p['path'] ?? '';
        return preg_match('~^/pos(/|$)~', $path) ? $path.(isset($p['query']) ? '?'.$p['query'] : '') : null;
    }

    private static function plain(string $t): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $t));
    }

    private static function name(string $t): string
    {
        return mb_substr(trim(self::plain($t), " *:"), 0, 90);
    }
}
