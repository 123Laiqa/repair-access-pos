@extends('ra.layout')
@section('title', 'Browser assist')
@section('topbar', 'Browser assist')
@section('content')
<div class="pagehead"><div><div class="eyebrow">{{ $admin ? 'Super Admin · ' : '' }}Customer Services</div><h1>Browser assist</h1>
<p class="sub">Help a customer in their own Chrome browser. They install the Repair Access extension and type the code you give them. Nothing is shared until they allow it: first <b>view</b>, then, separately, <b>control</b>. They can stop either one or end the session at any time.</p></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif

@if(!$admin && \App\Services\BrowserAssist\EvaBrowser::available(auth()->user()))
<div class="card"><h2>Eva · one browser action</h2>
<p>Only the action name goes to Claude. A customer shares a single tab after signing in privately. The cloud option uses a fresh browser without a login.</p>
@foreach([['tab','read_page','Count table rows in the shared tab'],['tab','scroll','Scroll the shared tab down 120 pixels'],['cloud','read_page','Count rows on the approved public page']] as [$mode,$kind,$title])
@php($target = config('eva_browser.shops')[auth()->user()->ra_shop_id][$mode.'_url'] ?? null)
@if(config('eva_browser.'.$mode) && $target)
<form method="POST" action="{{ route('ra.browser_assist.eva') }}">@csrf
<input type="hidden" name="approval" value="{{ Illuminate\Support\Str::uuid() }}">
<input type="hidden" name="mode" value="{{ $mode }}"><input type="hidden" name="kind" value="{{ $kind }}">
<input type="hidden" name="target" value="{{ $target }}">
<p>{{ $title }} · {{ $target }}</p>
<button class="btn" name="approved" value="1">Approve once · {{ $mode }}</button>
</form>
@endif
@endforeach
</div>
@endif
<div class="card"><h2>Start a session</h2>
<form method="POST" action="{{ route($rn.'.create') }}" class="form-grid">@csrf
    <label>Reason (the customer sees this)<input name="label" maxlength="120" placeholder="e.g. Help setting up your online shop"></label>
    <label>Who helps<select name="controller"><option value="staff">Me</option>@if($settings->ai_enabled && !\App\Services\BrowserAssist\EvaBrowser::scoped(auth()->user()))<option value="ai">Repair Agent (AI)</option>@endif</select></label>
    <div><button class="btn" type="submit">Get a code</button></div>
</form>
<p class="tiny">The code works once and expires after {{ config('ra_browser_assist.code_minutes') }} minutes. A session ends on its own after {{ config('ra_browser_assist.session_minutes') }} minutes.</p></div>

<div class="card"><h2>Recent sessions</h2><div class="table-wrap"><table><thead><tr><th>#</th><th>Reason</th><th>Helper</th><th>Status</th><th>Customer allows</th><th></th></tr></thead><tbody>
@forelse($sessions as $s)
<tr><td>{{ $s->id }}</td><td>{{ $s->label ?: '—' }}</td><td>{{ $s->controller !== 'staff' ? 'Repair Agent (AI)' : ($s->helper_name ?? '—') }}</td><td>{{ ucfirst($s->status) }}</td>
<td>{{ $s->can_control ? 'View and control' : ($s->can_view ? 'View only' : 'Nothing yet') }}</td><td><a href="{{ route($rn.'.show', $s->id) }}">Open</a></td></tr>
@empty<tr><td colspan="6">No sessions yet.</td></tr>@endforelse
</tbody></table></div></div>

@if($admin)
<div class="card"><h2>Settings (Super Admin)</h2>
<form method="POST" action="{{ route($rn.'.settings') }}">@csrf
    <label class="check"><input type="hidden" name="shops_enabled" value="0"><input type="checkbox" name="shops_enabled" value="1" @checked($settings->shops_enabled)> Shops' owners and managers may start sessions with their own customers</label>
    <label class="check"><input type="hidden" name="ai_enabled" value="0"><input type="checkbox" name="ai_enabled" value="1" @checked($settings->ai_enabled)> The Repair Agent (AI) may run sessions the customer allows</label>
    <h3>Internal Ollama browser</h3>
    <p class="tiny">A browser the Repair Agent runs on our own server, separate from the customer's Chrome. On hold until the 128 GB RAM GPU server is in place. Hidden from shops.</p>
    @unless($hardware)<p class="tiny"><b>Status: on hold.</b> The server switch is off, so this cannot be switched on yet. You can save the settings ready for later.</p>@endunless
    <label class="check"><input type="hidden" name="internal_browser_on" value="0"><input type="checkbox" name="internal_browser_on" value="1" @checked($settings->internal_browser_on) @disabled(!$hardware)> Switch on the internal browser</label>
    <label>Browser service address (https)<input name="internal_browser_url" value="{{ $settings->internal_browser_url }}" placeholder="https://"></label>
    <label>Sites it may open (one per line; *.example.com allowed)<textarea name="internal_browser_domains" rows="3">{{ $settings->internal_browser_domains }}</textarea></label>
    <label>Longest session (minutes)<input type="number" name="internal_browser_max_minutes" min="5" max="240" value="{{ $settings->internal_browser_max_minutes }}"></label>
    <div><button class="btn" type="submit">Save settings</button></div>
</form></div>
@endif
@endsection
