@if($errors->any())<div class="card" role="alert" style="border-color:#f0b4ae;color:#b42318">{{ $errors->first() }}</div>@endif
<details class="card" @if(old('mailbox')) open @endif><summary><b>Add a staff member with a work mailbox</b></summary>
<p class="small muted">Makes their {{ '@'.\App\Services\StaffMailbox::DOMAIN }} email and their CRM login together, with one starting password. Nothing is emailed: you give them the login.</p>
<form method="post" action="{{ route('admin.staff.store') }}" autocomplete="off">@csrf
<div class="row"><div><label for="sname">Name</label><input id="sname" name="name" value="{{ old('mailbox') ? old('name') : '' }}" maxlength="120" required></div>
<div><label for="sbox">Name before {{ '@'.\App\Services\StaffMailbox::DOMAIN }}</label><input id="sbox" name="mailbox" value="{{ old('mailbox') }}" maxlength="40" pattern="[a-z][a-z0-9._\-]*" title="Small letters and numbers" required></div>
<div><label for="sdep">Department</label><input id="sdep" name="department" value="{{ old('mailbox') ? old('department') : '' }}" maxlength="60"></div></div>
<p class="small" style="margin:14px 0 6px"><b>What they can open</b></p>
<div class="grid g4" style="margin-bottom:12px">@foreach(config('crm.roles') as $k => $r)<label class="check"><input type="checkbox" name="roles[]" value="{{ $k }}" @checked(old('mailbox') && in_array($k, (array) old('roles'), true))> {{ $r[0] }}</label>@endforeach</div>
@include('admin._new_password', ['k' => 'staff'])<button class="btn">Create mailbox and login</button></form></details>
