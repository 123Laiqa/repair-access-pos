<?php
// Adds the staff member page, second sign-in addresses and work mailboxes to a CRM folder. Safe to run again. Usage: install.php <crm folder> [--check]
// Stops before changing anything if an existing file isn't as expected.
$crm = rtrim($argv[1] ?? '', '/'); $check = ($argv[2] ?? '') === '--check'; $from = __DIR__.'/files';
$fail = function (string $w) { echo "FAIL: $w\n"; exit(1); };
if (!is_file("$crm/artisan") || !is_file("$crm/app/Models/PosInstallation.php")) $fail('not the CRM folder');
$files = []; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $f) $files[] = substr($f->getPathname(), strlen($from) + 1);
$edits = [
    'app/Http/Controllers/AuthController.php' => ['SignInEmail', [["        \$key = 'login:' . strtolower(\$data['email']) . '|' . \$r->ip();\n", "        \$data['email'] = \\App\\Services\\SignInEmail::main(\$data['email']); // a second address opens the same account\n", 'before']]],
    'app/Http/Controllers/Api/MobileStaffController.php' => ['SignInEmail', [["        \$key = 'login:' . strtolower(\$d['email']) . '|' . \$r->ip();\n", "        \$d['email'] = \\App\\Services\\SignInEmail::main(\$d['email']);\n", 'before']]],
    'app/Http/Controllers/PasswordController.php' => ['SignInEmail', [
        ["        Password::sendResetLink(\$r->only('email'));\n", "        \$r->merge(['email' => \\App\\Services\\SignInEmail::main(\$r->input('email'))]);\n", 'before'],
        ["        \$status = Password::reset(", "        \$r->merge(['email' => \\App\\Services\\SignInEmail::main(\$r->input('email'))]);\n", 'before'],
    ]],
    'app/Http/Controllers/AdminController.php' => ['user_sign_in_emails', [["'required|email|max:190|unique:users,email'", "'required|email|max:190|unique:users,email|unique:user_sign_in_emails,email'"]]],
    'resources/views/admin/users.blade.php' => ['admin.staff', [
        ['<details class="card"><summary><b>Invite a person</b></summary>', "@include('admin._new_staff')\n", 'before'],
        ['<tr><td><b>{{ $usr->name }}</b>', '<tr><td><a href="{{ route(\'admin.staff\', $usr) }}"><b>{{ $usr->name }}</b></a>'],
        ['<td class="right">@if($usr->id', '<td class="right"><p style="margin:0 0 6px"><a class="btn ghost sm" href="{{ route(\'admin.staff\', $usr) }}">Open</a></p>@if($usr->id'],
    ]],
    'routes/web.php' => ['staff_logins.php', null],
];
$write = [];
foreach ($edits as $file => [$mark, $list]) {
    $s = @file_get_contents("$crm/$file"); if ($s === false) $fail("$file missing");
    if (str_contains($s, $mark)) { echo "already in: $file\n"; continue; }
    if ($list === null) { if (str_ends_with(rtrim($s), '?>')) $fail("$file ends with a closing tag"); $s = rtrim($s)."\n\nrequire __DIR__.'/staff_logins.php';\n"; }
    foreach ($list ?? [] as $x) { if (substr_count($s, $x[0]) !== 1) $fail("$file is not as expected"); $s = str_replace($x[0], isset($x[2]) ? $x[1].$x[0] : $x[1], $s); }
    $write[$file] = $s;
}
echo 'new files: '.count($files).'; files to edit: '.(implode(', ', array_keys($write)) ?: 'none')."\n";
if ($check) { echo "CHECK=ok\n"; exit; }
foreach ($files as $f) { @mkdir(dirname("$crm/$f"), 0755, true); if (!copy("$from/$f", "$crm/$f")) $fail($f); }
foreach ($write as $f => $s) if (file_put_contents("$crm/$f", $s) === false) $fail($f);
echo "INSTALLED=ok\n";
