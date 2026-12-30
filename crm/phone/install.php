<?php
// Adds the phone screens (bottom menu, quick buttons, Give a task) to a CRM folder. Safe to run again. Usage: install.php <crm folder> [--check]
// Stops before changing anything if an existing file isn't as expected. The computer view stays as it is.
$crm = rtrim($argv[1] ?? '', '/'); $check = ($argv[2] ?? '') === '--check'; $from = __DIR__.'/files';
$fail = function (string $w) { echo "FAIL: $w\n"; exit(1); };
if (!is_file("$crm/artisan") || !is_file("$crm/app/Models/PosInstallation.php")) $fail('not the CRM folder');
$files = []; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $f) $files[] = substr($f->getPathname(), strlen($from) + 1);
$give = <<<'PHP'
    /** A task one person gives another by hand. The first line or sentence is its title. */
    public function give(User $by, User $to, string $job, ?\App\Models\Client $client, Carbon $due, bool $check): WorkTask
    {
        abort_unless($by->can_('team.workload'), 403);
        $job = trim($job);
        $title = \Illuminate\Support\Str::limit(rtrim(preg_split('/\R|(?<=[.!?])\s/u', $job, 2)[0], '.'), 80, '…', true);
        if (mb_strlen($title) > 45 && preg_match('/^(.{12,60}?),\s/u', $title, $m)) $title = $m[1];
        return DB::transaction(function () use ($by, $to, $job, $title, $client, $due, $check) {
            $t = WorkTask::create(['client_id' => $client?->id, 'kind' => 'other', 'title' => $title, 'instructions' => $job, 'owner_user_id' => $to->id, 'lead_user_id' => $by->id,
                'given_by_user_id' => $by->id, 'reviewer_user_id' => $check ? $by->id : null, 'needs_review' => $check, 'due_at' => $due, 'status' => 'todo']);
            AuditLog::record('work.given', $t, ['to' => $to->id, 'client' => $client?->id, 'check' => $check], $by);
            return $t;
        });
    }


PHP;
$edits = [
    'app/Services/WorkTaskService.php' => ['function give(', [["    public function start(WorkTask \$t, User \$u): void\n", rtrim($give, "\n")."\n\n", 'before']]],
    'app/Models/WorkTask.php' => ['given_by_user_id', [
        ["'recurrence_key'];", "'recurrence_key', 'given_by_user_id', 'seen_at'];"],
        ["'reopened_at' => 'datetime',", "'reopened_at' => 'datetime', 'seen_at' => 'datetime',"],
        ['return $this->belongsTo(Client::class); }', "return \$this->belongsTo(Client::class)->withDefault(['legal_name' => 'No customer']); }\n    public function giver() { return \$this->belongsTo(User::class, 'given_by_user_id'); }"],
    ]],
    'app/Http/Controllers/WorkController.php' => ['seen_at', [["        \$task->load(['client', 'branch', 'service',", "        if (\$task->owner_user_id === \$r->user()->id && !\$task->seen_at) \$task->forceFill(['seen_at' => now()])->saveQuietly();\n", 'before']]],
    'app/Services/SoundAlerts.php' => ['work.given', [["->where('e.action', 'work.reassigned')", "->whereIn('e.action', ['work.reassigned', 'work.given'])"]]],
    'resources/views/layout.blade.php' => ['phone.css', [
        ["<link rel=\"stylesheet\" href=\"{{ asset('css/crm.css') }}\">", "<link rel=\"stylesheet\" href=\"{{ asset('css/crm.css') }}\">\n<link rel=\"stylesheet\" href=\"{{ asset('css/phone.css') }}?v={{ @filemtime(public_path('css/phone.css')) }}\">"],
        ['content="width=device-width, initial-scale=1"', 'content="width=device-width, initial-scale=1, viewport-fit=cover"'],
        ['<div class="shell">', "@include('phone._top')\n", 'before'],
        ["    @yield('content')\n", "    @if(\$phone = \\App\\Services\\PhoneScreens::screen())<div class=\"p-has\"><div class=\"p-screen\">@include(\$phone)</div><div class=\"p-computer\">\n    @yield('content')\n    </div></div>@else\n    @yield('content')\n    @endif\n"],
        ["  </main>\n</div>\n", "  </main>\n</div>\n@include('phone._nav')\n"],
    ]],
    'resources/views/work/index.blade.php' => ["section('bar'", [["@section('content')\n", "@section('bar', auth()->user()->can_('team.workload') ? 'Who has what' : 'My tasks')\n", 'before']]],
    'resources/views/work/show.blade.php' => ["section('bar'", [["@section('content')\n", "@section('bar', request()->has('finish') ? 'Finish task' : 'Task')\n@section('back', request()->has('finish') ? route('work.show', \$task) : route('work.index'))\n", 'before']]],
    'resources/views/admin/google_ads.blade.php' => ['link-accounts', [['<div class="card"><h2>3. Link clients', '<div class="card" id="link-accounts" style="scroll-margin-top:70px"><h2>3. Link clients']]],
    'resources/views/clients/index.blade.php' => ["request('note')", [["<a href=\"{{ route('clients.show', \$c) }}\">", "<a href=\"{{ route('clients.show', \$c) }}{{ request('note') ? '#add-note' : '' }}\">"], ['<form class="card row" method="get">', "@if(request('note'))<p class=\"flash\">Open the customer the note is for.</p>@endif\n", 'before'], ['<div><label for="q">Search', "@if(request('note'))<input type=\"hidden\" name=\"note\" value=\"1\">@endif\n  ", 'before']]],
    'resources/views/clients/show.blade.php' => ['id="add-note"', [['<div class="card"><h2>Timeline</h2>', '<div class="card" id="add-note" style="scroll-margin-top:70px"><h2>Timeline</h2>']]],
    'routes/web.php' => ['phone.php', null],
];
$write = [];
foreach ($edits as $file => [$mark, $list]) {
    $s = @file_get_contents("$crm/$file"); if ($s === false) $fail("$file missing");
    if (str_contains($s, $mark)) { echo "already in: $file\n"; continue; }
    if ($list === null) { if (str_ends_with(rtrim($s), '?>')) $fail("$file ends with a closing tag"); $s = rtrim($s)."\n\nrequire __DIR__.'/phone.php';\n"; }
    foreach ($list ?? [] as $x) { if (substr_count($s, $x[0]) !== 1) $fail("$file is not as expected"); $s = str_replace($x[0], isset($x[2]) ? $x[1].$x[0] : $x[1], $s); }
    $write[$file] = $s;
}
echo 'new files: '.count($files).'; files to edit: '.(implode(', ', array_keys($write)) ?: 'none')."\n";
if ($check) { echo "CHECK=ok\n"; exit; }
foreach ($files as $f) { @mkdir(dirname("$crm/$f"), 0755, true); if (!copy("$from/$f", "$crm/$f")) $fail($f); if (str_starts_with($f, 'public/')) { chmod("$crm/$f", 0644); chmod(dirname("$crm/$f"), 0755); } }
foreach ($write as $f => $s) if (file_put_contents("$crm/$f", $s) === false) $fail($f);
echo "INSTALLED=ok\n";
