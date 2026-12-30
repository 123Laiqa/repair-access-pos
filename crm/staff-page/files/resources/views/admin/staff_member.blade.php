@extends('layout')
@section('title', $usr->name)
@section('content')
@php
    $me = $usr->id === auth()->id(); $locked = !$me && in_array('owner', $usr->roles(), true);
    $caps = config('crm.capabilities'); $can = collect($usr->capabilities())->map(fn ($c) => $caps[$c] ?? null)->filter();
    $suggest = $box ?? strtolower(preg_replace('/[^A-Za-z0-9]/', '', strtok($usr->name, ' ')));
@endphp
<p style="margin:0 0 8px"><a class="btn ghost sm" href="{{ route('admin.users') }}">← Staff</a></p>
<h1>{{ $usr->name }} <span class="badge {{ $usr->isActive() ? 'b-resolved' : 'b-urgent' }}">{{ $usr->status }}</span></h1>
<p class="sub">{{ $usr->email }} · Last sign-in: {{ $usr->last_login_at?->diffForHumans() ?? 'never' }}</p>
@if($errors->any())<div class="card" role="alert" style="border-color:#f0b4ae;color:#b42318">{{ $errors->first() }}</div>@endif
<div class="grid g2">
<div class="card"><h2>What they can open</h2>
<form method="post" action="{{ route('admin.users.update', $usr) }}">@csrf @method('put')
<div class="grid g2" style="gap:6px 14px">@foreach(config('crm.roles') as $k => $role)<label class="check"><input type="checkbox" name="roles[]" value="{{ $k }}" @checked(in_array($k, $usr->roles(), true))> {{ $role[0] }}</label>@endforeach</div>
@if($teams->isNotEmpty())<p class="small muted" style="margin:12px 0 4px">Teams</p>@foreach($teams as $t)<label class="check"><input type="checkbox" name="teams[]" value="{{ $t->id }}" @checked($usr->teams->contains($t))> {{ $t->name }}</label>@endforeach @endif
<input type="hidden" name="department" value="{{ $usr->department }}"><p style="margin:12px 0 0"><button class="btn sm">Save access</button></p></form>
<details style="margin-top:12px"><summary class="small">What this lets them do now ({{ $can->count() }})</summary><ul class="small">@forelse($can as $c)<li>{{ $c }}</li>@empty<li>Their own workspace only</li>@endforelse</ul></details>
</div>
<div>
<div class="card"><h2>Sign-in</h2>
<p style="margin-top:0"><b>{{ $usr->email }}</b> <span class="small muted">main address, reset links go here</span></p>
@foreach($others as $id => $mail)<form method="post" action="{{ route('admin.staff.emails.remove', [$usr, $id]) }}" style="margin-bottom:6px">@csrf @method('delete'){{ $mail }} <span class="small muted">also opens this account</span> @unless($locked)<button class="btn ghost sm">Remove</button>@endunless</form>@endforeach
@if($locked)<p class="small muted">Another owner's sign-in can only be changed by them. You can still send them a reset link.</p>@endif
@if($usr->isActive())<form method="post" action="{{ route('admin.staff.reset', $usr) }}" style="margin:12px 0">@csrf<button class="btn sm">Email a reset link</button></form>@endif
@unless($locked)
<details @if($errors->has('email')) open @endif><summary>Add another sign-in address</summary><form method="post" action="{{ route('admin.staff.emails', $usr) }}" class="row" style="margin-top:8px">@csrf
<div><label for="smail">Email</label><input id="smail" name="email" type="email" value="{{ old('email') }}" required></div><div style="flex:0"><button class="btn sm">Add</button></div></form></details>
<details style="margin-top:8px"><summary>Set a new CRM password</summary><p class="small muted">For handing the login over yourself. The old password stops working straight away.</p>
<form method="post" action="{{ route('admin.staff.password', $usr) }}" autocomplete="off">@csrf @include('admin._new_password', ['k' => 'crm'])<button class="btn sm">Save password</button></form></details>
@endunless</div>
@unless($locked)
<div class="card"><h2>Work mailbox</h2>
@if($box)<p style="margin-top:0">{{ $box }}{{ '@'.\App\Services\StaffMailbox::DOMAIN }}</p>
<details><summary>Set a new mailbox password</summary><p class="small muted">This is for their email only. The CRM password stays the same.</p><form method="post" action="{{ route('admin.staff.mailbox', $usr) }}" autocomplete="off">@csrf<input type="hidden" name="what" value="password"><input type="hidden" name="mailbox" value="{{ $box }}">@include('admin._new_password', ['k' => 'box'])<button class="btn sm">Save mailbox password</button></form></details>
@else
@foreach($others as $mail)@if($n = \App\Services\StaffMailbox::name($mail))<details style="margin-bottom:8px"><summary>Set a new password for {{ $mail }}</summary><form method="post" action="{{ route('admin.staff.mailbox', $usr) }}" autocomplete="off" style="margin-top:8px">@csrf<input type="hidden" name="what" value="password"><input type="hidden" name="mailbox" value="{{ $n }}">@include('admin._new_password', ['k' => 'box'.$loop->index])<button class="btn sm">Save mailbox password</button></form></details>@endif @endforeach
<details><summary>Create a mailbox</summary><form method="post" action="{{ route('admin.staff.mailbox', $usr) }}" autocomplete="off" style="margin-top:8px">@csrf<input type="hidden" name="what" value="new">
<div class="field"><label for="boxname">Name before {{ '@'.\App\Services\StaffMailbox::DOMAIN }}</label><input id="boxname" name="mailbox" value="{{ old('mailbox', $suggest) }}" maxlength="40" required></div>
@include('admin._new_password', ['k' => 'newbox'])<button class="btn sm">Create mailbox</button></form></details>
@endif</div>
@endunless
</div></div>
@endsection
