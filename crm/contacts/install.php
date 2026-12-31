<?php
// Adds contact roles, payment order and shared people to a CRM folder, and (each off until switched on, config/crm_people.php) several emails, POS logins and "Who is contacting us?". Safe to run again. Usage: install.php <crm folder> [--check]
// Stops before changing anything if an existing file isn't as expected.
$crm = rtrim($argv[1] ?? '', '/'); $check = ($argv[2] ?? '') === '--check'; $from = __DIR__.'/files';
if (!is_file("$crm/artisan") || !is_file("$crm/app/Models/PosInstallation.php")) { echo "FAIL: not the CRM folder\n"; exit(1); }
$fail = function (string $w) { echo "FAIL: $w\n"; exit(1); };
$files = []; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $f) $files[] = substr($f->getPathname(), strlen($from) + 1);
$edits = [ // file => [already in when this is there, [[find, replace], ...]]
    'app/Models/Contact.php' => ['PAYMENT_ROLES', [
        ["'marketing_consent', 'suppressed'];", "'marketing_consent', 'suppressed', 'person_key', 'role', 'payment_order', 'gets_small_details'];"],
        ["'suppressed' => 'boolean'];", <<<'X'
'suppressed' => 'boolean', 'gets_small_details' => 'boolean', 'payment_order' => 'integer'];

    public const ROLES = ['owner' => 'Owner', 'director' => 'Director', 'manager' => 'Manager', 'marketing_manager' => 'Marketing manager', 'employee' => 'Employee'];
    /** Payments never go to shop staff. */
    public const PAYMENT_ROLES = ['owner', 'director', 'manager'];

    protected static function booted(): void
    {
        static::creating(fn (Contact $c) => $c->person_key = $c->person_key ?: (string) \Illuminate\Support\Str::uuid());
    }

    public function roleName(): string { return self::ROLES[$this->role] ?? 'Role not known yet'; }
X],
    ]],
    'app/Models/Client.php' => ["'website']", [["'timezone', 'notes'];", "'timezone', 'notes', 'phone', 'email', 'website'];"]]],
    'app/Http/Controllers/ClientController.php' => ["'website' =>", [["'timezone' => 'required|timezone', ", "'timezone' => 'required|timezone', 'phone' => 'nullable|string|max:40', 'email' => 'nullable|email|max:190', 'website' => 'nullable|string|max:190', "]]],
    'resources/views/clients/form.blade.php' => ['name="website"', [['  @unless($client->exists)<div class="field"><label for="branches">', <<<'X'
  <div class="field"><label for="phone">Shop phone</label><input id="phone" name="phone" value="{{ old('phone', $client->phone) }}" maxlength="40"></div>
  <div class="field"><label for="email">Shop email</label><input id="email" name="email" type="email" value="{{ old('email', $client->email) }}"></div>
  <div class="field"><label for="website">Website</label><input id="website" name="website" value="{{ old('website', $client->website) }}"></div>
  @unless($client->exists)<div class="field"><label for="branches">
X]]],
    'routes/web.php' => ['client_contacts.php', null],
    'routes/api.php' => ['pos_logins_api.php', null],
    'resources/views/layout.blade.php' => ["route('who')", [
        ["    @if(\\App\\Services\\FreeChat::enabled())<a href=\"{{ route('chat') }}\"", "    @if(\\App\\Services\\SupportWho::on())<a href=\"{{ route('who') }}\" class=\"{{ request()->routeIs('who*') ? 'on' : '' }}\">Who is contacting us?</a>@endif\n    @if(\\App\\Services\\FreeChat::enabled())<a href=\"{{ route('chat') }}\""],
        ["      @if(\$u->can_('admin.users'))<a href=\"{{ route('sounds.admin') }}\"", "      @if(\$u->can_('admin.integrations') && \\App\\Services\\PosLogins::on())<a href=\"{{ route('pos-logins') }}\" class=\"{{ request()->routeIs('pos-logins') ? 'on' : '' }}\">POS logins</a>@endif\n      @if(\$u->can_('admin.users'))<a href=\"{{ route('sounds.admin') }}\""],
    ]],
    'resources/views/tickets/show.blade.php' => ['support._ticket', [["@section('content')\n", "@section('content')\n@include('support._ticket')\n"]]],
    'resources/views/clients/show.blade.php' => ['clients._contacts', [
        ['    <dt>Account owner</dt>', <<<'X'
    @if($client->phone)<dt>Phone</dt><dd><a href="tel:{{ preg_replace('/[^0-9+]/', '', $client->phone) }}">{{ $client->phone }}</a></dd>@endif
    @if($client->email)<dt>Email</dt><dd style="overflow-wrap:anywhere">{{ $client->email }}</dd>@endif
    @if($client->website)<dt>Website</dt><dd style="overflow-wrap:anywhere"><a href="https://{{ preg_replace('#^https?://#', '', $client->website) }}" target="_blank" rel="noopener">{{ $client->website }}</a></dd>@endif
    <dt>Account owner</dt>
X],
        ['<div>{{ $b->name }} <span class="small muted">{{ $b->postcode }}</span></div>@empty', '<div style="margin-bottom:6px"><b>{{ $b->name }}</b> <span class="small muted">{{ implode(\', \', array_filter([$b->address, $b->postcode])) }}</span></div>@empty'],
        ['<div class="card"><h2>Services</h2>', "@if(\$client->notes)<div class=\"card\"><h2>Notes</h2><div style=\"white-space:pre-line;overflow-wrap:anywhere\">{{ \$client->notes }}</div></div>@endif\n<div class=\"card\"><h2>Services</h2>"],
    ]],
];
// The phone menu is there only where crm/phone is installed.
if (is_file("$crm/app/Services/PhoneScreens.php")) $edits['app/Services/PhoneScreens.php'] = ["'who'", [["[true, 'New ticket', 'tickets.create', 'plus'],", "[true, 'New ticket', 'tickets.create', 'plus'], [(bool) config('crm_people.who'), 'Who is contacting us?', 'who', 'person'],"]]];
$write = [];
foreach ($edits as $file => [$mark, $list]) {
    $s = @file_get_contents("$crm/$file"); if ($s === false) $fail("$file missing");
    if (str_contains($s, $mark)) { echo "already in: $file\n"; continue; }
    if ($list === null) { if (str_ends_with(rtrim($s), '?>')) $fail("$file ends with a closing tag"); $s = rtrim($s)."\n\nrequire __DIR__.'/$mark';\n"; }
    foreach ($list ?? [] as [$a, $b]) { if (substr_count($s, $a) !== 1) $fail("$file is not as expected"); $s = str_replace($a, $b, $s); }
    if ($mark === 'clients._contacts') { // the whole old Contacts card goes; everything around it stays
        $i = strpos($s, '  <div class="card"><h2>Contacts</h2>'); $j = $i === false ? false : strpos($s, "\n  </div>\n", $i);
        if ($i === false || $j === false || substr_count($s, '<h2>Contacts</h2>') !== 1) $fail("$file is not as expected");
        $s = substr($s, 0, $i)."  @include('clients._contacts')\n".substr($s, $j + strlen("\n  </div>\n"));
    }
    $write[$file] = $s;
}
echo 'new files: '.count($files).'; files to edit: '.(implode(', ', array_keys($write)) ?: 'none')."\n";
if ($check) { echo "CHECK=ok\n"; exit; }
foreach ($files as $f) { @mkdir(dirname("$crm/$f"), 0755, true); if (!copy("$from/$f", "$crm/$f")) $fail($f); }
foreach ($write as $f => $s) if (file_put_contents("$crm/$f", $s) === false) $fail($f);
echo "INSTALLED=ok\n";
