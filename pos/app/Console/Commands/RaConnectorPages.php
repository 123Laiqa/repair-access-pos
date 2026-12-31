<?php

namespace App\Console\Commands;

use App\Services\AgentPro\HandsRules;
use App\Services\Connector\{Page, Requests, Rules, Runner};
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Lists every POS page and every save, the group each falls in and whether an assistant can do it. Changes nothing. Written to docs/connector/pos-pages.md. */
class RaConnectorPages extends Command
{
    protected $signature = 'ra:connector-pages';
    protected $description = 'List every POS page and save with its group for the Claude and ChatGPT connectors (Markdown)';

    public function handle(): int
    {
        [$pages, $saves, $n] = self::all(); $say = fn ($x) => $this->output->writeln($x);
        $say("# Every POS page and save, and what an assistant can do with it\n\nMade with `php artisan ra:connector-pages`. Every save still passes the POS's own checks: role, branch, plugin and shop.\n\n| | How many |\n|---|---|");
        foreach ($n as $k => $c) $say("| $k | $c |");
        $say("\n## Saves\n\n| Save | Group | Can Claude do it |\n|---|---|---|");
        foreach ($saves as $r) $say('| `'.$r[0].'` | '.$r[1].' | '.$r[2].' |');
        $say("\n## Pages\n\n| Page | Group | Can Claude do it |\n|---|---|---|");
        foreach ($pages as $r) $say('| `'.$r[0].'` | '.$r[1].' | '.$r[2].' |');
        return self::SUCCESS;
    }

    /** @return array{0: list<array>, 1: list<array>, 2: array<string, int>} */
    public static function all(): array
    {
        $u = new \App\Models\User; $pages = $saves = $n = []; app(\Illuminate\Contracts\Http\Kernel::class);
        foreach (app('router')->getRoutes()->getRoutes() as $r) {
            if (!preg_match('~^pos(/|$)~', $r->uri())) continue;
            $show = '/'.preg_replace('/\{(\w+)\??\}/', '{$1}', $r->uri());
            // A real-looking address, so the lists see what they would see. Placeholders that take only certain words get one of them.
            $at = '/'.rtrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => preg_match('/^[a-z0-9-]+(\|[a-z0-9-]+)+$/i', $w = (string) ($r->wheres[$m[1]] ?? '')) ? explode('|', $w)[0] : '1', $r->uri()), '/');
            foreach (array_diff($r->methods(), ['HEAD', 'OPTIONS']) as $m) {
                $in = in_array('auth', app('router')->gatherRouteMiddleware($r), true) || in_array(\Illuminate\Auth\Middleware\Authenticate::class, app('router')->gatherRouteMiddleware($r), true);
                $g = $m === 'GET' ? (HandsRules::match([...config('ra_connector.person_only'), ...config('ra_eva_hands.person_only')], $at) ? HandsRules::PERSON : HandsRules::NONE) : Requests::needs($u, $m, $at);
                $name = (string) $r->getName(); $rules = $m === 'GET' ? [] : Rules::of($r); $file = Rules::needsFile($rules);
                $group = !$in ? 'not part of the signed-in POS' : [HandsRules::NONE => $m === 'GET' ? '1 look' : '1 no question', HandsRules::CHAT => '2 yes in the chat', HandsRules::TAP => '3 tap', HandsRules::PERSON => '4 person only'][$g];
                $can = match (true) {
                    !$in => 'No: a customer\'s, supplier\'s or machine\'s own address',
                    $g === HandsRules::PERSON => 'No, on purpose',
                    $m === 'GET' && Str::is(config('ra_connector.not_a_look'), $name) => 'Gives the link: opening it starts something',
                    $m === 'GET' && preg_match('~(pdf|csv|download|export|\.zip|/print|/label|/photo|/image|/file|\.png)~i', $show) === 1 => 'Reads it, or gives the link when it is a file',
                    $file => 'Gives the link: it needs a file',
                    (bool) array_filter(array_keys(array_filter($rules, fn ($x) => str_contains($x, 'required'))), fn ($k) => Page::secret($k) && !Requests::once($k)) => 'Gives the link: the person types something private',
                    default => 'Yes',
                };
                $row = [($m === 'GET' ? '' : $m.' ').$show, $group, $can];
                $m === 'GET' ? $pages[] = $row : $saves[] = $row;
                $k = ($m === 'GET' ? 'Page, ' : 'Save, ').$group.($can === 'Yes' || str_starts_with($can, 'No') || str_starts_with($can, 'Reads') ? '' : ', link only'); $n[$k] = ($n[$k] ?? 0) + 1;
            }
        }
        foreach ([&$pages, &$saves] as &$l) usort($l, fn ($a, $b) => strcmp(preg_replace('/^[A-Z]+ /', '', $a[0]), preg_replace('/^[A-Z]+ /', '', $b[0])));
        ksort($n);
        return [$pages, $saves, $n];
    }
}
